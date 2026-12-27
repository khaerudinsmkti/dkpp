<?php

namespace App\Console\Commands;

use App\Models\PanelHargaSetting;
use App\Services\ProducerPanelSyncService;
use Carbon\Carbon;
use Illuminate\Console\Command;

class ProducerPanelSyncCommand extends Command
{
    /**
     * The name and signature of the console command.
     */
    protected $signature = 'producer-prices:sync-bapanas {--scheduled : Hanya jalankan bila jadwal otomatis aktif dan waktunya cocok}';

    /**
     * The console command description.
     */
    protected $description = 'Tarik rata-rata harga produsen harian dari API Panel Harga Bapanas ke tabel producer_prices';

    public function handle(ProducerPanelSyncService $syncService): int
    {
        $isScheduled = (bool) $this->option('scheduled');
        $setting = PanelHargaSetting::first();
        $now = Carbon::now('Asia/Jakarta');

        if ($isScheduled) {
            if (! $setting || ! $setting->auto_sync_producer_enabled || ! $setting->producer_encrypted_token) {
                return self::SUCCESS;
            }

            $targetTime = substr(trim((string) ($setting->auto_sync_producer_time ?: '16:30')), 0, 5);
            if (! preg_match('/^\d{2}:\d{2}$/', $targetTime)) {
                $targetTime = '16:30';
            }

            $todayYmd = $now->toDateString();
            if ($setting->last_auto_sync_producer_date?->toDateString() === $todayYmd) {
                return self::SUCCESS;
            }

            if ($now->format('H:i') < $targetTime) {
                return self::SUCCESS;
            }
        }

        $todayYmd = $now->toDateString();
        $this->info("Memulai penarikan harga produsen Bapanas untuk {$todayYmd}...");
        $result = $syncService->syncDate($todayYmd);

        if ($setting) {
            $update = [
                'last_auto_sync_producer_at' => now(),
                'last_auto_sync_producer_summary' => $result['message'] ?? null,
            ];
            if ($isScheduled && ($result['ok'] ?? false)) {
                $update['last_auto_sync_producer_date'] = $todayYmd;
            }
            $setting->update($update);
        }

        if (! ($result['ok'] ?? false)) {
            $this->error((string) ($result['message'] ?? 'Sinkronisasi harga produsen gagal.'));

            return self::FAILURE;
        }

        $this->info((string) $result['message']);

        return self::SUCCESS;
    }
}
