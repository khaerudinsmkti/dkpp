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
        Schema::create('silinda_commodities', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('commodity_id')->unique();
            $table->string('name', 150);
            $table->string('unit', 30)->default('Kg');
            $table->string('image', 255)->nullable();
            $table->unsignedInteger('order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        $defaults = [
            ['commodity_id' => 24, 'name' => 'Beras Premium', 'unit' => 'Kg'],
            ['commodity_id' => 1, 'name' => 'Beras Medium', 'unit' => 'Kg'],
            ['commodity_id' => 2, 'name' => 'Cabai Merah', 'unit' => 'Kg'],
            ['commodity_id' => 17, 'name' => 'Cabai Merah Keriting', 'unit' => 'Kg'],
            ['commodity_id' => 18, 'name' => 'Cabai Rawit Merah', 'unit' => 'Kg'],
            ['commodity_id' => 3, 'name' => 'Bawang Merah', 'unit' => 'Kg'],
            ['commodity_id' => 15, 'name' => 'Bawang Putih', 'unit' => 'Kg'],
            ['commodity_id' => 4, 'name' => 'Daging Ayam Broiler', 'unit' => 'Kg'],
            ['commodity_id' => 5, 'name' => 'Telur Ayam Ras', 'unit' => 'Kg'],
            ['commodity_id' => 6, 'name' => 'Daging Sapi', 'unit' => 'Kg'],
            ['commodity_id' => 7, 'name' => 'Minyak Goreng Kemasan', 'unit' => 'Liter'],
            ['commodity_id' => 26, 'name' => 'Minyak Goreng Curah', 'unit' => 'Liter'],
            ['commodity_id' => 113, 'name' => 'Minyak Kita', 'unit' => 'Liter'],
            ['commodity_id' => 8, 'name' => 'Gula Pasir', 'unit' => 'Kg'],
            ['commodity_id' => 11, 'name' => 'Kacang Kedelai', 'unit' => 'Kg'],
            ['commodity_id' => 12, 'name' => 'Tepung Terigu Curah', 'unit' => 'Kg'],
            ['commodity_id' => 88, 'name' => 'Tepung Segitiga Biru', 'unit' => 'Kg'],
            ['commodity_id' => 33, 'name' => 'Garam', 'unit' => 'Kg'],
            ['commodity_id' => 45, 'name' => 'Ikan Kembung', 'unit' => 'Kg'],
            ['commodity_id' => 72, 'name' => 'Ikan Bandeng', 'unit' => 'Kg'],
        ];

        $now = now();
        $rows = [];
        foreach ($defaults as $idx => $item) {
            $rows[] = [
                'commodity_id' => $item['commodity_id'],
                'name' => $item['name'],
                'unit' => $item['unit'],
                'image' => null,
                'order' => $idx + 1,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        DB::table('silinda_commodities')->insert($rows);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('silinda_commodities');
    }
};
