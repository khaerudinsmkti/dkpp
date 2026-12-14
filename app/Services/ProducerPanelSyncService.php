<?php

namespace App\Services;

use App\Models\PanelHargaSetting;
use App\Models\ProducerPrice;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Support\Facades\Http;

class ProducerPanelSyncService
{
    /**
     * Mapping nama komoditas dari API Bapanas `/api/cms/report/produsen` ke kolom tabel `producer_prices`.
     *
     * @var array<string, string>
     */
    private const NAME_TO_COLUMN = [
        'gkp tingkat petani' => 'gkp_petani',
        'gkp tingkat penggilingan' => 'gkp_penggilingan',
        'gkg tingkat penggilingan' => 'gkg_penggilingan',
        'beras medium penggilingan' => 'beras_medium_penggilingan',
        'beras premium penggilingan' => 'beras_premium_penggilingan',
        'sapi (hidup)' => 'sapi_hidup',
    ];

    /**
     * Tarik rata-rata harga produsen dari API Bapanas untuk 1 tanggal dan simpan ke `producer_prices`.
     *
     * @return array<string, mixed>
     */
    public function syncDate(string $dateYmd, ?int $userId = null): array
    {
        $setting = PanelHargaSetting::first();
        $token = $setting?->getDecryptedProducerToken();

        if (! $token) {
            return [
                'ok' => false,
                'message' => 'Token Bearer Panel Harga Produsen belum dikonfigurasi.',
                'date' => $dateYmd,
                'nonzero_count' => 0,
            ];
        }

        $reportUrl = trim((string) ($setting?->producer_api_url ?: PanelHargaSetting::DEFAULT_PRODUCER_REPORT_API_URL));
        $provinceId = trim((string) ($setting?->auto_sync_province_id ?: '12')) ?: '12';

        try {
            $response = Http::withToken($token)
                ->withHeaders([
                    'Accept' => 'application/json',
                    'Origin' => 'https://petugaspanelharga.badanpangan.go.id',
                    'Referer' => 'https://petugaspanelharga.badanpangan.go.id/',
                ])
                ->timeout(25)
                ->get($reportUrl, [
                    'start_date' => $dateYmd,
                    'end_date' => $dateYmd,
                    'page' => 1,
                    'province_id' => $provinceId,
                ]);
        } catch (\Throwable $e) {
            return [
                'ok' => false,
                'message' => "Gagal terhubung ke API Bapanas ({$dateYmd}): {$e->getMessage()}",
                'date' => $dateYmd,
                'nonzero_count' => 0,
            ];
        }

        if (! $response->successful()) {
            return [
                'ok' => false,
                'message' => "API Bapanas Produsen mengembalikan HTTP {$response->status()} pada {$dateYmd}.",
                'date' => $dateYmd,
                'nonzero_count' => 0,
            ];
        }

        $json = $response->json();
        $averages = is_array($json['data_rata_rata'] ?? null) ? $json['data_rata_rata'] : [];
        if (count($averages) === 0) {
            return [
                'ok' => false,
                'message' => "Data rata-rata produsen kosong pada tanggal {$dateYmd}.",
                'date' => $dateYmd,
                'nonzero_count' => 0,
            ];
        }

        $values = [
            'gkp_petani' => 0.0,
            'gkp_penggilingan' => 0.0,
            'gkg_penggilingan' => 0.0,
            'beras_medium_penggilingan' => 0.0,
            'beras_premium_penggilingan' => 0.0,
            'sapi_hidup' => 0.0,
        ];

        $nonzeroCount = 0;
        foreach ($averages as $row) {
            if (! is_array($row)) {
                continue;
            }
            $normName = $this->normalizeName((string) ($row['name'] ?? $row['nama'] ?? ''));
            $column = self::NAME_TO_COLUMN[$normName] ?? null;
            if (! $column) {
                continue;
            }

            $price = is_numeric($row['rata_rata'] ?? null) ? (float) $row['rata_rata'] : 0.0;
            $values[$column] = $price;
            if ($price > 0) {
                $nonzeroCount++;
            }
        }

        $existing = ProducerPrice::whereDate('recorded_date', $dateYmd)->first();
        if ($existing) {
            $updatePayload = [];
            foreach ($values as $col => $val) {
                if ($val > 0) {
                    $updatePayload[$col] = $val;
                }
            }
            if (count($updatePayload) > 0) {
                $updatePayload['notes'] = 'Sinkronisasi otomatis dari Panel Harga Produsen Bapanas';
                $existing->update($updatePayload);
            }
        } else {
            ProducerPrice::create(array_merge($values, [
                'recorded_date' => $dateYmd,
                'notes' => 'Sinkronisasi otomatis dari Panel Harga Produsen Bapanas',
                'created_by' => $userId,
            ]));
        }

        return [
            'ok' => true,
            'message' => "Berhasil sinkronisasi harga produsen tanggal {$dateYmd} ({$nonzeroCount} komoditas bernilai > 0).",
            'date' => $dateYmd,
            'nonzero_count' => $nonzeroCount,
        ];
    }

    /**
     * Tarik harga produsen untuk rentang tanggal tertentu (maksimal 31 hari per eksekusi).
     *
     * @return array<string, mixed>
     */
    public function syncDateRange(string $startDateYmd, string $endDateYmd, ?int $userId = null): array
    {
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

        $period = CarbonPeriod::create($start, $end);
        $totalDays = 0;
        $syncedDays = 0;
        $totalNonZero = 0;
        $failedMessages = [];

        foreach ($period as $day) {
            $totalDays++;
            $res = $this->syncDate($day->toDateString(), $userId);
            if ($res['ok'] ?? false) {
                $syncedDays++;
                $totalNonZero += (int) ($res['nonzero_count'] ?? 0);
            } else {
                $failedMessages[] = (string) ($res['message'] ?? $day->toDateString());
            }
        }

        $ok = $syncedDays > 0;
        $rangeLabel = $start->toDateString() === $end->toDateString()
            ? $end->toDateString()
            : "{$start->toDateString()} s.d. {$end->toDateString()}";

        $summary = "Sinkronisasi harga produsen ({$rangeLabel}) selesai: {$syncedDays}/{$totalDays} hari berhasil ({$totalNonZero} nilai komoditas > 0).";
        if (count($failedMessages) > 0) {
            $summary .= ' Catatan: '.implode(' | ', array_slice($failedMessages, 0, 3));
        }

        return [
            'ok' => $ok,
            'message' => $summary,
            'synced_days' => $syncedDays,
            'total_days' => $totalDays,
            'nonzero_count' => $totalNonZero,
        ];
    }

    private function normalizeName(string $name): string
    {
        return strtolower(preg_replace('/\s+/', ' ', trim($name)) ?? trim($name));
    }
}
