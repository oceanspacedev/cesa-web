<?php

use App\Support\ManagedFileStorage;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use Webkul\Chatter\Traits\HasChatter;

uses(TestCase::class);

class ChatterStorageTestRecord extends Model
{
    use HasChatter;

    public $timestamps = false;

    protected $table = 'chatter_storage_test_records';
}

beforeEach(function (): void {
    Storage::fake('local');
    Storage::fake('public');
    Storage::fake('s3');
    config()->set('filesystems.default', 's3');
    config()->set('filament.default_filesystem_disk', 's3');

    Schema::create('chatter_storage_test_records', function (Blueprint $table): void {
        $table->id();
    });

    Schema::create('chatter_attachments', function (Blueprint $table): void {
        $table->id();
        $table->unsignedBigInteger('company_id')->nullable();
        $table->unsignedBigInteger('creator_id')->nullable();
        $table->unsignedBigInteger('message_id')->nullable();
        $table->string('file_size')->nullable();
        $table->string('name')->nullable();
        $table->morphs('messageable');
        $table->string('file_path')->nullable();
        $table->string('original_file_name')->nullable();
        $table->string('mime_type')->nullable();
        $table->timestamps();
    });
});

it('reads attachment metadata from the upload disk instead of local storage', function (): void {
    $this->freezeTime();
    Storage::disk('s3')->put('chats-attachments/report.txt', 'twelve bytes');

    $attachment = ChatterStorageTestRecord::query()->create()
        ->addAttachments(['chats-attachments/report.txt'])
        ->sole();

    expect($attachment->file_path)->toBe('chats-attachments/report.txt')
        ->and($attachment->mime_type)->toBe('text/plain')
        ->and((int) $attachment->file_size)->toBe(12)
        ->and($attachment->url)->toBe(Storage::disk('s3')->temporaryUrl(
            'chats-attachments/report.txt',
            now()->addMinutes(ManagedFileStorage::SIGNED_URL_MINUTES),
        ));
});

it('removes the stored file from the upload disk with the attachment', function (): void {
    Storage::disk('s3')->put('chats-attachments/report.txt', 'remote');

    $record = ChatterStorageTestRecord::query()->create();
    $attachment = $record->addAttachments(['chats-attachments/report.txt'])->sole();

    expect($record->attachmentExists($attachment->id))->toBeTrue()
        ->and($record->removeAttachment($attachment->id))->toBeTrue();

    Storage::disk('s3')->assertMissing('chats-attachments/report.txt');
});

it('still finds and removes attachments left on the legacy public disk', function (): void {
    Storage::disk('public')->put('chats-attachments/old.txt', 'legacy');

    $record = ChatterStorageTestRecord::query()->create();
    $attachment = $record->addAttachments(['chats-attachments/old.txt'])->sole();

    expect((int) $attachment->file_size)->toBe(6)
        ->and($record->attachmentExists($attachment->id))->toBeTrue();

    $attachment->delete();

    Storage::disk('public')->assertMissing('chats-attachments/old.txt');
});
