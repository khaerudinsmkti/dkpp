<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('harga_silinda', function (Blueprint $table) {
            $table->id();
            $table->string('location_id', 20)->default('405')->index();
            $table->string('location_name', 120)->default('Pasar Indramayu');
            $table->unsignedInteger('commodity_id')->index();
            $table->string('commodity_name', 150);
            $table->string('unit', 30)->default('Kg');
            $table->date('date')->index();
            $table->decimal('price', 14, 2)->default(0);
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();

            $table->unique(['location_id', 'commodity_id', 'date'], 'harga_silinda_loc_comm_date_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('harga_silinda');
    }
};
