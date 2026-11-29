<?php

namespace App\Console\Commands;

use App\Models\PanelHargaSetting;
use App\Services\PanelHargaSyncService;
use Illuminate\Console\Command;

class PanelHargaSyncConsumerCommand extends Command
{
    protected $signature = 'panel-harga:sync-consumer {--date= : Tanggal YYYY-MM-DD (default hari ini WIB)} {--force : Paksa tarik sekarang tanpa menunggu jam jadwal}';

    protected $description = 'Tarik rata-rata harga eceran dari API Panel Harga Bapanas dan simpan ke database Harga Konsumen DKPP';

    public function handle(PanelHargaSyncService $syncService): int
    {
        $force = (bool) $this->option('force');
        $setting = PanelHargaSetting::first();

        if (! $setting) {
            return self::SUCCESS;
        }

        if (! $force && ! $setting->auto_sync_consumer_enabled) {
            return self::SUCCESS;
        }

        $nowWib = now('Asia/Jakarta');
        $todayWib = $nowWib->toDateString();
        $targetDate = trim((string) $this->option('date')) ?: $todayWib;

        if (! $force) {
            if ($setting->last_auto_sync_date?->format('Y-m-d') === $todayWib) {
                return self::SUCCESS;
            }

            $syncTime = $setting->auto_sync_consumer_time ?: '08:30';
            if ($nowWib->format('H:i') < $syncTime) {
                return self::SUCCESS;
            }
        }

        $result = $syncService->syncDateToConsumerPrices(
            $targetDate,
            $setting->auto_sync_market_id,
            $setting->auto_sync_province_id ?: '12',
            null,
        );

        $setting->update([
            'last_auto_sync_date' => $result['ok'] ? $todayWib : $setting->last_auto_sync_date,
            'last_auto_sync_at' => now(),
            'last_auto_sync_summary' => mb_substr($result['message'], 0, 250),
        ]);

        if ($result['ok']) {
            $this->info($result['message']);

            return self::SUCCESS;
        }

        $this->error($result['message']);

        return self::FAILURE;
    }
}
