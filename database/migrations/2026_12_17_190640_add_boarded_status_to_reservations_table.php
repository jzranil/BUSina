<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            $table->enum('status', ['pending', 'approved', 'rejected', 'canceled', 'boarded'])
                ->default('pending')
                ->change();
            $table->timestamp('boarded_at')->nullable()->after('reviewed_at');
        });
    }

    public function down(): void
    {
        DB::table('reservations')->where('status', 'boarded')->update(['status' => 'approved']);

        Schema::table('reservations', function (Blueprint $table) {
            $table->dropColumn('boarded_at');
            $table->enum('status', ['pending', 'approved', 'rejected', 'canceled'])
                ->default('pending')
                ->change();
        });
    }
};
