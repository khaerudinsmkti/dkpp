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
        Schema::create('ciayumajakuning_cities', function (Blueprint $table) {
            $table->id();
            $table->string('province_id', 10)->default('12');
            $table->unsignedInteger('city_id')->unique();
            $table->string('city_name', 120);
            $table->string('short_name', 60);
            $table->boolean('is_reference')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        $now = now();
        DB::table('ciayumajakuning_cities')->insert([
            [
                'province_id' => '12',
                'city_id' => 170,
                'city_name' => 'Kab. Indramayu',
                'short_name' => 'Indramayu',
                'is_reference' => true,
                'is_active' => true,
                'sort_order' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'province_id' => '12',
                'city_id' => 167,
                'city_name' => 'Kab. Cirebon',
                'short_name' => 'Kab. Cirebon',
                'is_reference' => false,
                'is_active' => true,
                'sort_order' => 2,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'province_id' => '12',
                'city_id' => 180,
                'city_name' => 'Kota Cirebon',
                'short_name' => 'Kota Cirebon',
                'is_reference' => false,
                'is_active' => true,
                'sort_order' => 3,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'province_id' => '12',
                'city_id' => 168,
                'city_name' => 'Kab. Majalengka',
                'short_name' => 'Majalengka',
                'is_reference' => false,
                'is_active' => true,
                'sort_order' => 4,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'province_id' => '12',
                'city_id' => 166,
                'city_name' => 'Kab. Kuningan',
                'short_name' => 'Kuningan',
                'is_reference' => false,
                'is_active' => true,
                'sort_order' => 5,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);

        Schema::create('harga_ciayumajakuning', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('city_id')->index();
            $table->string('city_name', 120);
            $table->unsignedInteger('bapanas_commodity_id')->index();
            $table->string('commodity_name', 150);
            $table->foreignId('commodity_id')->nullable()->constrained('commodities')->nullOnDelete();
            $table->string('unit', 50)->default('Rp./Kg');
            $table->date('date')->index();
            $table->decimal('price', 14, 2)->default(0);
            $table->decimal('yesterday_price', 14, 2)->default(0);
            $table->decimal('gap', 14, 2)->default(0);
            $table->decimal('gap_percentage', 8, 2)->default(0);
            $table->string('gap_change', 20)->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();

            $table->unique(['city_id', 'bapanas_commodity_id', 'date'], 'harga_ciayumajakuning_city_comm_date_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('harga_ciayumajakuning');
        Schema::dropIfExists('ciayumajakuning_cities');
    }
};
