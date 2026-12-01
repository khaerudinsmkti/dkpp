<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('sppd_dalam_kotas')) {
            return;
        }

        Schema::table('sppd_dalam_kotas', function (Blueprint $table) {
            if (! Schema::hasColumn('sppd_dalam_kotas', 'tanpa_surat')) {
                $table->boolean('tanpa_surat')->default(true)->after('nomor_spt');
            }
            if (! Schema::hasColumn('sppd_dalam_kotas', 'pengirim_surat')) {
                $table->text('pengirim_surat')->nullable()->after('tanpa_surat');
            }
            if (! Schema::hasColumn('sppd_dalam_kotas', 'nomor_surat')) {
                $table->string('nomor_surat', 150)->nullable()->after('pengirim_surat');
            }
            if (! Schema::hasColumn('sppd_dalam_kotas', 'tanggal_surat')) {
                $table->date('tanggal_surat')->nullable()->after('nomor_surat');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('sppd_dalam_kotas')) {
            return;
        }

        Schema::table('sppd_dalam_kotas', function (Blueprint $table) {
            $cols = array_filter(
                ['tanpa_surat', 'pengirim_surat', 'nomor_surat', 'tanggal_surat'],
                fn (string $c) => Schema::hasColumn('sppd_dalam_kotas', $c)
            );
            if (! empty($cols)) {
                $table->dropColumn($cols);
            }
        });
    }
};
