<?php

namespace App\Models;

use App\Http\Controllers\PanelHargaController;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

class BapanasHoliday extends Model
{
    public const RULE_START_YEAR = 2027;

    protected $fillable = [
        'holiday_date',
        'name',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'holiday_date' => 'date:Y-m-d',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Check whether the given date falls on a non-working day for Bapanas (year >= 2027):
     * Saturday, Sunday, or an active entry in bapanas_holidays.
     *
     * @return array{is_holiday: bool, type: ?string, reason: ?string}
     */
    public static function checkDate(Carbon|string $date): array
    {
        $carbon = $date instanceof Carbon
            ? $date->copy()->timezone('Asia/Jakarta')
            : Carbon::parse($date, 'Asia/Jakarta');

        if ((int) $carbon->format('Y') < self::RULE_START_YEAR) {
            return [
                'is_holiday' => false,
                'type' => null,
                'reason' => null,
            ];
        }

        if ($carbon->isWeekend()) {
            $dayName = $carbon->isSaturday() ? 'Sabtu' : 'Minggu';

            return [
                'is_holiday' => true,
                'type' => 'weekend',
                'reason' => "Hari Libur Akhir Pekan ({$dayName})",
            ];
        }

        $holiday = self::query()
            ->where('is_active', true)
            ->whereDate('holiday_date', $carbon->toDateString())
            ->first();

        if ($holiday) {
            return [
                'is_holiday' => true,
                'type' => 'national_holiday',
                'reason' => 'Tanggal Merah: '.$holiday->name,
            ];
        }

        return [
            'is_holiday' => false,
            'type' => null,
            'reason' => null,
        ];
    }

    /**
     * Return a prices map with '0' for every Bapanas master commodity.
     *
     * @return array<string, string>
     */
    public static function zeroPricesMap(): array
    {
        $zeros = [];
        foreach (PanelHargaController::MASTER_KOMODITAS as $kom) {
            $zeros[$kom['id']] = '0';
        }

        return $zeros;
    }

    /**
     * Find the latest working-day source date in panel_harga_entries before (or <=) $anchorDate
     * so Monday / post-holiday copies take real prices from the last working day instead of 0s.
     */
    public static function findLastWorkingDaySourceDate(string $anchorDate, bool $inclusive = false): ?string
    {
        $query = PanelHargaEntry::query()
            ->selectRaw('DATE(entry_date) as d')
            ->distinct()
            ->orderByDesc('d');

        if ($inclusive) {
            $query->whereDate('entry_date', '<=', $anchorDate);
        } else {
            $query->whereDate('entry_date', '<', $anchorDate);
        }

        $candidateDates = $query->limit(40)->pluck('d')->all();
        if (empty($candidateDates)) {
            return null;
        }

        foreach ($candidateDates as $d) {
            $dateStr = (string) $d;
            $check = self::checkDate($dateStr);
            if ($check['is_holiday']) {
                continue;
            }

            // Ensure this candidate date actually has at least one non-zero price
            $rows = PanelHargaEntry::whereDate('entry_date', $dateStr)->get(['prices']);
            foreach ($rows as $row) {
                $pMap = is_array($row->prices) ? $row->prices : [];
                foreach ($pMap as $val) {
                    if ((int) preg_replace('/[^0-9]/', '', (string) $val) > 0) {
                        return $dateStr;
                    }
                }
            }
        }

        // Fallback to most recent date if all previous dates were zero/holiday
        return (string) $candidateDates[0];
    }

    /**
     * Advance a Carbon date to the next working day (skipping weekends & active holidays for year >= 2027).
     */
    public static function nextWorkingDay(Carbon $dateWib): Carbon
    {
        $cursor = $dateWib->copy()->timezone('Asia/Jakarta');
        $guard = 0;
        while (self::checkDate($cursor)['is_holiday'] && $guard < 30) {
            $cursor->addDay();
            $guard++;
        }

        return $cursor;
    }
}
