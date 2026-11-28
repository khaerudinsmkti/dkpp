<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('realisasi_anggaran_locks')) {
            Schema::table('realisasi_anggaran_locks', function (Blueprint $table) {
                if (! Schema::hasColumn('realisasi_anggaran_locks', 'is_perubahan_locked')) {
                    $table->boolean('is_perubahan_locked')->default(false)->after('locked_by');
                }
                if (! Schema::hasColumn('realisasi_anggaran_locks', 'perubahan_locked_at')) {
                    $table->timestamp('perubahan_locked_at')->nullable()->after('is_perubahan_locked');
                }
                if (! Schema::hasColumn('realisasi_anggaran_locks', 'perubahan_locked_by')) {
                    $table->string('perubahan_locked_by', 120)->nullable()->after('perubahan_locked_at');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('realisasi_anggaran_locks')) {
            Schema::table('realisasi_anggaran_locks', function (Blueprint $table) {
                $cols = array_values(array_filter(
                    ['is_perubahan_locked', 'perubahan_locked_at', 'perubahan_locked_by'],
                    fn (string $c) => Schema::hasColumn('realisasi_anggaran_locks', $c)
                ));
                if (! empty($cols)) {
                    $table->dropColumn($cols);
                }
            });
        }
    }
};
