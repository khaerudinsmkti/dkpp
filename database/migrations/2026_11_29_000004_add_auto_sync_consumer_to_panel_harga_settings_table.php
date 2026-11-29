<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('panel_harga_settings', function (Blueprint $table) {
            $table->boolean('auto_sync_consumer_enabled')->default(false)->after('last_auto_send_summary');
            $table->string('auto_sync_consumer_time', 5)->default('08:30')->after('auto_sync_consumer_enabled');
            $table->unsignedBigInteger('auto_sync_market_id')->nullable()->after('auto_sync_consumer_time');
            $table->string('auto_sync_province_id', 10)->default('12')->after('auto_sync_market_id');
            $table->date('last_auto_sync_date')->nullable()->after('auto_sync_province_id');
            $table->timestamp('last_auto_sync_at')->nullable()->after('last_auto_sync_date');
            $table->string('last_auto_sync_summary', 255)->nullable()->after('last_auto_sync_at');
        });
    }

    public function down(): void
    {
        Schema::table('panel_harga_settings', function (Blueprint $table) {
            $table->dropColumn([
                'auto_sync_consumer_enabled',
                'auto_sync_consumer_time',
                'auto_sync_market_id',
                'auto_sync_province_id',
                'last_auto_sync_date',
                'last_auto_sync_at',
                'last_auto_sync_summary',
            ]);
        });
    }
};
