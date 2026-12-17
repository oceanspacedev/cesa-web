<?php

namespace Cesa\Document\Filament\Resources\Document\Pages;

use App\Support\ManagedFileStorage;
use Cesa\Document\Filament\Resources\DocumentResource;
use Cesa\Document\Services\DocxService;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;

class CreateDocument extends CreateRecord
{
    protected static string $resource = DocumentResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        if (($data['source_type'] ?? null) === 'docx' && ! empty($data['docx_path'])) {
            try {
                $disk = ManagedFileStorage::diskContaining($data['docx_path'])
                    ?? throw new \RuntimeException('DOCX template not found.');
                $data['content'] = app(DocxService::class)->toHtml(ManagedFileStorage::localPath($disk, $data['docx_path']));
            } catch (\Throwable) {
                Notification::make()
                    ->title(__('document::filament/resources/document.notifications.docx_missing.title'))
                    ->danger()
                    ->send();
            }
        }

        return $data;
    }
}
