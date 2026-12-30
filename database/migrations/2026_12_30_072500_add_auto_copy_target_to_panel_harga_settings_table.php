<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('panel_harga_settings', function (Blueprint $table) {
            $table->string('auto_copy_target', 16)->default('tomorrow')->after('auto_copy_time');
        });
    }

    public function down(): void
    {
        Schema::table('panel_harga_settings', function (Blueprint $table) {
            $table->dropColumn('auto_copy_target');
        });
    }
};
