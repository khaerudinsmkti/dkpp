<?php

namespace App\Console\Commands;

use App\Models\SilindaSetting;
use App\Services\SilindaSyncService;
use Illuminate\Console\Command;

class SilindaSyncCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'silinda:sync-prices
                            {--begin= : Tanggal mulai (YYYY-MM-DD), default hari ini WIB}
                            {--end= : Tanggal akhir (YYYY-MM-DD), default sama dengan tanggal mulai}
                            {--scheduled : Jalankan sesuai jadwal pada tabel silinda_settings}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Tarik otomatis data harga harian dari API Silinda Jabar (Pasar Indramayu) ke tabel harga_silinda';

    public function handle(SilindaSyncService $syncService): int
    {
        $nowWib = now('Asia/Jakarta');
        $today = $nowWib->toDateString();

        if ($this->option('scheduled')) {
            $setting = SilindaSetting::getOrCreate();

            if (! $setting->auto_sync_enabled) {
                return self::SUCCESS;
            }

            $targetTime = preg_match('/^\d{2}:\d{2}$/', (string) $setting->sync_time)
                ? (string) $setting->sync_time
                : '12:30';

            if ($nowWib->format('H:i') < $targetTime) {
                return self::SUCCESS;
            }

            if ($setting->last_auto_sync_date && $setting->last_auto_sync_date->format('Y-m-d') === $today) {
                return self::SUCCESS;
            }

            $this->info("Menjalankan jadwal otomatis Silinda ({$targetTime} WIB)...");
            $result = $syncService->syncDateRange($today, $today);

            $setting->update([
                'last_auto_sync_date' => $today,
                'last_auto_sync_status' => $result['ok'] ? 'success' : 'failed',
                'last_auto_sync_message' => $result['message'],
            ]);

            if ($result['ok']) {
                $this->info($result['message']);

                return self::SUCCESS;
            }

            $this->error($result['message']);

            return self::FAILURE;
        }

        $begin = $this->option('begin') ?: $today;
        $end = $this->option('end') ?: $begin;

        $this->info("Memulai penarikan harga Silinda Jabar ({$begin} s.d. {$end})...");

        $result = $syncService->syncDateRange((string) $begin, (string) $end);

        if ($result['ok']) {
            $this->info($result['message']);
            if (! empty($result['errors'])) {
                $this->warn('Sebagian komoditas gagal: '.implode(' | ', $result['errors']));
            }

            return self::SUCCESS;
        }

        $this->error($result['message']);
        if (! empty($result['errors'])) {
            $this->error(implode(' | ', $result['errors']));
        }

        return self::FAILURE;
    }
}
