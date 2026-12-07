<?php

namespace App\Services;

use App\Models\HargaSilinda;
use App\Models\SilindaCommodity;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response as HttpClientResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

class SilindaSyncService
{
    public const API_URL = 'https://svc-silinda.jabarprov.go.id/rewrite/v1/public/graphic_data';

    public const DEFAULT_LOCATION_ID = '405';

    public const DEFAULT_LOCATION_NAME = 'Pasar Indramayu';

    /**
     * Daftar 20 komoditas Silinda Jabar (Daging Sapi menggunakan ID = 6).
     *
     * @var array<int, array{id: int, name: string, unit: string}>
     */
    public const COMMODITIES = [
        ['id' => 24, 'name' => 'Beras Premium', 'unit' => 'Kg'],
        ['id' => 1, 'name' => 'Beras Medium', 'unit' => 'Kg'],
        ['id' => 2, 'name' => 'Cabai Merah', 'unit' => 'Kg'],
        ['id' => 17, 'name' => 'Cabai Merah Keriting', 'unit' => 'Kg'],
        ['id' => 18, 'name' => 'Cabai Rawit Merah', 'unit' => 'Kg'],
        ['id' => 3, 'name' => 'Bawang Merah', 'unit' => 'Kg'],
        ['id' => 15, 'name' => 'Bawang Putih', 'unit' => 'Kg'],
        ['id' => 4, 'name' => 'Daging Ayam Broiler', 'unit' => 'Kg'],
        ['id' => 5, 'name' => 'Telur Ayam Ras', 'unit' => 'Kg'],
        ['id' => 6, 'name' => 'Daging Sapi', 'unit' => 'Kg'],
        ['id' => 7, 'name' => 'Minyak Goreng Kemasan', 'unit' => 'Liter'],
        ['id' => 26, 'name' => 'Minyak Goreng Curah', 'unit' => 'Liter'],
        ['id' => 113, 'name' => 'Minyak Kita', 'unit' => 'Liter'],
        ['id' => 8, 'name' => 'Gula Pasir', 'unit' => 'Kg'],
        ['id' => 11, 'name' => 'Kacang Kedelai', 'unit' => 'Kg'],
        ['id' => 12, 'name' => 'Tepung Terigu Curah', 'unit' => 'Kg'],
        ['id' => 88, 'name' => 'Tepung Segitiga Biru', 'unit' => 'Kg'],
        ['id' => 33, 'name' => 'Garam', 'unit' => 'Kg'],
        ['id' => 45, 'name' => 'Ikan Kembung', 'unit' => 'Kg'],
        ['id' => 72, 'name' => 'Ikan Bandeng', 'unit' => 'Kg'],
    ];

