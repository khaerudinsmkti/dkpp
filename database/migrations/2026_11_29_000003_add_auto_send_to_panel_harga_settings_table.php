<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('panel_harga_settings', function (Blueprint $table) {
            $table->boolean('auto_send_enabled')->default(false)->after('token_subject');
            $table->string('auto_send_start_time', 5)->default('06:00')->after('auto_send_enabled');
            $table->string('auto_send_end_time', 5)->default('07:00')->after('auto_send_start_time');
            $table->boolean('auto_copy_if_empty')->default(true)->after('auto_send_end_time');
            $table->timestamp('next_auto_send_at')->nullable()->after('auto_copy_if_empty');
            $table->date('last_auto_send_date')->nullable()->after('next_auto_send_at');
            $table->timestamp('last_auto_send_at')->nullable()->after('last_auto_send_date');
            $table->string('last_auto_send_summary', 255)->nullable()->after('last_auto_send_at');
        });
    }

    public function down(): void
    {
        Schema::table('panel_harga_settings', function (Blueprint $table) {
            $table->dropColumn([
                'auto_send_enabled',
                'auto_send_start_time',
                'auto_send_end_time',
                'auto_copy_if_empty',
                'next_auto_send_at',
                'last_auto_send_date',
                'last_auto_send_at',
                'last_auto_send_summary',
            ]);
        });
    }
};
