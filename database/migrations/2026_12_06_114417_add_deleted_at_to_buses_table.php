<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Soft delete for buses: adds the nullable deleted_at column.
 *   NULL      = active bus
 *   timestamp = archived (deleted) bus, still kept in the database
 */
return new class extends Migration
{
    public function up(): void
    {
        // Skipped if a groupmate's database already has the column from the earlier version of this migration.
        if (Schema::hasColumn('buses', 'deleted_at')) {
            return;
        }

        Schema::table('buses', function (Blueprint $table) {
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::table('buses', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });
    }
};
