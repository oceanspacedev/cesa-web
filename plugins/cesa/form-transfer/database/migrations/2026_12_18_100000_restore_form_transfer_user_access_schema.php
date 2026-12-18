<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Recreate the form-transfer access schema where it has gone missing even though
     * 2026_02_05_000001_create_form_transfer_user_accesses_table is recorded as migrated.
     * Without it the per-form access filter is skipped and the form pages fail to load.
     */
    public function up(): void
    {
        if (! Schema::hasTable('form_transfer_user_accesses')) {
            Schema::create('form_transfer_user_accesses', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('form_transfer_id')->constrained('form_transfers')->cascadeOnDelete();
                $table->timestamps();

                $table->unique(['user_id', 'form_transfer_id'], 'form_transfer_user_access_unique');
            });
        }

        if (! Schema::hasColumn('users', 'has_all_form_transfer_access')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->boolean('has_all_form_transfer_access')->default(false)->after('resource_permission');
            });
        }
    }

    public function down(): void
    {
        // Nothing to undo: the original migration owns this schema.
    }
};
