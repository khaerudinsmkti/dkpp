<?php

namespace App\Services;

use App\Models\CiayumajakuningCity;
use App\Models\Commodity;
use App\Models\HargaCiayumajakuning;
use Carbon\Carbon;
use Illuminate\Support\Facades\Http;

class CiayumajakuningSyncService
{
    public const BAPANAS_FRONT_URL = 'https://api-panelhargav2.badanpangan.go.id/api/front/harga-pangan-informasi';

    /**
     * Tarik harga konsumen seluruh kab/kota Ciayumajakuning aktif dari API publik Bapanas
     * dan simpan ke tabel khusus `harga_ciayumajakuning`.
     *
     * @return array<string, mixed>
     */
    public function syncAllCities(): array
    {
        $cities = CiayumajakuningCity::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get();

        if ($cities->isEmpty()) {
            return [
                'ok' => false,
                'message' => 'Tidak ada kab/kota Ciayumajakuning yang aktif.',
                'synced_cities' => 0,
                'failed_cities' => [],
                'total_rows' => 0,
                'per_city' => [],
            ];
        }

        $commoditiesByName = Commodity::all()->keyBy(fn (Commodity $c) => $this->normalizeName($c->name));
        $todayYmd = Carbon::now('Asia/Jakarta')->toDateString();
        $now = now();

        $syncedCities = 0;
        $failedCities = [];
        $totalRows = 0;
        $perCity = [];

        foreach ($cities as $city) {
            try {
                $response = Http::withHeaders([
                    'Accept' => 'application/json',
                    'Origin' => 'https://panelharga.badanpangan.go.id',
                    'Referer' => 'https://panelharga.badanpangan.go.id/',
                ])
                    ->timeout(25)
                    ->get(self::BAPANAS_FRONT_URL, [
                        'province_id' => $city->province_id ?: '12',
                        'city_id' => $city->city_id,
                        'level_harga_id' => 3,
                    ]);
            } catch (\Throwable $e) {
                $failedCities[] = "{$city->city_name}: {$e->getMessage()}";

                continue;
            }

            if (! $response->successful()) {
                $failedCities[] = "{$city->city_name}: HTTP {$response->status()}";

                continue;
            }

            $json = $response->json();
            $rows = is_array($json['data'] ?? null) ? $json['data'] : [];
            if (count($rows) === 0) {
                $failedCities[] = "{$city->city_name}: data kosong";

                continue;
            }

            $citySaved = 0;
            $cityNonZero = 0;

            foreach ($rows as $row) {
                if (! is_array($row)) {
                    continue;
                }

                $bapanasCommodityId = (int) ($row['id'] ?? 0);
                $commodityName = trim((string) ($row['name'] ?? ''));
                if ($bapanasCommodityId <= 0 || $commodityName === '') {
                    continue;
                }

                $unit = trim((string) ($row['satuan'] ?? 'Rp./Kg')) ?: 'Rp./Kg';
                $todayPrice = is_numeric($row['today'] ?? null) ? (float) $row['today'] : 0.0;
                $yesterdayPrice = is_numeric($row['yesterday'] ?? null) ? (float) $row['yesterday'] : 0.0;
                $gap = is_numeric($row['gap'] ?? null) ? (float) $row['gap'] : 0.0;
                $gapPercentage = is_numeric($row['gap_percentage'] ?? null) ? (float) $row['gap_percentage'] : 0.0;
                $gapChange = isset($row['gap_change']) ? (string) $row['gap_change'] : null;

                $matchedCommodity = $commoditiesByName->get($this->normalizeName($commodityName));

                $existingToday = HargaCiayumajakuning::query()
                    ->where('city_id', $city->city_id)
                    ->where('bapanas_commodity_id', $bapanasCommodityId)
                    ->whereDate('date', $todayYmd)
                    ->first();

                if ($todayPrice > 0 || ! $existingToday || $existingToday->price <= 0) {
                    HargaCiayumajakuning::updateOrCreate(
                        [
                            'city_id' => $city->city_id,
                            'bapanas_commodity_id' => $bapanasCommodityId,
                            'date' => $todayYmd,
                        ],
                        [
                            'city_name' => $city->city_name,
                            'commodity_name' => $commodityName,
                            'commodity_id' => $matchedCommodity?->id,
                            'unit' => $unit,
                            'price' => $todayPrice,
                            'yesterday_price' => $yesterdayPrice,
                            'gap' => $gap,
                            'gap_percentage' => $gapPercentage,
                            'gap_change' => $gapChange,
                            'synced_at' => $now,
                        ]
                    );
                    $citySaved++;
                    if ($todayPrice > 0) {
                        $cityNonZero++;
                    }
                }

                // Backfill / perbarui juga data kemarin jika bernilai > 0
                $yesterdayDateRaw = trim((string) ($row['yesterday_date'] ?? ''));
                if ($yesterdayPrice > 0 && $yesterdayDateRaw !== '') {
                    try {
                        $yesterdayYmd = Carbon::createFromFormat('d-m-Y', $yesterdayDateRaw, 'Asia/Jakarta')->toDateString();
                        $existingYesterday = HargaCiayumajakuning::query()
                            ->where('city_id', $city->city_id)
                            ->where('bapanas_commodity_id', $bapanasCommodityId)
                            ->whereDate('date', $yesterdayYmd)
                            ->first();

                        if (! $existingYesterday || $existingYesterday->price <= 0) {
                            HargaCiayumajakuning::updateOrCreate(
                                [
                                    'city_id' => $city->city_id,
                                    'bapanas_commodity_id' => $bapanasCommodityId,
                                    'date' => $yesterdayYmd,
                                ],
                                [
                                    'city_name' => $city->city_name,
                                    'commodity_name' => $commodityName,
                                    'commodity_id' => $matchedCommodity?->id,
                                    'unit' => $unit,
                                    'price' => $yesterdayPrice,
                                    'synced_at' => $now,
                                ]
                            );
                        }
                    } catch (\Throwable) {
                        // Abaikan jika format yesterday_date tidak valid
                    }
                }
            }

            $syncedCities++;
            $totalRows += $citySaved;
            $perCity[] = [
                'city_id' => $city->city_id,
                'city_name' => $city->city_name,
                'saved' => $citySaved,
                'nonzero_today' => $cityNonZero,
            ];
        }

        $ok = $syncedCities > 0;
        $summary = "Sinkronisasi Ciayumajakuning selesai: {$syncedCities}/{$cities->count()} kab/kota ({$totalRows} baris komoditas pada {$todayYmd}).";
        if (count($failedCities) > 0) {
            $summary .= ' Gagal: '.implode('; ', $failedCities);
        }

        return [
            'ok' => $ok,
            'message' => $summary,
            'date' => $todayYmd,
            'synced_cities' => $syncedCities,
            'failed_cities' => $failedCities,
            'total_rows' => $totalRows,
            'per_city' => $perCity,
        ];
    }

    private function normalizeName(string $name): string
    {
        return strtolower(preg_replace('/\s+/', ' ', trim($name)) ?? trim($name));
    }
}
