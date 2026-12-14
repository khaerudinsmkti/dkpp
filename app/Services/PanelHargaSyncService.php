<?php

namespace App\Services;

use App\Models\Commodity;
use App\Models\ConsumerPrice;
use App\Models\Market;
use App\Models\PanelHargaSetting;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Support\Facades\Http;

class PanelHargaSyncService
{
    /**
     * Pull `data_rata_rata` from Bapanas Panel Harga GET report API for a given date
     * and store/update them into the local `consumer_prices` table.
     *
     * @return array{
     *   ok: bool,
     *   message: string,
     *   date: string,
     *   market_name: string|null,
     *   total_reports: int,
     *   synced_count: int,
     *   nonzero_count: int,
     *   unmatched_names: array<int, string>,
     *   items: array<int, array{name: string, price: float, matched: bool}>
     * }
     */
    public function syncDateToConsumerPrices(
        string $dateYmd,
        ?int $marketId = null,
        string $provinceId = '12',
        ?int $userId = null,
    ): array {
        $setting = PanelHargaSetting::first();
        $token = $setting?->getDecryptedToken();

        if (! $token) {
            return [
                'ok' => false,
                'message' => 'Token Bearer Panel Harga belum diatur.',
                'date' => $dateYmd,
                'market_name' => null,
                'total_reports' => 0,
                'synced_count' => 0,
                'nonzero_count' => 0,
                'unmatched_names' => [],
                'items' => [],
            ];
        }

        $market = $marketId
            ? Market::find($marketId)
            : (Market::where('is_active', true)->orderBy('order')->first() ?? Market::orderBy('order')->first());

        if (! $market) {
            return [
                'ok' => false,
                'message' => 'Master Pasar tidak ditemukan di database Harga Konsumen.',
                'date' => $dateYmd,
                'market_name' => null,
                'total_reports' => 0,
                'synced_count' => 0,
                'nonzero_count' => 0,
                'unmatched_names' => [],
                'items' => [],
            ];
        }

        // Derive base report URL from configured api_url if possible (strip trailing /store)
        $configuredStoreUrl = $setting?->api_url ?: PanelHargaSetting::DEFAULT_API_URL;
        $reportUrl = preg_replace('#/store/?$#', '', trim($configuredStoreUrl))
            ?: PanelHargaSetting::DEFAULT_REPORT_API_URL;

        try {
            $response = Http::withToken($token)
                ->withHeaders([
                    'Accept' => 'application/json',
                    'Origin' => 'https://petugaspanelharga.badanpangan.go.id',
                    'Referer' => 'https://petugaspanelharga.badanpangan.go.id/',
                ])
                ->timeout(30)
                ->get($reportUrl, [
                    'start_date' => $dateYmd,
                    'end_date' => $dateYmd,
                    'page' => 1,
                    'province_id' => $provinceId ?: '12',
                ]);
        } catch (\Throwable $e) {
            return [
                'ok' => false,
                'message' => 'Gagal menghubungi API Panel Harga Bapanas: '.$e->getMessage(),
                'date' => $dateYmd,
                'market_name' => $market->name,
                'total_reports' => 0,
                'synced_count' => 0,
                'nonzero_count' => 0,
                'unmatched_names' => [],
                'items' => [],
            ];
        }

        if (! $response->successful()) {
            $jsonErr = $response->json();
            $errMsg = is_array($jsonErr) && isset($jsonErr['message'])
                ? (string) $jsonErr['message']
                : "HTTP {$response->status()}: ".mb_substr($response->body(), 0, 200);

            return [
                'ok' => false,
                'message' => 'API Panel Harga menolak permintaan: '.$errMsg,
                'date' => $dateYmd,
                'market_name' => $market->name,
                'total_reports' => 0,
                'synced_count' => 0,
                'nonzero_count' => 0,
                'unmatched_names' => [],
                'items' => [],
            ];
        }

        $json = $response->json();
        $averages = is_array($json['data_rata_rata'] ?? null) ? $json['data_rata_rata'] : [];
        $totalReports = (int) ($json['meta']['total'] ?? (is_array($json['data'] ?? null) ? count($json['data']) : 0));

        if (count($averages) === 0) {
            return [
                'ok' => false,
                'message' => "Data rata-rata (data_rata_rata) kosong pada tanggal {$dateYmd} dari API Bapanas.",
                'date' => $dateYmd,
                'market_name' => $market->name,
                'total_reports' => $totalReports,
                'synced_count' => 0,
                'nonzero_count' => 0,
                'unmatched_names' => [],
                'items' => [],
            ];
        }

        // Index local commodities by normalized name
        $commoditiesByName = Commodity::all()->keyBy(fn (Commodity $c) => $this->normalizeName($c->name));

        $syncedCount = 0;
        $nonzeroCount = 0;
        $unmatchedNames = [];
        $items = [];

        foreach ($averages as $row) {
            if (! is_array($row)) {
                continue;
            }
            $name = trim((string) ($row['name'] ?? $row['nama'] ?? ''));
            if ($name === '') {
                continue;
            }
            $price = is_numeric($row['rata_rata'] ?? null) ? (float) $row['rata_rata'] : 0.0;
            $norm = $this->normalizeName($name);
            $commodity = $commoditiesByName->get($norm);

            if (! $commodity) {
                $unmatchedNames[] = $name;
                $items[] = [
                    'name' => $name,
                    'price' => $price,
                    'matched' => false,
                ];

                continue;
            }

            $existing = ConsumerPrice::where('commodity_id', $commodity->id)
                ->where('market_id', $market->id)
                ->whereDate('recorded_date', $dateYmd)
                ->first();

            if ($price > 0) {
                if ($existing) {
                    $existing->update([
                        'price' => $price,
                        'notes' => 'Sinkronisasi otomatis dari Panel Harga Bapanas',
                    ]);
                } else {
                    ConsumerPrice::create([
                        'commodity_id' => $commodity->id,
                        'market_id' => $market->id,
                        'recorded_date' => $dateYmd,
                        'price' => $price,
                        'notes' => 'Sinkronisasi otomatis dari Panel Harga Bapanas',
                        'created_by' => $userId,
                    ]);
                }
                $syncedCount++;
                $nonzeroCount++;
            } else {
                // Jika rata_rata = 0, simpan 0 hanya bila belum ada data harga > 0
                if (! $existing) {
                    ConsumerPrice::create([
                        'commodity_id' => $commodity->id,
                        'market_id' => $market->id,
                        'recorded_date' => $dateYmd,
                        'price' => 0,
                        'notes' => 'Sinkronisasi otomatis dari Panel Harga Bapanas',
                        'created_by' => $userId,
                    ]);
                    $syncedCount++;
                }
            }

            $items[] = [
                'name' => $commodity->name,
                'price' => $price,
                'matched' => true,
            ];
        }

        $msg = "Berhasil sinkronisasi {$syncedCount} komoditas ({$nonzeroCount} bernilai > 0) dari {$totalReports} laporan Bapanas ke {$market->name} untuk tanggal {$dateYmd}.";

        return [
            'ok' => true,
            'message' => $msg,
            'date' => $dateYmd,
            'market_name' => $market->name,
            'total_reports' => $totalReports,
            'synced_count' => $syncedCount,
            'nonzero_count' => $nonzeroCount,
            'unmatched_names' => $unmatchedNames,
            'items' => $items,
        ];
    }

