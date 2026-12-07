<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('silinda_settings', function (Blueprint $table) {
            $table->id();
            $table->boolean('auto_sync_enabled')->default(true);
            $table->string('sync_time', 5)->default('12:30');
            $table->date('last_auto_sync_date')->nullable();
            $table->string('last_auto_sync_status', 20)->nullable();
            $table->text('last_auto_sync_message')->nullable();
            $table->timestamps();
        });

        DB::table('silinda_settings')->insert([
            'auto_sync_enabled' => true,
            'sync_time' => '12:30',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('silinda_settings');
    }
};
