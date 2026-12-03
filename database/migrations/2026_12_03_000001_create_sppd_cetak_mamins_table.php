<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('sppd_cetak_mamins')) {
            return;
        }

        Schema::create('sppd_cetak_mamins', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sub_kegiatan_id')->nullable()->constrained('sppd_sub_kegiatans')->nullOnDelete();
            $table->foreignId('dpa_id')->nullable()->constrained('sppd_dpas')->nullOnDelete();
            $table->foreignId('kepala_dinas_id')->nullable()->constrained('sppd_pejabats')->nullOnDelete();
            $table->string('jenis', 40);
            $table->string('kode_rekening', 60);
            $table->string('uraian', 255);
            $table->decimal('jumlah', 15, 2)->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sppd_cetak_mamins');
    }
};
