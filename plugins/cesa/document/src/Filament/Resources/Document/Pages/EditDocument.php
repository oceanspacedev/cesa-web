<?php

namespace Cesa\Document\Filament\Resources\Document\Pages;

use App\Support\ManagedFileStorage;
use Cesa\Document\Filament\Resources\DocumentResource;
use Cesa\Document\Services\DocxService;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;

class EditDocument extends EditRecord
{
    protected static string $resource = DocumentResource::class;

    protected function mutateFormDataBeforeSave(array $data): array
    {
        if (($data['source_type'] ?? null) === 'docx' && ! empty($data['docx_path'])) {
            try {
                $disk = ManagedFileStorage::diskContaining($data['docx_path'])
                    ?? throw new \RuntimeException('DOCX template not found.');
                $data['content'] = app(DocxService::class)->toHtml(ManagedFileStorage::localPath($disk, $data['docx_path']));
            } catch (\Throwable) {
                Notification::make()
                    ->title(__('document::filament/resources/document.notifications.docx_conversion_failed.title'))
                    ->warning()
                    ->send();
            }
        }

        return $data;
    }
}