    /**
     * Pull `data_rata_rata` from Bapanas Panel Harga GET report API for a date range
     * and store/update them into `consumer_prices` (max 31 days per run).
     *
     * @return array<string, mixed>
     */
    public function syncDateRangeToConsumerPrices(
        string $startDateYmd,
        string $endDateYmd,
        ?int $marketId = null,
        string $provinceId = '12',
        ?int $userId = null,
    ): array {
        if (function_exists('set_time_limit')) {
            @set_time_limit(120);
        }

        $start = Carbon::parse($startDateYmd, 'Asia/Jakarta')->startOfDay();
        $end = Carbon::parse($endDateYmd, 'Asia/Jakarta')->startOfDay();
        if ($end->lt($start)) {
            [$start, $end] = [$end, $start];
        }

        if ($start->diffInDays($end) > 30) {
            $start = $end->copy()->subDays(30);
        }

        if ($start->equalTo($end)) {
            return $this->syncDateToConsumerPrices($end->toDateString(), $marketId, $provinceId, $userId);
        }

        $period = CarbonPeriod::create($start, $end);
        $totalDays = 0;
        $syncedDays = 0;
        $totalSynced = 0;
        $totalNonZero = 0;
        $marketName = null;
        $latestItems = [];
        $failedNotes = [];

        foreach ($period as $day) {
            $totalDays++;
            $res = $this->syncDateToConsumerPrices($day->toDateString(), $marketId, $provinceId, $userId);
            if ($res['market_name'] ?? null) {
                $marketName = $res['market_name'];
            }
            if ($res['ok'] ?? false) {
                $syncedDays++;
                $totalSynced += (int) ($res['synced_count'] ?? 0);
                $totalNonZero += (int) ($res['nonzero_count'] ?? 0);
                if (! empty($res['items'])) {
                    $latestItems = $res['items'];
                }
            } else {
                $failedNotes[] = "{$day->toDateString()}: ".($res['message'] ?? 'gagal');
            }
        }

        $ok = $syncedDays > 0;
        $targetMarket = $marketName ?: 'Pasar Tujuan';
        $msg = "Sinkronisasi rentang {$start->toDateString()} s.d. {$end->toDateString()} ke {$targetMarket}: {$syncedDays}/{$totalDays} hari berhasil ({$totalSynced} baris komoditas, {$totalNonZero} bernilai > 0).";
        if (count($failedNotes) > 0) {
            $msg .= ' Catatan: '.implode(' | ', array_slice($failedNotes, 0, 3));
        }

        return [
            'ok' => $ok,
            'message' => $msg,
            'date' => $end->toDateString(),
            'market_name' => $marketName,
            'total_reports' => $totalSynced,
            'synced_count' => $totalSynced,
            'nonzero_count' => $totalNonZero,
            'unmatched_names' => [],
            'items' => $latestItems,
        ];
    }

    private function normalizeName(string $name): string
    {
        return strtolower(preg_replace('/\s+/', ' ', trim($name)) ?? trim($name));
    }
}
