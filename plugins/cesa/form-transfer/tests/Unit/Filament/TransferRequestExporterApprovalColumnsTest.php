<?php

namespace Cesa\FormTransfer\Tests\Unit\Filament;

use Cesa\FormTransfer\Filament\Exports\TransferRequestExporter;
use Cesa\FormTransfer\Models\TransferRequest;
use Cesa\FormTransfer\Tests\FormTransferTestCase;
use Filament\Actions\Exports\Models\Export;

class TransferRequestExporterApprovalColumnsTest extends FormTransferTestCase
{
    public function test_it_exports_approver_name_status_and_noted_at(): void
    {
        $row = $this->exportApprovalColumns([[
            'name'     => 'Angeline Setiadi',
            'status'   => 'approved',
            'noted_at' => '2026-12-16T07:42:34Z',
        ]]);

        $this->assertSame([
            'approver_names'    => 'Angeline Setiadi',
            'approver_statuses' => 'Disetujui',
            'approver_noted_at' => '16 Des 2026 14:42',
        ], $row);
    }

    public function test_it_exports_one_numbered_line_per_approval_step(): void
    {
        $row = $this->exportApprovalColumns([
            ['name' => 'Angeline Setiadi', 'status' => 'approved', 'noted_at' => '2026-12-16T07:42:34Z'],
            ['name' => 'Budi', 'status' => 'pending', 'noted_at' => null],
        ]);

        $this->assertSame("1. Angeline Setiadi\n2. Budi", $row['approver_names']);
        $this->assertSame("1. 16 Des 2026 14:42\n2. -", $row['approver_noted_at']);
    }

    /**
     * @param  array<int, array<string, mixed>>  $approvals
     * @return array<string, string>
     */
    protected function exportApprovalColumns(array $approvals): array
    {
        app()->setLocale('id');
        config()->set('app.timezone', 'Asia/Jakarta');

        $record = new TransferRequest;
        $record->approvals = $approvals;

        $columnMap = [
            'approver_names'    => 'Nama Pengesah',
            'approver_statuses' => 'Status Pengesah',
            'approver_noted_at' => 'Tercatat Pada',
        ];

        $exporter = new TransferRequestExporter(new Export, $columnMap, []);

        return array_combine(array_keys($columnMap), $exporter($record));
    }
}
