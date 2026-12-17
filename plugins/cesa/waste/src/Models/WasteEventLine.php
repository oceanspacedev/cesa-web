<?php

namespace Cesa\Waste\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WasteEventLine extends Model
{
    use HasFactory;

    protected $table = 'waste_event_lines';

    protected $fillable = [
        'event_id', 'item_id', 'item_code', 'item_name', 'item_type', 'unit', 'unit_label', 'quantity', 'reason', 'line_role',
        'sm_checked', 'audit_checked',
    ];

    protected function casts(): array
    {
        return [
            'quantity'      => 'decimal:4',
            'sm_checked'    => 'boolean',
            'audit_checked' => 'boolean',
        ];
    }

    /**
     * Render a stored decimal quantity without trailing zeros, e.g. 1.0000 → 1 and 2.5000 → 2.5.
     */
    public static function formatQuantity(mixed $quantity): string
    {
        $normalized = rtrim(rtrim(number_format((float) $quantity, 4, '.', ''), '0'), '.');

        return $normalized === '' || $normalized === '-0' ? '0' : $normalized;
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(WasteEvent::class, 'event_id');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(WasteItem::class, 'item_id');
    }
}
