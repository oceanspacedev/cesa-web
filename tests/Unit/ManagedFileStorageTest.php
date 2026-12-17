<?php

use App\Support\ManagedFileStorage;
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