    /**
     * Pull daily prices from Silinda Jabar API for a date range and store into `harga_silinda`.
     *
     * @return array{
     *   ok: bool,
     *   message: string,
     *   begin: string,
     *   end: string,
     *   location_id: string,
     *   synced_rows: int,
     *   commodities_ok: int,
     *   commodities_failed: int,
     *   errors: array<int, string>
     * }
     */
    public function syncDateRange(
        string $beginYmd,
        ?string $endYmd = null,
        string $locationId = self::DEFAULT_LOCATION_ID,
    ): array {
        $endYmd = $endYmd ?: $beginYmd;

        $beginCarbon = Carbon::parse($beginYmd);
        $endCarbon = Carbon::parse($endYmd);
        if ($endCarbon->lt($beginCarbon)) {
            [$beginYmd, $endYmd] = [$endYmd, $beginYmd];
        }

        $dbCommodities = SilindaCommodity::query()
            ->where('is_active', true)
            ->orderBy('order')
            ->orderBy('id')
            ->get();

        $commodityList = $dbCommodities->isNotEmpty()
            ? $dbCommodities->map(fn (SilindaCommodity $c): array => [
                'id' => (int) $c->commodity_id,
                'name' => $c->name,
                'unit' => $c->unit,
            ])->all()
            : self::COMMODITIES;

        $syncedRows = 0;
        $commoditiesOk = 0;
        $commoditiesFailed = 0;
        $errors = [];

        foreach (array_chunk($commodityList, 5) as $chunkIndex => $chunk) {
            if ($chunkIndex > 0) {
                usleep(150000);
            }

            $responses = Http::pool(function (Pool $pool) use ($chunk, $locationId, $beginYmd, $endYmd) {
                foreach ($chunk as $comm) {
                    $commId = (int) $comm['id'];
                    $pool->as((string) $commId)
                        ->withHeaders([
                            'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36',
                            'Accept' => 'application/json, text/plain, */*',
                            'Origin' => 'https://silinda.jabarprov.go.id',
                            'Referer' => 'https://silinda.jabarprov.go.id/',
                        ])
                        ->timeout(12)
                        ->get(self::API_URL, [
                            'commodity_id' => $commId,
                            'location_id' => $locationId,
                            'span' => 'day',
                            'type' => 'price',
                            'begin' => $beginYmd,
                            'end' => $endYmd,
                            'limit' => 0,
                            'location_type' => 'market',
                            'source' => '-',
                            'level' => 'all',
                        ]);
                }
            });

            foreach ($chunk as $comm) {
                $commId = (int) $comm['id'];
                $commName = $comm['name'];
                $unit = $comm['unit'];
                $response = $responses[(string) $commId] ?? null;

                if ($response instanceof \Throwable) {
                    $commoditiesFailed++;
                    $errors[] = "{$commName} (ID {$commId}): {$response->getMessage()}";

                    continue;
                }

                if (! $response instanceof HttpClientResponse || ! $response->successful()) {
                    $status = $response instanceof HttpClientResponse ? $response->status() : 'unknown';
                    $commoditiesFailed++;
                    $errors[] = "{$commName} (ID {$commId}): HTTP {$status}";

                    continue;
                }

                try {
                    $json = $response->json();
                    if (! is_array($json) || ($json['status'] ?? '') !== 'ok') {
                        $commoditiesFailed++;
                        $errMsg = is_array($json) ? (string) ($json['message'] ?? 'Status bukan ok') : 'Respon tidak valid';
                        $errors[] = "{$commName} (ID {$commId}): {$errMsg}";

                        continue;
                    }

                    $series = $json['data'][0] ?? null;
                    if (! is_array($series)) {
                        $commoditiesOk++;

                        continue;
                    }

                    $apiLegend = trim((string) ($series['legend'] ?? ''));
                    $locationName = $apiLegend !== ''
                        ? preg_replace('/^Harga\s+/i', '', $apiLegend) ?: self::DEFAULT_LOCATION_NAME
                        : self::DEFAULT_LOCATION_NAME;

                    $apiCommName = trim((string) ($series['commodity_name'] ?? ''));
                    $cleanApiCommName = rtrim($apiCommName, '* ');
                    $finalCommName = $cleanApiCommName !== '' ? $cleanApiCommName : $commName;

                    $results = is_array($series['result'] ?? null) ? $series['result'] : [];
                    $now = now();

                    foreach ($results as $entry) {
                        if (! is_array($entry)) {
                            continue;
                        }
                        $dateStr = trim((string) ($entry['date'] ?? ''));
                        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateStr)) {
                            continue;
                        }

                        $priceVal = isset($entry['value']) && is_numeric($entry['value'])
                            ? (float) $entry['value']
                            : 0.0;

                        // Khusus Garam (ID 33), harga di Silinda per 1/4 kg sehingga dikalikan 4 menjadi harga per Kg.
                        if ($commId === 33 && $priceVal > 0) {
                            $priceVal *= 4;
                        }

                        HargaSilinda::updateOrCreate(
                            [
                                'location_id' => $locationId,
                                'commodity_id' => $commId,
                                'date' => $dateStr,
                            ],
                            [
                                'location_name' => $locationName,
                                'commodity_name' => $finalCommName,
                                'unit' => $unit,
                                'price' => $priceVal,
                                'synced_at' => $now,
                            ]
                        );
                        $syncedRows++;
                    }

                    $commoditiesOk++;
                } catch (\Throwable $e) {
                    $commoditiesFailed++;
                    $errors[] = "{$commName} (ID {$commId}): {$e->getMessage()}";
                }
            }
        }

        $ok = $commoditiesOk > 0;
        $message = $ok
            ? "Berhasil menarik {$syncedRows} data harga Silinda ({$commoditiesOk}/".count($commodityList)." komoditas) untuk periode {$beginYmd} s.d. {$endYmd}."
            : 'Gagal menarik data dari API Silinda Jabar.';

        return [
            'ok' => $ok,
            'message' => $message,
            'begin' => $beginYmd,
            'end' => $endYmd,
            'location_id' => $locationId,
            'synced_rows' => $syncedRows,
            'commodities_ok' => $commoditiesOk,
            'commodities_failed' => $commoditiesFailed,
            'errors' => $errors,
        ];
    }
}
