<?php

namespace App\Console\Commands;

use App\Support\ManagedFileStorage;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class SyncLocalStorageToS3 extends Command
{
    protected $signature = 'storage:sync-local-to-s3
                            {--copy : Salin file yang belum ada di disk tujuan; tanpa opsi ini hanya mendata}
                            {--disk= : Disk tujuan; default disk upload aplikasi}
                            {--only= : Folder tingkat atas yang diproses, dipisah koma, mis. form-transfer,waste}
                            {--list : Tampilkan setiap file yang belum tersalin, berbeda, bentrok, atau dilewati}';

    protected $description = 'Mendata file di disk lokal yang belum ada di S3 dan menyalinnya tanpa menghapus atau menimpa apa pun';

    /**
     * Local disks that held uploads before everything moved to S3, in the order the app looks them up.
     */
    private const SOURCE_DISKS = ['local', 'public'];

    /**
     * Scratch folders that never need to reach S3.
     */
    private const IGNORED_FOLDERS = ['livewire-tmp', 'temp'];

    /**
     * Rekrutmen treats a file found on two disks as ambiguous and skips it. Its files are
     * therefore copied only when one of these columns references them, and those rows are
     * repointed to the target disk as soon as the file is there.
     */
    private const TRACKED_FOLDER = 'rekrutmen';

    /**
     * @var array<string, list<array{0: string, 1: string}>> table => [[path column, disk column]]
     */
    private const TRACKED_COLUMNS = [
        'rekrutmen_job_applications' => [['resume_path', 'resume_disk'], ['photo_path', 'photo_disk']],
        'rekrutmen_job_postings'     => [['thumbnail_path', 'thumbnail_disk']],
    ];

    private const SAME = 'sama';

    private const MISSING = 'belum_ada';

    private const DIFFERENT = 'berbeda';

    private const CONFLICT = 'bentrok';

    private const SKIPPED = 'dilewati';

    private const UNKNOWN = 'gagal_diperiksa';

    public function handle(): int
    {
        $target = (string) ($this->option('disk') ?: ManagedFileStorage::uploadDisk());

        if (! config()->has("filesystems.disks.{$target}")) {
            $this->error("Disk tujuan [{$target}] tidak ada di konfigurasi filesystems.");

            return self::FAILURE;
        }

        if (config("filesystems.disks.{$target}.driver") === 'local') {
            $this->error("Disk tujuan [{$target}] adalah disk lokal. Jalankan di server yang memakai S3, atau beri --disk=s3.");

            return self::FAILURE;
        }

        $copy = (bool) $this->option('copy');
        $references = $this->trackedReferences();
        $files = $this->classify($this->localFiles(), $references, $target);

        $this->line("Disk tujuan: <comment>{$target}</comment> — mode: <comment>".($copy ? 'menyalin' : 'mendata saja').'</comment>');
        $this->report($files);

        $failed = $copy ? $this->copyMissing($files, $target) : 0;
        $this->repoint($references, $files, $target, $copy);

        if (! $copy && $this->count($files, self::MISSING) > 0) {
            $this->line('Jalankan lagi dengan <comment>--copy</comment> untuk menyalin file yang belum ada. File lokal tidak dihapus.');
        }

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }

    /**
     * @return array<string, array{disk: string, size: int, status: ?string}>
     */
    private function localFiles(): array
    {
        $only = array_filter(array_map('trim', explode(',', (string) $this->option('only'))));
        $files = [];

        foreach (self::SOURCE_DISKS as $disk) {
            if (config("filesystems.disks.{$disk}.driver") !== 'local') {
                continue;
            }

            foreach (Storage::disk($disk)->allFiles() as $path) {
                $folder = $this->folder($path);

                if (
                    str_starts_with(basename($path), '.')
                    || in_array($folder, self::IGNORED_FOLDERS, true)
                    || ($only !== [] && ! in_array($folder, $only, true))
                ) {
                    continue;
                }

                $size = (int) Storage::disk($disk)->size($path);

                if (! isset($files[$path])) {
                    $files[$path] = ['disk' => $disk, 'size' => $size, 'status' => null];
                } elseif ($files[$path]['size'] !== $size) {
                    // The same path holds different content on both local disks: a person has to pick one.
                    $files[$path]['status'] = self::CONFLICT;
                }
            }
        }

        ksort($files);

        return $files;
    }

    /**
     * Rows that record a disk per file, keyed by the path they reference.
     *
     * @return array<string, list<array{table: string, id: int, pathColumn: string, diskColumn: string, path: string, disk: ?string}>>
     */
    private function trackedReferences(): array
    {
        $references = [];

        foreach (self::TRACKED_COLUMNS as $table => $columns) {
            if (! Schema::hasTable($table)) {
                continue;
            }

            foreach ($columns as [$pathColumn, $diskColumn]) {
                $rows = DB::table($table)
                    ->select(['id', $pathColumn, $diskColumn])
                    ->whereNotNull($pathColumn)
                    ->where($pathColumn, '!=', '')
                    ->orderBy('id')
                    ->lazy();

                foreach ($rows as $row) {
                    $references[ltrim((string) $row->{$pathColumn}, '/')][] = [
                        'table'      => $table,
                        'id'         => (int) $row->id,
                        'pathColumn' => $pathColumn,
                        'diskColumn' => $diskColumn,
                        'path'       => (string) $row->{$pathColumn},
                        'disk'       => $row->{$diskColumn},
                    ];
                }
            }
        }

        return $references;
    }

    /**
     * @param  array<string, array{disk: string, size: int, status: ?string}>  $files
     * @param  array<string, list<array<string, mixed>>>  $references
     * @return array<string, array{disk: string, size: int, status: string}>
     */
    private function classify(array $files, array $references, string $target): array
    {
        $index = [];

        foreach ($files as $path => $file) {
            if ($file['status'] !== null) {
                continue;
            }

            $folder = $this->folder($path);

            if ($folder === self::TRACKED_FOLDER && ! isset($references[$path])) {
                $files[$path]['status'] = self::SKIPPED;

                continue;
            }

            $index[$folder] ??= $this->targetIndex($target, $folder);

            $files[$path]['status'] = ($index[$folder][$path] ?? null) === $file['size']
                ? self::SAME
                : $this->compareWithTarget($target, $path, $file['size']);
        }

        return $files;
    }

    /**
     * Sizes of the files already on the target under one folder. This only saves a request
     * per file: anything not confirmed here is checked individually.
     *
     * @return array<string, int>
     */
    private function targetIndex(string $target, string $folder): array
    {
        if ($folder === '') {
            return [];
        }

        try {
            $sizes = [];

            foreach (Storage::disk($target)->getDriver()->listContents($folder, true) as $item) {
                if ($item->isFile()) {
                    $sizes[$item->path()] = (int) $item->fileSize();
                }
            }

            return $sizes;
        } catch (Throwable) {
            return [];
        }
    }

    private function compareWithTarget(string $target, string $path, int $size): string
    {
        try {
            if (! Storage::disk($target)->exists($path)) {
                return self::MISSING;
            }

            return (int) Storage::disk($target)->size($path) === $size ? self::SAME : self::DIFFERENT;
        } catch (Throwable) {
            return self::UNKNOWN;
        }
    }

    /**
     * @param  array<string, array{disk: string, size: int, status: string}>  $files
     */
    private function report(array $files): void
    {
        $rows = [];

        foreach ($files as $path => $file) {
            $folder = $this->folder($path) ?: '(akar)';
            $rows[$folder] ??= ['total' => 0, self::SAME => 0, self::MISSING => 0, self::DIFFERENT => 0, self::CONFLICT => 0, self::SKIPPED => 0, self::UNKNOWN => 0, 'bytes' => 0];
            $rows[$folder]['total']++;
            $rows[$folder][$file['status']]++;

            if ($file['status'] === self::MISSING) {
                $rows[$folder]['bytes'] += $file['size'];
            }
        }

        if ($rows === []) {
            $this->info('Tidak ada file di disk lokal yang perlu diperiksa.');

            return;
        }

        $this->table(
            ['Folder', 'Di lokal', 'Sudah di S3', 'Belum ada', 'Ukuran belum ada', 'Isi berbeda', 'Bentrok', 'Dilewati', 'Gagal diperiksa'],
            array_map(fn (string $folder, array $row): array => [
                $folder,
                $row['total'],
                $row[self::SAME],
                $row[self::MISSING],
                number_format($row['bytes'] / 1048576, 1, ',', '.').' MB',
                $row[self::DIFFERENT],
                $row[self::CONFLICT],
                $row[self::SKIPPED],
                $row[self::UNKNOWN],
            ], array_keys($rows), $rows),
        );

        $notes = [
            self::DIFFERENT => 'sudah ada di S3 dengan isi berbeda dan tidak ditimpa',
            self::CONFLICT  => 'ada di dua disk lokal dengan isi berbeda dan tidak disalin',
            self::SKIPPED   => 'ada di folder rekrutmen tetapi tidak tercatat di data rekrutmen, jadi dibiarkan di lokal',
            self::UNKNOWN   => 'tidak bisa diperiksa di S3; coba jalankan lagi',
        ];

        foreach ($notes as $status => $note) {
            if (($total = $this->count($files, $status)) > 0) {
                $this->warn("{$total} file {$note}.");
            }
        }

        if ($this->option('list')) {
            foreach ($files as $path => $file) {
                if ($file['status'] !== self::SAME) {
                    $this->line("  [{$file['status']}] {$file['disk']}: {$path}");
                }
            }
        }
    }

    /**
     * @param  array<string, array{disk: string, size: int, status: string}>  $files
     */
    private function copyMissing(array &$files, string $target): int
    {
        $missing = array_filter($files, fn (array $file): bool => $file['status'] === self::MISSING);

        if ($missing === []) {
            return 0;
        }

        $failed = [];
        $bar = $this->output->createProgressBar(count($missing));

        foreach ($missing as $path => $file) {
            if ($this->copyFile($file['disk'], $target, $path, $file['size'])) {
                $files[$path]['status'] = self::SAME;
            } else {
                $failed[] = $path;
            }

            $bar->advance();
        }

        $bar->finish();
        $this->newLine(2);
        $this->info((count($missing) - count($failed)).' file disalin ke S3. File lokal tidak dihapus.');

        foreach ($failed as $path) {
            $this->error("Gagal menyalin: {$path}");
        }

        return count($failed);
    }

    private function copyFile(string $source, string $target, string $path, int $size): bool
    {
        try {
            // Checked again right before writing so an existing object is never overwritten.
            if (Storage::disk($target)->exists($path)) {
                return false;
            }

            $stream = Storage::disk($source)->readStream($path);

            if (! is_resource($stream)) {
                return false;
            }

            try {
                $written = Storage::disk($target)->writeStream($path, $stream);
            } finally {
                if (is_resource($stream)) {
                    fclose($stream);
                }
            }

            return $written !== false && (int) Storage::disk($target)->size($path) === $size;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Point rows that still name a local disk at the target once their file is confirmed there.
     *
     * @param  array<string, list<array<string, mixed>>>  $references
     * @param  array<string, array{disk: string, size: int, status: string}>  $files
     */
    private function repoint(array $references, array $files, string $target, bool $apply): void
    {
        $ready = [];
        $waiting = 0;

        foreach ($references as $path => $rows) {
            $stale = array_filter($rows, fn (array $row): bool => in_array($row['disk'], [null, '', ...self::SOURCE_DISKS], true));

            if ($stale === []) {
                continue;
            }

            // A file that is no longer on a local disk may already have been moved by hand.
            $onTarget = isset($files[$path])
                ? $files[$path]['status'] === self::SAME
                : $this->existsOnTarget($target, $path);

            if ($onTarget) {
                array_push($ready, ...$stale);
            } elseif (isset($files[$path])) {
                $waiting += count($stale);
            }
        }

        if ($ready === [] && $waiting === 0) {
            return;
        }

        if (! $apply) {
            $this->line(count($ready).' catatan rekrutmen siap dialihkan ke disk tujuan, '.$waiting.' menunggu filenya disalin.');

            return;
        }

        foreach ($ready as $row) {
            DB::table($row['table'])
                ->where('id', $row['id'])
                ->where($row['pathColumn'], $row['path'])
                ->where(fn ($query) => blank($row['disk']) ? $query->whereNull($row['diskColumn'])->orWhere($row['diskColumn'], '') : $query->where($row['diskColumn'], $row['disk']))
                ->update([$row['diskColumn'] => $target]);
        }

        $this->info(count($ready).' catatan rekrutmen dialihkan ke disk tujuan.');

        if ($waiting > 0) {
            $this->warn("{$waiting} catatan rekrutmen belum dialihkan karena filenya belum ada di S3.");
        }
    }

    private function existsOnTarget(string $target, string $path): bool
    {
        try {
            return Storage::disk($target)->exists($path);
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * @param  array<string, array{status: string}>  $files
     */
    private function count(array $files, string $status): int
    {
        return count(array_filter($files, fn (array $file): bool => $file['status'] === $status));
    }

    private function folder(string $path): string
    {
        return str_contains($path, '/') ? Str::before($path, '/') : '';
    }
}
