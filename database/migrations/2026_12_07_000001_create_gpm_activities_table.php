<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gpm_activities', function (Blueprint $table) {
            $table->id();
            $table->string('nama_kegiatan', 255);
            $table->date('tanggal_pelaksanaan')->index();
            $table->string('kecamatan', 120)->index();
            $table->string('desa', 120)->index();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->string('sumber_dana', 150)->nullable();
            $table->text('keterangan')->nullable();
            $table->json('dokumentasi')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gpm_activities');
    }
};
