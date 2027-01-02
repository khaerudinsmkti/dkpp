<?php

namespace App\Console\Commands;

use App\Http\Controllers\PanelHargaController;
use App\Models\BapanasHoliday;
use App\Models\PanelHargaEntry;
use App\Models\PanelHargaLog;
use App\Models\PanelHargaSetting;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

class PanelHargaAutoSendCommand extends Command
{
    protected $signature = 'panel-harga:auto-send {--force : Paksa kirim sekarang tanpa menunggu jadwal acak}';

    protected $description = 'Kirim otomatis data Harga Pangan harian ke API Panel Harga Bapanas pada waktu acak (06:00-07:00 WIB)';

    public function handle(): int
    {
        $force = (bool) $this->option('force');
        $setting = PanelHargaSetting::first();

        if (! $setting) {
            $this->info('Pengaturan Panel Harga belum tersedia.');

            return self::SUCCESS;
        }

        if (! $force && ! $setting->auto_send_enabled) {
            return self::SUCCESS;
        }

        $nowWib = now('Asia/Jakarta');
        $todayWib = $nowWib->toDateString();

        // Aturan mulai 2027: Sabtu, Minggu, dan Tanggal Merah TIDAK kirim ke Bapanas (harga dibiarkan, tidak diubah ke 0)
        $holidayCheck = BapanasHoliday::checkDate($todayWib);
        if ($holidayCheck['is_holiday']) {
            $summary = "Dilewati ({$holidayCheck['reason']}): Tidak mengirim ke API Bapanas (hari libur, harga komoditas tetap mengikuti hari kerja sebelumnya).";
            $setting->update([
                'last_auto_send_date' => $todayWib,
                'last_auto_send_at' => now(),
                'last_auto_send_summary' => $summary,
                'next_auto_send_at' => $setting->auto_send_enabled
                    ? $setting->generateNextRandomSchedule($nowWib, true)
                    : null,
            ]);
            $this->info($summary);

            return self::SUCCESS;
        }

        if (! $force) {
            // Jika hari ini sudah pernah dikirim otomatis, pastikan jadwal besok sudah terisi
            if ($setting->last_auto_send_date?->format('Y-m-d') === $todayWib) {
                if (! $setting->next_auto_send_at || $setting->next_auto_send_at->copy()->timezone('Asia/Jakarta')->toDateString() <= $todayWib) {
                    $setting->update([
                        'next_auto_send_at' => $setting->generateNextRandomSchedule($nowWib, true),
                    ]);
                }

                return self::SUCCESS;
            }

            // Jika belum punya jadwal acak, buat dulu
            if (! $setting->next_auto_send_at) {
                $setting->update([
                    'next_auto_send_at' => $setting->generateNextRandomSchedule($nowWib, false),
                ]);

                return self::SUCCESS;
            }

            $scheduledWib = $setting->next_auto_send_at->copy()->timezone('Asia/Jakarta');

            // Belum waktunya kirim
            if ($nowWib->lt($scheduledWib)) {
                return self::SUCCESS;
            }
        }

        $token = $setting->getDecryptedToken();
        if (! $token) {
            $setting->update([
                'last_auto_send_at' => now(),
                'last_auto_send_summary' => 'Gagal: Token Bearer belum diatur.',
                'next_auto_send_at' => $setting->generateNextRandomSchedule($nowWib, true),
            ]);
            $this->error('Token Bearer Panel Harga belum diatur.');

            return self::FAILURE;
        }

        // Cek data hari ini; jika kosong dan auto_copy_if_empty aktif, salin dari hari sebelumnya
        $copiedFromDate = null;
        $hasTodayData = PanelHargaEntry::whereDate('entry_date', $todayWib)->exists();

        if (! $hasTodayData && $setting->auto_copy_if_empty) {
            $copiedFromDate = BapanasHoliday::findLastWorkingDaySourceDate($todayWib, false);

            if ($copiedFromDate) {
                $sourceRows = PanelHargaEntry::whereDate('entry_date', $copiedFromDate)
                    ->orderBy('sort_order')
                    ->orderBy('id')
                    ->get();

                foreach ($sourceRows as $idx => $src) {
                    PanelHargaEntry::create([
                        'entry_date' => $todayWib,
                        'sort_order' => $idx + 1,
                        'status_kirim' => 'Belum',
                        'nama_usaha' => $src->nama_usaha,
                        'location_name' => $src->location_name,
                        'location' => $src->location,
                        'responden_name' => $src->responden_name,
                        'responden_phone' => $src->responden_phone,
                        'alasan_laporan' => $src->alasan_laporan,
                        'prices' => $src->prices ?? [],
                    ]);
                }
            }
        }

        $entries = PanelHargaEntry::whereDate('entry_date', $todayWib)
            ->where('status_kirim', '!=', 'Terkirim')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        if ($entries->isEmpty()) {
            $summary = $hasTodayData
                ? "Semua data tanggal {$todayWib} sudah berstatus Terkirim."
                : "Tidak ada data pada tanggal {$todayWib} untuk dikirim.";

            $setting->update([
                'last_auto_send_date' => $todayWib,
                'last_auto_send_at' => now(),
                'last_auto_send_summary' => $summary,
                'next_auto_send_at' => $setting->generateNextRandomSchedule($nowWib, true),
            ]);
            $this->info($summary);

            return self::SUCCESS;
        }

        $apiUrl = $setting->api_url ?: PanelHargaSetting::DEFAULT_API_URL;
        $batchCode = 'AUTO-'.$nowWib->format('Ymd-Hi');

        $successCount = 0;
        $failedCount = 0;
        $total = $entries->count();

        $this->info("Memulai pengiriman otomatis {$total} pedagang ({$batchCode})...");

        foreach ($entries as $idx => $entry) {
            $pricesMap = is_array($entry->prices) ? $entry->prices : [];
            $values = [];
            $filledCount = 0;

            foreach (PanelHargaController::MASTER_KOMODITAS as $kom) {
                $raw = (string) ($pricesMap[$kom['id']] ?? '0');
                $clean = preg_replace('/[^0-9]/', '', $raw) ?? '';
                $val = $clean === '' ? '0' : (string) ((int) $clean);
                $values[] = $val;
                if ((int) $val > 0) {
                    $filledCount++;
                }
            }

            // Jeda adaptif 30 detik - 2 menit (120 detik) sebelum mengirim pedagang berikutnya,
            // menyesuaikan jumlah komoditi yang terisi pada pedagang tersebut + variasi acak.
            if ($idx > 0) {
                $delaySeconds = self::calculateAdaptiveDelaySeconds($filledCount);
                $this->line("Menunggu {$delaySeconds} detik sebelum mengirim {$entry->nama_usaha} ({$filledCount} komoditi)...");
                sleep($delaySeconds);
            }

            $payload = [
                'id' => array_column(PanelHargaController::MASTER_KOMODITAS, 'id'),
                'nama' => array_column(PanelHargaController::MASTER_KOMODITAS, 'nama'),
                'satuan' => array_column(PanelHargaController::MASTER_KOMODITAS, 'satuan'),
                'value' => $values,
                'location_name' => trim((string) ($entry->location_name ?? '')) ?: 'Pasar Indramayu',
                'responden_name' => trim((string) ($entry->responden_name ?? '')),
                'responden_phone' => trim((string) ($entry->responden_phone ?? '')),
                'location' => trim((string) ($entry->location ?? '')),
                'foto' => '',
                'nama_usaha' => trim($entry->nama_usaha),
                'alasan_laporan' => trim((string) ($entry->alasan_laporan ?? '')),
                'penyebab' => '',
            ];

            $ok = false;
            $httpStatus = null;
            $message = '';
            $responseBody = null;

            try {
                $response = Http::withToken($token)
                    ->withHeaders([
                        'Accept' => 'application/json',
                        'Origin' => 'https://petugaspanelharga.badanpangan.go.id',
                        'Referer' => 'https://petugaspanelharga.badanpangan.go.id/',
                    ])
                    ->timeout(30)
                    ->post($apiUrl, $payload);

                $httpStatus = $response->status();
                $json = $response->json();
                $responseBody = is_array($json) ? $json : ['raw' => mb_substr($response->body(), 0, 1000)];

                if ($response->successful()) {
                    $ok = true;
                    $message = is_array($json) && isset($json['message'])
                        ? (string) $json['message']
                        : 'Berhasil dikirim otomatis ke API Panel Harga.';
                } else {
                    $message = is_array($json) && isset($json['message'])
                        ? (string) $json['message']
                        : "HTTP {$httpStatus}: ".mb_substr($response->body(), 0, 200);
                }
            } catch (\Throwable $e) {
                $message = 'Koneksi gagal: '.$e->getMessage();
                $responseBody = ['exception' => $e->getMessage()];
            }

            if ($ok) {
                $successCount++;
            } else {
                $failedCount++;
            }

            $sentNow = now();

            $entry->update([
                'status_kirim' => $ok ? 'Terkirim' : 'Gagal',
                'last_http_status' => $httpStatus,
                'last_response_message' => $message,
                'last_sent_at' => $sentNow,
            ]);

            PanelHargaLog::create([
                'batch_code' => $batchCode,
                'user_id' => null,
                'nama_usaha' => $payload['nama_usaha'],
                'location_name' => $payload['location_name'],
                'location' => $payload['location'],
                'responden_name' => $payload['responden_name'],
                'responden_phone' => $payload['responden_phone'],
                'alasan_laporan' => $payload['alasan_laporan'],
                'filled_commodities_count' => $filledCount,
                'status' => $ok ? 'success' : 'failed',
                'http_status' => $httpStatus,
                'response_message' => $message,
                'payload' => $payload,
                'response_body' => $responseBody,
                'sent_at' => $sentNow,
            ]);
        }

        $copyNote = $copiedFromDate ? " (auto-salin dari {$copiedFromDate})" : '';
        $summary = "Berhasil: {$successCount}, Gagal: {$failedCount} dari {$total} pedagang{$copyNote}";

        $nextSchedule = $setting->generateNextRandomSchedule($nowWib, true);
        $setting->update([
            'last_auto_send_date' => $todayWib,
            'last_auto_send_at' => now(),
            'last_auto_send_summary' => $summary,
            'next_auto_send_at' => $nextSchedule,
        ]);

        $this->info("Selesai! {$summary}. Jadwal berikutnya: {$nextSchedule->format('d M Y H:i')} WIB");

        return self::SUCCESS;
    }

    /**
     * Hitung jeda adaptif 30 - 120 detik (2 menit) per pedagang berdasarkan jumlah komoditi terisi.
     * Semakin sedikit komoditi -> mendekati 30 detik; semakin banyak komoditi -> mendekati 120 detik.
     */
    private static function calculateAdaptiveDelaySeconds(int $filledCount): int
    {
        $minSeconds = 30;
        $maxSeconds = 120;
        $ratio = min(1.0, max(0.0, ($filledCount - 1) / 14));
        $baseSeconds = $minSeconds + (int) round($ratio * ($maxSeconds - $minSeconds));
        $jitter = random_int(-8, 8);

        return max($minSeconds, min($maxSeconds, $baseSeconds + $jitter));
    }
}
