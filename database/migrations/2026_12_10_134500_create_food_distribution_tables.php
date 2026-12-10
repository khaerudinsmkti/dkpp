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
        Schema::create('distribution_regions', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('province_code', 10)->nullable()->index();
            $table->string('province_name', 120)->index();
            $table->string('name', 150)->index();
            $table->string('raw_name', 150);
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);
            $table->boolean('is_origin_default')->default(false);
            $table->timestamps();
        });

        Schema::create('food_distributions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('commodity_id')->constrained('commodities')->cascadeOnDelete();
            $table->string('direction', 10)->default('out')->index(); // 'out' = Keluar dari Indramayu, 'in' = Masuk ke Indramayu
            $table->foreignId('origin_region_id')->constrained('distribution_regions')->cascadeOnDelete();
            $table->foreignId('destination_region_id')->constrained('distribution_regions')->cascadeOnDelete();
            $table->date('distribution_date')->index();
            $table->decimal('volume', 14, 2)->default(0);
            $table->string('unit', 30)->default('Ton');
            $table->string('transport_mode', 80)->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        $this->seedRegionsFromGeoJson();
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('food_distributions');
        Schema::dropIfExists('distribution_regions');
    }

    private function seedRegionsFromGeoJson(): void
    {
        $path = public_path('geojson/indonesia-kabupaten.geojson');
        if (! is_file($path)) {
            return;
        }

        $json = json_decode((string) file_get_contents($path), true);
        $features = is_array($json['features'] ?? null) ? $json['features'] : [];
        if (count($features) === 0) {
            return;
        }

        $now = now();
        $rows = [];
        $seenCodes = [];

        foreach ($features as $idx => $feature) {
            $props = is_array($feature['properties'] ?? null) ? $feature['properties'] : [];
            $code = trim((string) ($props['KDPKAB'] ?? ''));
            $rawName = trim((string) ($props['WADMKK'] ?? ''));
            $provinceName = trim((string) ($props['WADMPR'] ?? ''));
            $provinceCode = trim((string) ($props['KDPPUM'] ?? ''));

            if ($code === '') {
                $code = 'REG-'.($idx + 1);
            }
            if ($rawName === '' || isset($seenCodes[$code])) {
                continue;
            }

            [$lat, $lng] = $this->extractCentroid($feature['geometry'] ?? []);
            if ($lat === null || $lng === null) {
                continue;
            }

            $displayName = $rawName;
            if (
                ! str_starts_with(strtolower($rawName), 'kota') &&
                ! str_starts_with(strtolower($rawName), 'kab.') &&
                ! str_starts_with(strtolower($rawName), 'kabupaten')
            ) {
                $displayName = 'Kab. '.$rawName;
            }

            $seenCodes[$code] = true;
            $rows[] = [
                'code' => $code,
                'province_code' => $provinceCode !== '' ? $provinceCode : null,
                'province_name' => $provinceName !== '' ? $provinceName : '-',
                'name' => $displayName,
                'raw_name' => $rawName,
                'latitude' => round($lat, 7),
                'longitude' => round($lng, 7),
                'is_origin_default' => $code === '32.12' || strcasecmp($rawName, 'Indramayu') === 0,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        foreach (array_chunk($rows, 100) as $chunk) {
            DB::table('distribution_regions')->insert($chunk);
        }
    }

    /**
     * Hitung titik tengah (centroid) dari Polygon / MultiPolygon GeoJSON [lng, lat].
     *
     * @param  array<string, mixed>  $geometry
     * @return array{0: float|null, 1: float|null}
     */
    private function extractCentroid(array $geometry): array
    {
        $type = (string) ($geometry['type'] ?? '');
        $coords = $geometry['coordinates'] ?? null;
        if (! is_array($coords) || empty($coords)) {
            return [null, null];
        }

        $rings = [];
        if ($type === 'Polygon') {
            $rings[] = $coords[0] ?? [];
        } elseif ($type === 'MultiPolygon') {
            // Pilih polygon terluas (dengan jumlah titik terbanyak) agar centroid berada di daratan utama
            $largestRing = [];
            foreach ($coords as $poly) {
                $outer = $poly[0] ?? [];
                if (count($outer) > count($largestRing)) {
                    $largestRing = $outer;
                }
            }
            if (! empty($largestRing)) {
                $rings[] = $largestRing;
            }
        }

        if (empty($rings[0])) {
            return [null, null];
        }

        $sumLat = 0.0;
        $sumLng = 0.0;
        $count = 0;

        foreach ($rings[0] as $pt) {
            if (! is_array($pt) || count($pt) < 2) {
                continue;
            }
            $sumLng += (float) $pt[0];
            $sumLat += (float) $pt[1];
            $count++;
        }

        if ($count === 0) {
            return [null, null];
        }

        return [$sumLat / $count, $sumLng / $count];
    }
};
