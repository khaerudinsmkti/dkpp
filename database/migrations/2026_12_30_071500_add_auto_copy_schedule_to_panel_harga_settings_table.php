<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('panel_harga_settings', function (Blueprint $table) {
            $table->string('auto_copy_time', 5)->default('05:30')->after('auto_copy_if_empty');
            $table->date('last_auto_copy_date')->nullable()->after('auto_copy_time');
            $table->timestamp('last_auto_copy_at')->nullable()->after('last_auto_copy_date');
            $table->string('last_auto_copy_summary')->nullable()->after('last_auto_copy_at');
        });
    }

    public function down(): void
    {
        Schema::table('panel_harga_settings', function (Blueprint $table) {
            $table->dropColumn([
                'auto_copy_time',
                'last_auto_copy_date',
                'last_auto_copy_at',
                'last_auto_copy_summary',
            ]);
        });
    }
};
