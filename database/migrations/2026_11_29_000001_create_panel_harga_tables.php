<?php

use App\Models\Role;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('panel_harga_settings', function (Blueprint $table) {
            $table->id();
            $table->string('api_url', 500)->default('https://api-panelhargav2.badanpangan.go.id/api/cms/report/eceran/store');
            $table->text('encrypted_token')->nullable();
            $table->string('token_masked', 100)->nullable();
            $table->timestamp('token_expires_at')->nullable();
            $table->string('token_subject', 100)->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('panel_harga_logs', function (Blueprint $table) {
            $table->id();
            $table->string('batch_code', 50)->index();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('nama_usaha', 255);
            $table->string('location_name', 255)->nullable();
            $table->string('location', 500)->nullable();
            $table->string('responden_name', 255)->nullable();
            $table->string('responden_phone', 100)->nullable();
            $table->string('alasan_laporan', 500)->nullable();
            $table->unsignedInteger('filled_commodities_count')->default(0);
            $table->string('status', 20)->default('failed')->index(); // success | failed
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->text('response_message')->nullable();
            $table->json('payload')->nullable();
            $table->json('response_body')->nullable();
            $table->timestamp('sent_at')->nullable()->index();
            $table->timestamps();
        });

        // Tambahkan role khusus Petugas Panel Harga jika belum ada
        if (Schema::hasTable('roles')) {
            $exists = Role::where('slug', 'panel-harga')->exists();
            if (! $exists) {
                Role::create([
                    'name' => 'Petugas Panel Harga',
                    'slug' => 'panel-harga',
                    'description' => 'Role khusus pengelola upload Excel, pengaturan token, dan pengiriman data ke API Panel Harga Badan Pangan Nasional.',
                    'color' => 'teal',
                    'is_system' => true,
                    'is_active' => true,
                    'permissions' => Role::buildMatrix([
                        'panel_harga' => 'all',
                    ]),
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('panel_harga_logs');
        Schema::dropIfExists('panel_harga_settings');

        if (Schema::hasTable('roles')) {
            Role::where('slug', 'panel-harga')->delete();
        }
    }
};
