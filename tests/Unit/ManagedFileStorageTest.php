<?php

use App\Support\ManagedFileStorage;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

uses(TestCase::class);

beforeEach(function (): void {
    Storage::fake('local');
    Storage::fake('public');
    Storage::fake('s3');
    config()->set('filament.default_filesystem_disk', 's3');
});

it('writes new uploads to the default filament disk', function (): void {
    expect(ManagedFileStorage::uploadDisk())->toBe('s3');

    config()->set('filament.default_filesystem_disk', 'missing-disk');

    expect(ManagedFileStorage::uploadDisk())->toBe('local');
});

it('finds a file on the upload disk before legacy local disks', function (): void {
    Storage::disk('s3')->put('form-transfer/invoices/a.pdf', 'remote');
    Storage::disk('local')->put('form-transfer/invoices/a.pdf', 'legacy');

    expect(ManagedFileStorage::diskContaining('form-transfer/invoices/a.pdf'))->toBe('s3');
});

it('falls back to legacy local disks for files that were never moved', function (): void {
    Storage::disk('local')->put('waste/evidence/old.jpg', 'legacy');
    Storage::disk('public')->put('company-logos/logo.png', 'legacy');

    expect(ManagedFileStorage::diskContaining('waste/evidence/old.jpg'))->toBe('local')
        ->and(ManagedFileStorage::diskContaining('company-logos/logo.png'))->toBe('public')
        ->and(ManagedFileStorage::diskContaining('missing/file.pdf'))->toBeNull()
        ->and(ManagedFileStorage::diskContaining(null))->toBeNull();
});

it('checks a preferred disk first', function (): void {
    Storage::disk('s3')->put('waste/evidence/a.jpg', 'remote');
    Storage::disk('local')->put('waste/evidence/a.jpg', 'legacy');

    expect(ManagedFileStorage::diskContaining('waste/evidence/a.jpg', 'local'))->toBe('local');
});

it('downloads remote files to a temporary local path', function (): void {
    Storage::disk('s3')->put('documents/template.docx', 'docx-bytes');

    $path = ManagedFileStorage::localPath('s3', 'documents/template.docx');

    expect($path)->toEndWith('.docx')
        ->and(file_get_contents($path))->toBe('docx-bytes');

    @unlink($path);
});

it('returns the real path for local disks without copying', function (): void {
    Storage::disk('local')->put('documents/template.docx', 'docx-bytes');

    expect(ManagedFileStorage::localPath('local', 'documents/template.docx'))
        ->toBe(Storage::disk('local')->path('documents/template.docx'));
});

it('stores uploaded files on the upload disk', function (): void {
    $path = ManagedFileStorage::store(UploadedFile::fake()->create('evidence.pdf', 10, 'application/pdf'), 'presensi/attachments');

    expect($path)->toStartWith('presensi/attachments/');

    Storage::disk('s3')->assertExists($path);
    Storage::disk('public')->assertMissing($path);
    Storage::disk('local')->assertMissing($path);
});

it('fails loudly when the upload disk rejects a file', function (): void {
    $disk = Mockery::mock(Filesystem::class);
    $disk->shouldReceive('putFileAs')->andReturn(false);
    Storage::shouldReceive('disk')->with('s3')->andReturn($disk);

    ManagedFileStorage::store(UploadedFile::fake()->create('evidence.pdf', 10, 'application/pdf'), 'presensi/attachments');
})->throws(RuntimeException::class);

it('deletes a file from whichever disk holds it', function (): void {
    Storage::disk('s3')->put('users/avatars/new.png', 'remote');
    Storage::disk('public')->put('users/avatars/old.png', 'legacy');

    ManagedFileStorage::delete('users/avatars/new.png');
    ManagedFileStorage::delete('users/avatars/old.png');
    ManagedFileStorage::delete('users/avatars/missing.png');
    ManagedFileStorage::delete(null);

    Storage::disk('s3')->assertMissing('users/avatars/new.png');
    Storage::disk('public')->assertMissing('users/avatars/old.png');
});

it('inlines remote images as data uris for pdf rendering', function (): void {
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==');
    Storage::disk('s3')->put('company-logos/logo.png', $png);

    expect(ManagedFileStorage::pdfImageSource('s3', 'company-logos/logo.png'))
        ->toBe('data:image/png;base64,'.base64_encode($png))
        ->and(ManagedFileStorage::pdfImageSource('s3', 'company-logos/missing.png'))->toBeNull();
});

it('uses the real path of local images for pdf rendering', function (): void {
    Storage::disk('public')->put('company-logos/logo.png', 'png-bytes');

    expect(ManagedFileStorage::pdfImageSource('public', 'company-logos/logo.png'))
        ->toBe(Storage::disk('public')->path('company-logos/logo.png'));
});

it('signs urls for files on private disks such as s3', function (): void {
    $this->freezeTime();

    $expiresAt = now()->addMinutes(ManagedFileStorage::SIGNED_URL_MINUTES);

    expect(ManagedFileStorage::url('users/avatars/a.png'))
        ->toBe(Storage::disk('s3')->temporaryUrl('users/avatars/a.png', $expiresAt))
        ->toContain('expiration='.$expiresAt->getTimestamp());
});

it('uses the plain url on the disk declared public', function (): void {
    expect(ManagedFileStorage::url('users/avatars/a.png', 'public'))
        ->toBe(Storage::disk('public')->url('users/avatars/a.png'));
});

it('falls back to the plain url when signing fails', function (): void {
    Storage::disk('s3')->buildTemporaryUrlsUsing(function (): never {
        throw new RuntimeException('missing credentials');
    });

    expect(ManagedFileStorage::url('users/avatars/a.png'))
        ->toBe(Storage::disk('s3')->url('users/avatars/a.png'));
});

it('has no url for an empty path', function (): void {
    expect(ManagedFileStorage::url(null))->toBeNull()
        ->and(ManagedFileStorage::url(''))->toBeNull();
});
