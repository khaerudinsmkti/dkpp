<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('panel_harga_settings', function (Blueprint $table) {
            $table->boolean('auto_sync_ciayumajakuning_enabled')->default(true)->after('last_auto_sync_summary');
            $table->string('auto_sync_ciayumajakuning_time', 5)->default('16:00')->after('auto_sync_ciayumajakuning_enabled');
            $table->date('last_auto_sync_ciayumajakuning_date')->nullable()->after('auto_sync_ciayumajakuning_time');
            $table->timestamp('last_auto_sync_ciayumajakuning_at')->nullable()->after('last_auto_sync_ciayumajakuning_date');
            $table->text('last_auto_sync_ciayumajakuning_summary')->nullable()->after('last_auto_sync_ciayumajakuning_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('panel_harga_settings', function (Blueprint $table) {
            $table->dropColumn([
                'auto_sync_ciayumajakuning_enabled',
                'auto_sync_ciayumajakuning_time',
                'last_auto_sync_ciayumajakuning_date',
                'last_auto_sync_ciayumajakuning_at',
                'last_auto_sync_ciayumajakuning_summary',
            ]);
        });
    }
};
