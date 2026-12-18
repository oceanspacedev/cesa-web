<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    Storage::fake('local');
    Storage::fake('public');
    Storage::fake('s3');
    config()->set('filament.default_filesystem_disk', 's3');
});

function createRekrutmenFileTables(): void
{
    Schema::create('rekrutmen_job_applications', function (Blueprint $table): void {
        $table->id();
        $table->string('resume_path')->nullable();
        $table->string('resume_disk')->nullable();
        $table->string('photo_path')->nullable();
        $table->string('photo_disk')->nullable();
    });

    Schema::create('rekrutmen_job_postings', function (Blueprint $table): void {
        $table->id();
        $table->string('thumbnail_path')->nullable();
        $table->string('thumbnail_disk')->nullable();
    });
}

it('only reports local files that are missing from s3 unless asked to copy', function (): void {
    Storage::disk('local')->put('form-transfer/invoices/a.pdf', 'invoice');
    Storage::disk('public')->put('waste/evidence/b.jpg', 'evidence');
    Storage::disk('s3')->put('waste/evidence/b.jpg', 'evidence');

    $this->artisan('storage:sync-local-to-s3')
        ->expectsOutputToContain('mendata saja')
        ->expectsOutputToContain('--copy')
        ->assertSuccessful();

    Storage::disk('s3')->assertMissing('form-transfer/invoices/a.pdf');
    Storage::disk('local')->assertExists('form-transfer/invoices/a.pdf');
});

it('copies missing files without deleting local copies or overwriting s3', function (): void {
    Storage::disk('local')->put('form-transfer/invoices/a.pdf', 'invoice');
    Storage::disk('public')->put('waste/evidence/b.jpg', 'evidence');
    Storage::disk('local')->put('documents/template.docx', 'local version');
    Storage::disk('s3')->put('documents/template.docx', 'newer version on s3');

    $this->artisan('storage:sync-local-to-s3', ['--copy' => true])
        ->expectsOutputToContain('2 file disalin')
        ->expectsOutputToContain('isi berbeda dan tidak ditimpa')
        ->assertSuccessful();

    expect(Storage::disk('s3')->get('form-transfer/invoices/a.pdf'))->toBe('invoice')
        ->and(Storage::disk('s3')->get('waste/evidence/b.jpg'))->toBe('evidence')
        ->and(Storage::disk('s3')->get('documents/template.docx'))->toBe('newer version on s3');

    Storage::disk('local')->assertExists('form-transfer/invoices/a.pdf');
    Storage::disk('public')->assertExists('waste/evidence/b.jpg');

    $this->artisan('storage:sync-local-to-s3', ['--copy' => true])->assertSuccessful();
});

it('leaves scratch folders, hidden files and conflicting local copies alone', function (): void {
    Storage::disk('local')->put('livewire-tmp/upload.tmp', 'temporary');
    Storage::disk('local')->put('temp/placeholders/batch.xlsx', 'temporary');
    Storage::disk('public')->put('.gitignore', '*');
    Storage::disk('local')->put('exit-clearance/letters/c.pdf', 'private copy');
    Storage::disk('public')->put('exit-clearance/letters/c.pdf', 'a different public copy');

    $this->artisan('storage:sync-local-to-s3', ['--copy' => true])
        ->expectsOutputToContain('ada di dua disk lokal dengan isi berbeda')
        ->assertSuccessful();

    expect(Storage::disk('s3')->allFiles())->toBe([]);
});

it('can be limited to chosen folders', function (): void {
    Storage::disk('local')->put('form-transfer/invoices/a.pdf', 'invoice');
    Storage::disk('local')->put('waste/evidence/b.jpg', 'evidence');

    $this->artisan('storage:sync-local-to-s3', ['--copy' => true, '--only' => 'waste'])->assertSuccessful();

    expect(Storage::disk('s3')->allFiles())->toBe(['waste/evidence/b.jpg']);
});

it('moves recorded rekrutmen files and repoints their rows, leaving unrecorded files local', function (): void {
    createRekrutmenFileTables();

    Storage::disk('public')->put('rekrutmen/cv/CV-1-budi.pdf', 'cv of budi');
    Storage::disk('public')->put('rekrutmen/photos/1.jpg', 'photo of budi');
    Storage::disk('public')->put('rekrutmen/cv/CV-99-orphan.pdf', 'not linked to any application');
    Storage::disk('s3')->put('rekrutmen/cv/CV-2-sari.pdf', 'cv of sari');
    Storage::disk('s3')->put('rekrutmen/job-postings/moved-by-hand.jpg', 'poster');

    DB::table('rekrutmen_job_applications')->insert([
        ['id' => 1, 'resume_path' => 'rekrutmen/cv/CV-1-budi.pdf', 'resume_disk' => 'public', 'photo_path' => 'rekrutmen/photos/1.jpg', 'photo_disk' => null],
        ['id' => 2, 'resume_path' => 'rekrutmen/cv/CV-2-sari.pdf', 'resume_disk' => 's3', 'photo_path' => '0', 'photo_disk' => null],
    ]);
    DB::table('rekrutmen_job_postings')->insert([
        'id' => 1, 'thumbnail_path' => 'rekrutmen/job-postings/moved-by-hand.jpg', 'thumbnail_disk' => 'public',
    ]);

    $this->artisan('storage:sync-local-to-s3')
        ->expectsOutputToContain('1 catatan rekrutmen siap dialihkan ke disk tujuan, 2 menunggu filenya disalin')
        ->assertSuccessful();

    expect(DB::table('rekrutmen_job_applications')->where('id', 1)->value('resume_disk'))->toBe('public');

    $this->artisan('storage:sync-local-to-s3', ['--copy' => true])
        ->expectsOutputToContain('3 catatan rekrutmen dialihkan ke disk tujuan')
        ->assertSuccessful();

    $budi = DB::table('rekrutmen_job_applications')->where('id', 1)->first();
    $sari = DB::table('rekrutmen_job_applications')->where('id', 2)->first();

    expect($budi->resume_disk)->toBe('s3')
        ->and($budi->photo_disk)->toBe('s3')
        ->and($sari->resume_disk)->toBe('s3')
        ->and($sari->photo_disk)->toBeNull()
        ->and(DB::table('rekrutmen_job_postings')->where('id', 1)->value('thumbnail_disk'))->toBe('s3')
        ->and(Storage::disk('s3')->get('rekrutmen/cv/CV-1-budi.pdf'))->toBe('cv of budi')
        ->and(Storage::disk('s3')->get('rekrutmen/photos/1.jpg'))->toBe('photo of budi');

    Storage::disk('s3')->assertMissing('rekrutmen/cv/CV-99-orphan.pdf');
    Storage::disk('public')->assertExists('rekrutmen/cv/CV-99-orphan.pdf');
    Storage::disk('public')->assertExists('rekrutmen/cv/CV-1-budi.pdf');
});

it('refuses to run when the target is a local disk', function (): void {
    $this->artisan('storage:sync-local-to-s3', ['--disk' => 'public'])
        ->expectsOutputToContain('adalah disk lokal')
        ->assertFailed();
});
