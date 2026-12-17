<?php

namespace Cesa\ExitClearance\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Auth;
use Webkul\Security\Models\User;
use Webkul\Security\Traits\HasNullableCreator;

class Approver extends Model
{
    use HasFactory, HasNullableCreator, SoftDeletes;

    protected $table = 'exit_clearance_approvers';

    protected $fillable = [
        'name',
        'email',
        'phone',
        'title',
        'creator_id',
    ];

    protected $casts = [
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::deleting(function (Approver $approver): void {
            if ($approver->isForceDeleting() && $approver->trashed()) {
                return;
            }

            $approver->recordDeletedBy();
        });

        static::restoring(function (Approver $approver): void {
            if ($approver->hasCreatorColumn('deleted_by_id')) {
                $approver->deleted_by_id = null;
            }
        });
    }

    public function deletedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'deleted_by_id')->withTrashed();
    }

    protected function recordDeletedBy(): void
    {
        if (! Auth::check() || ! $this->hasCreatorColumn('deleted_by_id')) {
            return;
        }

        $this->forceFill(['deleted_by_id' => Auth::id()])->saveQuietly();
    }

    protected function getAssignmentColumn(): ?string
    {
        return null;
    }

    public function departments(): BelongsToMany
    {
        return $this->belongsToMany(Department::class, 'exit_clearance_department_approver', 'approver_id', 'department_id')
            ->withTrashed();
    }

    public function requests(): BelongsToMany
    {
        return $this->belongsToMany(Request::class, 'exit_clearance_request_approver', 'approver_id', 'request_id')
            ->withPivot(['approved_at', 'notes', 'status'])
            ->withTimestamps()
            ->withTrashed();
    }
}
