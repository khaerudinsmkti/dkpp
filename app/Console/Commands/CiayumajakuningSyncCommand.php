<?php

namespace App\Console\Commands;

use App\Models\PanelHargaSetting;
use App\Services\CiayumajakuningSyncService;
use Carbon\Carbon;
use Illuminate\Console\Command;

class CiayumajakuningSyncCommand extends Command
{
    /**
     * The name and signature of the console command.
     */
    protected $signature = 'panel-harga:sync-ciayumajakuning {--scheduled : Hanya jalankan bila jadwal otomatis aktif dan waktunya cocok}';

    /**
     * The console command description.
     */
    protected $description = 'Tarik harga konsumen wilayah Ciayumajakuning dari API publik Panel Harga Bapanas ke tabel harga_ciayumajakuning';

    public function handle(CiayumajakuningSyncService $syncService): int
    {
        $isScheduled = (bool) $this->option('scheduled');
        $setting = PanelHargaSetting::first();
        if (! $setting) {
            $setting = PanelHargaSetting::create([
                'api_url' => PanelHargaSetting::DEFAULT_API_URL,
                'auto_sync_ciayumajakuning_enabled' => true,
                'auto_sync_ciayumajakuning_time' => '16:00',
            ]);
        }
        $now = Carbon::now('Asia/Jakarta');

        if ($isScheduled) {
            if (! $setting->auto_sync_ciayumajakuning_enabled) {
                return self::SUCCESS;
            }

            $targetTime = substr(trim((string) ($setting->auto_sync_ciayumajakuning_time ?: '16:00')), 0, 5);
            if (! preg_match('/^\d{2}:\d{2}$/', $targetTime)) {
                $targetTime = '16:00';
            }

            $todayYmd = $now->toDateString();
            if ($setting->last_auto_sync_ciayumajakuning_date?->toDateString() === $todayYmd) {
                return self::SUCCESS;
            }

            if ($now->format('H:i') < $targetTime) {
                return self::SUCCESS;
            }
        }

        $this->info('Memulai penarikan harga konsumen Ciayumajakuning dari API Bapanas...');
        $result = $syncService->syncAllCities();

        $updateData = [
            'last_auto_sync_ciayumajakuning_at' => now(),
            'last_auto_sync_ciayumajakuning_summary' => $result['message'] ?? null,
        ];
        if ($isScheduled && ($result['ok'] ?? false)) {
            $updateData['last_auto_sync_ciayumajakuning_date'] = $now->toDateString();
        }
        $setting->update($updateData);

        if (! ($result['ok'] ?? false)) {
            $this->error((string) ($result['message'] ?? 'Sinkronisasi gagal.'));

            return self::FAILURE;
        }

        $this->info((string) $result['message']);

        return self::SUCCESS;
    }
}
