<?php

namespace App\Support;

use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class ManagedFileStorage
{
    /**
     * Disk that new uploads are written to: the app-wide default (S3 in production).
     */
    public static function uploadDisk(): string
    {
        $disk = config('filament.default_filesystem_disk') ?: config('filesystems.default');

        return is_string($disk) && config()->has("filesystems.disks.{$disk}") ? $disk : 'local';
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
}
