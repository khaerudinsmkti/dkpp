<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('sppd_luar_kotas') && ! Schema::hasColumn('sppd_luar_kotas', 'perihal_surat')) {
            Schema::table('sppd_luar_kotas', function (Blueprint $table) {
                $table->text('perihal_surat')->nullable()->after('tanggal_surat');
            });
        }

        if (Schema::hasTable('sppd_dalam_kotas') && ! Schema::hasColumn('sppd_dalam_kotas', 'perihal_surat')) {
            Schema::table('sppd_dalam_kotas', function (Blueprint $table) {
                $table->text('perihal_surat')->nullable()->after('nomor_spt');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('sppd_luar_kotas') && Schema::hasColumn('sppd_luar_kotas', 'perihal_surat')) {
            Schema::table('sppd_luar_kotas', function (Blueprint $table) {
                $table->dropColumn('perihal_surat');
            });
        }

        if (Schema::hasTable('sppd_dalam_kotas') && Schema::hasColumn('sppd_dalam_kotas', 'perihal_surat')) {
            Schema::table('sppd_dalam_kotas', function (Blueprint $table) {
                $table->dropColumn('perihal_surat');
            });
        }
    }
};
