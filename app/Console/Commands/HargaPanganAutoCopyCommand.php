<?php

namespace App\Console\Commands;

use App\Models\PanelHargaEntry;
use App\Models\PanelHargaSetting;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class HargaPanganAutoCopyCommand extends Command
{
    protected $signature = 'harga-pangan:auto-copy {--force : Paksa jalankan auto salin sekarang}';

    protected $description = 'Salin otomatis data Harga Pangan sesuai jam jadwal (WIB) untuk hari ini atau besok jika tabel tujuan masih kosong';

    public function handle(): int
    {
        $force = (bool) $this->option('force');
        $setting = PanelHargaSetting::first();

        if (! $setting) {
            $this->info('Pengaturan Panel Harga belum tersedia.');

            return self::SUCCESS;
        }

        if (! $force && ! $setting->auto_copy_if_empty) {
            return self::SUCCESS;
        }

        $nowWib = now('Asia/Jakarta');
        $todayWib = $nowWib->toDateString();

        if (! $force) {
            if ($setting->last_auto_copy_date?->format('Y-m-d') === $todayWib) {
                return self::SUCCESS;
            }

            $targetTime = preg_match('/^\d{2}:\d{2}$/', (string) $setting->auto_copy_time)
                ? (string) $setting->auto_copy_time
                : '05:30';

            if ($nowWib->format('H:i') < $targetTime) {
                return self::SUCCESS;
            }
        }

        $targetMode = ($setting->auto_copy_target === 'today') ? 'today' : 'tomorrow';
        $targetDate = $targetMode === 'tomorrow'
            ? $nowWib->copy()->addDay()->toDateString()
            : $todayWib;

        $hasTargetData = PanelHargaEntry::whereDate('entry_date', $targetDate)->exists();
        if ($hasTargetData) {
            $setting->update([
                'last_auto_copy_date' => $todayWib,
                'last_auto_copy_at' => now(),
                'last_auto_copy_summary' => "Dilewati: Data tanggal {$targetDate} sudah tersedia.",
            ]);
            $this->info("Data tanggal {$targetDate} sudah tersedia.");

            return self::SUCCESS;
        }

        $prevDateQuery = PanelHargaEntry::query();
        if ($targetMode === 'tomorrow') {
            $prevDateQuery->whereDate('entry_date', '<=', $todayWib);
        } else {
            $prevDateQuery->whereDate('entry_date', '<', $todayWib);
        }
        $prevDateRow = $prevDateQuery->orderByDesc('entry_date')->first();

        if (! $prevDateRow?->entry_date) {
            $setting->update([
                'last_auto_copy_date' => $todayWib,
                'last_auto_copy_at' => now(),
                'last_auto_copy_summary' => "Dilewati: Belum ada data sumber untuk disalin ke {$targetDate}.",
            ]);
            $this->info('Belum ada data sumber untuk disalin.');

            return self::SUCCESS;
        }

        $sourceDate = $prevDateRow->entry_date->format('Y-m-d');
        $sourceRows = PanelHargaEntry::whereDate('entry_date', $sourceDate)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $copiedCount = 0;
        DB::transaction(function () use ($sourceRows, $targetDate, &$copiedCount) {
            foreach ($sourceRows as $idx => $src) {
                PanelHargaEntry::create([
                    'entry_date' => $targetDate,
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
                $copiedCount++;
            }
        });

        $summary = "Berhasil menyalin {$copiedCount} baris dari {$sourceDate} ke {$targetDate}.";
        $setting->update([
            'last_auto_copy_date' => $todayWib,
            'last_auto_copy_at' => now(),
            'last_auto_copy_summary' => $summary,
        ]);

        $this->info($summary);

        return self::SUCCESS;
    }
}
