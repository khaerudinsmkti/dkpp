<?php

namespace App\Services;

use App\Models\CiayumajakuningCity;
use App\Models\Commodity;
use App\Models\HargaCiayumajakuning;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Http\Client\Pool;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;

class CiayumajakuningSyncService
{
    public const BAPANAS_FRONT_URL = 'https://api-panelhargav2.badanpangan.go.id/api/front/harga-pangan-informasi';

    /**
     * Tarik harga konsumen seluruh kab/kota Ciayumajakuning aktif untuk 1 tanggal (default hari ini).
     *
     * @return array<string, mixed>
     */
    public function syncAllCities(?string $targetDateYmd = null): array
    {
        $dateYmd = $targetDateYmd ?: Carbon::now('Asia/Jakarta')->toDateString();

        return $this->syncDateRange($dateYmd, $dateYmd);
    }

    /**
     * Tarik harga konsumen seluruh kab/kota Ciayumajakuning aktif untuk rentang tanggal tertentu.
     *
     * @return array<string, mixed>
     */
    public function syncDateRange(string $startDateYmd, string $endDateYmd): array
    {
        if (function_exists('set_time_limit')) {
            @set_time_limit(120);
        }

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

        $start = Carbon::parse($startDateYmd, 'Asia/Jakarta')->startOfDay();
        $end = Carbon::parse($endDateYmd, 'Asia/Jakarta')->startOfDay();
        if ($end->lt($start)) {
            [$start, $end] = [$end, $start];
        }

        // Batasi maksimal 31 hari dalam sekali tarik agar aman dari timeout
        if ($start->diffInDays($end) > 30) {
            $start = $end->copy()->subDays(30);
        }

        $commoditiesByName = Commodity::all()->keyBy(fn (Commodity $c) => $this->normalizeName($c->name));

        // Karena setiap endpoint `date=Y-m-d` mengembalikan data `today` + `yesterday`,
        // kita ambil dari belakang setiap 2 hari agar jauh lebih cepat namun tetap mencakup seluruh rentang.
        $queryDates = [];
        $cursor = $end->copy();
        while ($cursor->gte($start)) {
            $queryDates[] = $cursor->toDateString();
            $cursor->subDays(2);
        }
        if (end($queryDates) !== $start->toDateString() && $start->lt($end)) {
            // Pastikan hari pertama tetap tercover (lewat yesterday dari start+1 atau query start langsung)
            $prevCursor = Carbon::parse(end($queryDates), 'Asia/Jakarta');
            if ($prevCursor->copy()->subDay()->gt($start)) {
                $queryDates[] = $start->toDateString();
            }
        }

        $totalRows = 0;
        $failedEntries = [];
        $syncedCityIds = [];

        foreach ($queryDates as $qDate) {
            $responses = Http::pool(function (Pool $pool) use ($cities, $qDate) {
                $reqs = [];
                foreach ($cities as $city) {
                    $reqs[(string) $city->city_id] = $pool
                        ->as((string) $city->city_id)
                        ->withHeaders([
                            'Accept' => 'application/json',
                            'Origin' => 'https://panelharga.badanpangan.go.id',
                            'Referer' => 'https://panelharga.badanpangan.go.id/',
                        ])
                        ->timeout(20)
                        ->get(self::BAPANAS_FRONT_URL, [
                            'province_id' => $city->province_id ?: '12',
                            'city_id' => $city->city_id,
                            'level_harga_id' => 3,
                            'date' => $qDate,
                        ]);
                }

                return $reqs;
            });

            foreach ($cities as $city) {
                $resp = $responses[(string) $city->city_id] ?? null;
                if ($resp instanceof \Throwable) {
                    $failedEntries[] = "{$city->short_name} ({$qDate}): {$resp->getMessage()}";

                    continue;
                }
                if (! $resp || ! $resp->successful()) {
                    $status = $resp ? $resp->status() : 'ERR';
                    $failedEntries[] = "{$city->short_name} ({$qDate}): HTTP {$status}";

                    continue;
                }

                $json = $resp->json();
                $rows = is_array($json['data'] ?? null) ? $json['data'] : [];
                if (count($rows) === 0) {
                    continue;
                }

                $saved = $this->upsertCityRows($city, $qDate, $rows, $commoditiesByName, $start, $end);
                $totalRows += $saved;
                $syncedCityIds[$city->city_id] = true;
            }
        }

        $daysCount = CarbonPeriod::create($start, $end)->count();
        $syncedCitiesCount = count($syncedCityIds);
        $ok = $syncedCitiesCount > 0;

        $rangeLabel = $start->toDateString() === $end->toDateString()
            ? $end->toDateString()
            : "{$start->toDateString()} s.d. {$end->toDateString()} ({$daysCount} hari)";

        $summary = "Sinkronisasi Ciayumajakuning {$rangeLabel} selesai: {$syncedCitiesCount}/{$cities->count()} kab/kota ({$totalRows} baris komoditas).";
        if (count($failedEntries) > 0) {
            $summary .= ' Catatan gagal: '.implode('; ', array_slice($failedEntries, 0, 5));
        }

        return [
            'ok' => $ok,
            'message' => $summary,
            'start_date' => $start->toDateString(),
            'end_date' => $end->toDateString(),
            'synced_cities' => $syncedCitiesCount,
            'failed_cities' => $failedEntries,
            'total_rows' => $totalRows,
        ];
    }

    /**
     * @param  array<int, mixed>  $rows
     * @param  Collection<string, Commodity>  $commoditiesByName
     */
    private function upsertCityRows(
        CiayumajakuningCity $city,
        string $qDate,
        array $rows,
        Collection $commoditiesByName,
        Carbon $rangeStart,
        Carbon $rangeEnd,
    ): int {
        $now = now();
        $saved = 0;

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
                ->whereDate('date', $qDate)
                ->first();

            if ($todayPrice > 0 || ! $existingToday || $existingToday->price <= 0) {
                HargaCiayumajakuning::updateOrCreate(
                    [
                        'city_id' => $city->city_id,
                        'bapanas_commodity_id' => $bapanasCommodityId,
                        'date' => $qDate,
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
                $saved++;
            }

            // Simpan juga data yesterday bila masuk dalam rentang atau sebagai backfill
            $yesterdayDateRaw = trim((string) ($row['yesterday_date'] ?? ''));
            if ($yesterdayPrice > 0 && $yesterdayDateRaw !== '') {
                try {
                    $yesterdayCarbon = Carbon::createFromFormat('d-m-Y', $yesterdayDateRaw, 'Asia/Jakarta')->startOfDay();
                    $yesterdayYmd = $yesterdayCarbon->toDateString();

                    if ($yesterdayCarbon->betweenIncluded($rangeStart, $rangeEnd) || $rangeStart->equalTo($rangeEnd)) {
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
                            $saved++;
                        }
                    }
                } catch (\Throwable) {
                    // Abaikan jika format yesterday_date tidak valid
                }
            }
        }

        return $saved;
    }

    private function normalizeName(string $name): string
    {
        return strtolower(preg_replace('/\s+/', ' ', trim($name)) ?? trim($name));
    }
}
