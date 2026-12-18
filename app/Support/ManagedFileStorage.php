<?php

namespace App\Support;

use finfo;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class ManagedFileStorage
{
    /**
     * Minutes a signed file URL stays valid.
     */
    public const SIGNED_URL_MINUTES = 60;

    /**
     * Disk that new uploads are written to: the app-wide default (S3 in production).
     */
    public static function uploadDisk(): string
    {
        $disk = config('filament.default_filesystem_disk') ?: config('filesystems.default');

        return is_string($disk) && config()->has("filesystems.disks.{$disk}") ? $disk : 'local';
    }

    /**
     * Store an uploaded file on the upload disk. Disks are configured not to throw,
     * so a failed remote write is turned into an exception instead of a false path.
     */
    public static function store(UploadedFile $file, string $directory): string
    {
        $path = $file->store($directory, static::uploadDisk());

        if (! is_string($path) || $path === '') {
            throw new RuntimeException("Unable to store the uploaded file in [{$directory}].");
        }

        return $path;
    }

    /**
     * Find the disk holding a stored path, checking the upload disk first and then
     * the legacy local disks that older uploads were written to.
     */
    public static function diskContaining(?string $path, ?string $preferredDisk = null): ?string
    {
        if (blank($path)) {
            return null;
        }

        foreach (array_unique(array_filter([$preferredDisk, static::uploadDisk(), 'local', 'public'])) as $disk) {
            if (! config()->has("filesystems.disks.{$disk}")) {
                continue;
            }

            try {
                if (Storage::disk($disk)->exists($path)) {
                    return $disk;
                }
            } catch (Throwable) {
                continue;
            }
        }

        return null;
    }

    /**
     * Browser URL for a stored file. Only a disk declared public (the local "public" disk)
     * gets a plain URL; S3 is treated as a private bucket and read through a signed URL.
     */
    public static function url(?string $path, ?string $disk = null): ?string
    {
        if (blank($path)) {
            return null;
        }

        $disk ??= static::uploadDisk();
        $filesystem = Storage::disk($disk);

        if (config("filesystems.disks.{$disk}.visibility") !== 'public' && $filesystem->providesTemporaryUrls()) {
            try {
                return $filesystem->temporaryUrl($path, now()->addMinutes(static::SIGNED_URL_MINUTES));
            } catch (Throwable) {
                // Signing failed: fall back to the plain URL below.
            }
        }

        return $filesystem->url($path);
    }

    /**
     * Delete a stored file from whichever disk holds it.
     */
    public static function delete(?string $path): void
    {
        $disk = static::diskContaining($path);

        if ($disk !== null) {
            Storage::disk($disk)->delete($path);
        }
    }

    /**
     * Absolute filesystem path for libraries that cannot read streams (PhpWord, Excel).
     * Remote files are downloaded to a temporary file first.
     */
    public static function localPath(string $disk, string $path): string
    {
        if (config("filesystems.disks.{$disk}.driver") === 'local') {
            return Storage::disk($disk)->path($path);
        }

        $extension = pathinfo($path, PATHINFO_EXTENSION);
        $temporaryPath = tempnam(sys_get_temp_dir(), 'managed_').($extension !== '' ? '.'.$extension : '');
        $stream = Storage::disk($disk)->readStream($path);

        if (! is_resource($stream)) {
            throw new RuntimeException("Unable to read [{$path}] from disk [{$disk}].");
        }

        $target = fopen($temporaryPath, 'wb');
        stream_copy_to_stream($stream, $target);
        fclose($target);
        fclose($stream);

        return $temporaryPath;
    }

    /**
     * Image source for dompdf, which only reads files inside the project directory:
     * the real path on local disks, otherwise the file inlined as a data URI.
     */
    public static function pdfImageSource(string $disk, string $path): ?string
    {
        if (config("filesystems.disks.{$disk}.driver") === 'local') {
            return Storage::disk($disk)->path($path);
        }

        $contents = Storage::disk($disk)->get($path);

        if (! is_string($contents)) {
            return null;
        }

        $mimeType = (new finfo(FILEINFO_MIME_TYPE))->buffer($contents) ?: 'application/octet-stream';

        return 'data:'.$mimeType.';base64,'.base64_encode($contents);
    }
}
