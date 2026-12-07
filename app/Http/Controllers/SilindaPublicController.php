<?php

namespace App\Http\Controllers;

use App\Models\Commodity;
use App\Models\HargaSilinda;
use App\Models\SilindaCommodity;
use App\Models\SilindaSetting;
use App\Services\SilindaSyncService;
use App\Services\SimpleExcelService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class SilindaPublicController extends Controller
{
    /**
     * Mapping ID komoditas Silinda ke ID komoditas lokal (`commodities`) untuk mengambil HET & kategori.
     *
     * @var array<int, int>
     */
    private const SILINDA_TO_LOCAL_COMMODITY_MAP = [
        24 => 1,   // Beras Premium
        1 => 2,    // Beras Medium
        11 => 6,   // Kacang Kedelai -> Kedelai Biji Kering (Impor)
        3 => 7,    // Bawang Merah
        15 => 8,   // Bawang Putih -> Bawang Putih Bonggol
        17 => 9,   // Cabai Merah Keriting
        2 => 10,   // Cabai Merah -> Cabai Merah Besar
        6 => 11,   // Daging Sapi -> Daging Sapi Murni
        18 => 12,  // Cabai Rawit Merah
        4 => 13,   // Daging Ayam Broiler -> Daging Ayam Ras
        5 => 14,   // Telur Ayam Ras
        8 => 15,   // Gula Pasir -> Gula Konsumsi
        7 => 16,   // Minyak Goreng Kemasan
        26 => 17,  // Minyak Goreng Curah
        12 => 18,  // Tepung Terigu Curah
        113 => 19, // Minyak Kita -> Minyakita
        88 => 20,  // Tepung Segitiga Biru -> Tepung Terigu Kemasan
        45 => 21,  // Ikan Kembung
        72 => 23,  // Ikan Bandeng
        33 => 24,  // Garam -> Garam Konsumsi
    ];

    /**
     * Load active Silinda commodities attached with matched local Commodity (for HET, category, fallback image).
     *
     * @return Collection<int, object>
     */
    private function getMappedCommodities(): Collection
    {
        $silindaComms = SilindaCommodity::query()
            ->where('is_active', true)
            ->orderBy('order')
            ->orderBy('id')
            ->get();

        $localComms = Commodity::with(['hets'])->get();
        $localById = $localComms->keyBy('id');
        $localByName = $localComms->keyBy(fn (Commodity $c) => strtolower(trim($c->name)));

        return $silindaComms->map(function (SilindaCommodity $sc) use ($localById, $localByName) {
            $mappedId = self::SILINDA_TO_LOCAL_COMMODITY_MAP[(int) $sc->commodity_id] ?? null;
            /** @var Commodity|null $local */
            $local = $mappedId ? $localById->get($mappedId) : null;
            if (! $local) {
                $local = $localByName->get(strtolower(trim($sc->name)));
            }

            return (object) [
                'id' => (int) $sc->commodity_id,
                'local_id' => $local?->id,
                'name' => $sc->name,
                'category' => $local?->category ?: 'Pangan Pokok',
                'unit' => $sc->unit ?: ($local?->unit ?: 'Kg'),
                'image_url' => $sc->image_url ?: $local?->image_url,
                'local_commodity' => $local,
            ];
        });
    }

    public function index(Request $request): Response
    {
        $locationId = SilindaSyncService::DEFAULT_LOCATION_ID;

        $maxRecordedDate = HargaSilinda::where('location_id', $locationId)->max('date')
            ?? now('Asia/Jakarta')->format('Y-m-d');
        $minRecordedDate = HargaSilinda::where('location_id', $locationId)->min('date')
            ?? '2026-01-01';

        $maxRecordedDate = Carbon::parse($maxRecordedDate)->format('Y-m-d');
        $minRecordedDate = Carbon::parse($minRecordedDate)->format('Y-m-d');

        $todayStr = now('Asia/Jakarta')->format('Y-m-d');
        $hasTodayData = HargaSilinda::where('location_id', $locationId)->whereDate('date', $todayStr)->exists();

        $requestedDate = $request->query('date');
        if (! is_string($requestedDate) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $requestedDate)) {
            $requestedDate = null;
        }

        if ($requestedDate) {
            $hasDataOnRequested = HargaSilinda::where('location_id', $locationId)->whereDate('date', $requestedDate)->exists();
            if ($hasDataOnRequested) {
                $effectiveDate = $requestedDate;
                $isFallback = false;
            } else {
                $latestBefore = HargaSilinda::where('location_id', $locationId)->whereDate('date', '<=', $requestedDate)->max('date');
                $effectiveDate = $latestBefore ? Carbon::parse($latestBefore)->format('Y-m-d') : $maxRecordedDate;
                $isFallback = true;
            }
        } else {
            $effectiveDate = $hasTodayData ? $todayStr : $maxRecordedDate;
            $isFallback = ! $hasTodayData;
        }

        $prevDateRaw = HargaSilinda::where('location_id', $locationId)
            ->whereDate('date', '<', $effectiveDate)
            ->max('date');

        $prevDate = $prevDateRaw
            ? Carbon::parse($prevDateRaw)->format('Y-m-d')
            : Carbon::parse($effectiveDate)->subDay()->format('Y-m-d');

        $commodities = $this->getMappedCommodities();

        $currentPrices = HargaSilinda::where('location_id', $locationId)
            ->whereDate('date', $effectiveDate)
            ->get()
            ->keyBy('commodity_id');

        $prevPrices = HargaSilinda::where('location_id', $locationId)
            ->whereDate('date', $prevDate)
            ->get()
            ->keyBy('commodity_id');

        $consumerCommodities = $commodities->map(function (object $c) use ($currentPrices, $prevPrices, $effectiveDate) {
            $priceRecord = $currentPrices->get($c->id);
            $prevPriceRecord = $prevPrices->get($c->id);
            /** @var Commodity|null $local */
            $local = $c->local_commodity;
            $applicableHet = $local?->hetAt($effectiveDate) ?? $local?->hets->first();

            $todayPrice = $priceRecord && $priceRecord->price !== null ? (float) $priceRecord->price : 0;
            $yesterdayPrice = $prevPriceRecord && $prevPriceRecord->price !== null ? (float) $prevPriceRecord->price : 0;
            $hetPrice = $applicableHet ? (float) $applicableHet->price : null;

            return [
                'id' => $c->id,
                'name' => $c->name,
                'category' => $c->category,
                'unit' => $c->unit,
                'image' => $c->image_url,
                'image_url' => $c->image_url,
                'today_price' => $todayPrice,
                'yesterday_price' => $yesterdayPrice,
                'het_price' => $hetPrice,
                'date' => $effectiveDate,
            ];
        })->values();

        return Inertia::render('silinda-public', [
            'consumerCommodities' => $consumerCommodities,
            'markets' => [
                [
                    'id' => (int) $locationId,
                    'name' => 'Pasar Daerah Indramayu (Silinda Jabar)',
                    'location' => 'Kabupaten Indramayu',
                ],
            ],
            'selectedMarketId' => (int) $locationId,
            'selectedMarketName' => 'Pasar Daerah Indramayu (Silinda Jabar)',
            'selectedDate' => $effectiveDate,
            'latestDate' => $maxRecordedDate,
            'requestedDate' => $requestedDate ?? ($hasTodayData ? $todayStr : null),
            'isFallback' => $isFallback,
            'hasTodayData' => $hasTodayData,
            'prevDate' => $prevDate,
            'minDate' => $minRecordedDate,
            'maxDate' => now('Asia/Jakarta')->format('Y-m-d'),
        ]);
    }

    public function chartData(Request $request): JsonResponse
    {
        $type = (string) $request->query('type', 'daily');
        $locationId = SilindaSyncService::DEFAULT_LOCATION_ID;
        $commodities = $this->getMappedCommodities();

        $commodityId = (int) $request->query('commodity_id');
        $commodity = $commodities->firstWhere('id', $commodityId) ?? $commodities->first();
        if (! $commodity) {
            return response()->json(['type' => $type, 'data' => []]);
        }
        $commodityId = $commodity->id;
        /** @var Commodity|null $localCommodity */
        $localCommodity = $commodity->local_commodity;

        if ($type === 'daily') {
            $endDate = (string) $request->query('end_date', '');
            $startDate = (string) $request->query('start_date', '');

            $latestRecorded = HargaSilinda::where('location_id', $locationId)
                ->where('commodity_id', $commodityId)
                ->max('date')
                ?? HargaSilinda::where('location_id', $locationId)->max('date')
                ?? now('Asia/Jakarta')->format('Y-m-d');
            $latestRecorded = Carbon::parse($latestRecorded)->format('Y-m-d');

            if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $endDate)) {
                $endDate = $latestRecorded;
            }
            if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $startDate)) {
                $startDate = Carbon::parse($endDate)->subDays(30)->format('Y-m-d');
            } else {
                $startCarbon = Carbon::parse($startDate);
                $endCarbon = Carbon::parse($endDate);
                if ($startCarbon->gt($endCarbon)) {
                    $startDate = $endCarbon->copy()->format('Y-m-d');
                } elseif ($startCarbon->diffInDays($endCarbon) > 31) {
                    $startDate = $endCarbon->copy()->subDays(30)->format('Y-m-d');
                }
            }

            $prices = HargaSilinda::where('location_id', $locationId)
                ->where('commodity_id', $commodityId)
                ->whereBetween('date', [$startDate, $endDate])
                ->orderBy('date')
                ->get()
                ->keyBy(fn ($item) => Carbon::parse($item->date)->format('Y-m-d'));

            $chartPoints = [];
            $current = Carbon::parse($startDate);
            $end = Carbon::parse($endDate);

            while ($current->lte($end)) {
                $dStr = $current->format('Y-m-d');
                $priceRec = $prices->get($dStr);
                $het = $localCommodity?->hetAt($dStr) ?? $localCommodity?->hets->first();

                $chartPoints[] = [
                    'date' => $dStr,
                    'label' => $current->translatedFormat('d M'),
                    'full_date' => $current->translatedFormat('l, d F Y'),
                    'price' => $priceRec && $priceRec->price !== null ? (float) $priceRec->price : 0,
                    'het' => $het ? (float) $het->price : null,
                ];
                $current->addDay();
            }

            return response()->json([
                'type' => 'daily',
                'start_date' => $startDate,
                'end_date' => $endDate,
                'commodity' => ['id' => $commodity->id, 'name' => $commodity->name, 'unit' => $commodity->unit],
                'data' => $chartPoints,
            ]);
        }

        if ($type === 'weekly') {
            $year = (int) $request->query('year', (int) now()->format('Y'));
            $month = (int) $request->query('month', (int) now()->format('n'));
            if ($month < 1 || $month > 12) {
                $month = (int) now()->format('n');
            }

            $startOfMonth = Carbon::createFromDate($year, $month, 1)->startOfMonth();
            $endOfMonth = $startOfMonth->copy()->endOfMonth();

            $prices = HargaSilinda::where('location_id', $locationId)
                ->where('commodity_id', $commodityId)
                ->whereBetween('date', [$startOfMonth->format('Y-m-d'), $endOfMonth->format('Y-m-d')])
                ->where('price', '>', 0)
                ->orderBy('date')
                ->get();

            $weeksData = [];
            $wStart = $startOfMonth->copy();
            $weekNum = 1;

            while ($wStart->lte($endOfMonth)) {
                $wEnd = $wStart->copy()->addDays(6);
                if ($wEnd->gt($endOfMonth)) {
                    $wEnd = $endOfMonth->copy();
                }

                $wPrices = $prices->filter(fn ($item) => Carbon::parse($item->date)->betweenIncluded($wStart, $wEnd));
                $avgPrice = $wPrices->count() > 0 ? round((float) $wPrices->avg('price'), 0) : 0;
                $midDate = $wStart->copy()->addDays((int) ($wStart->diffInDays($wEnd) / 2))->format('Y-m-d');
                $het = $localCommodity?->hetAt($midDate) ?? $localCommodity?->hets->first();

                $weeksData[] = [
                    'week' => $weekNum,
                    'label' => "M{$weekNum} ({$wStart->format('d')}-{$wEnd->format('d')} {$wStart->translatedFormat('M')})",
                    'date_range' => "{$wStart->translatedFormat('d M')} - {$wEnd->translatedFormat('d M Y')}",
                    'price' => $avgPrice,
                    'het' => $het ? (float) $het->price : null,
                ];

                $wStart = $wEnd->copy()->addDay();
                $weekNum++;
            }

            return response()->json([
                'type' => 'weekly',
                'year' => $year,
                'month' => $month,
                'commodity' => ['id' => $commodity->id, 'name' => $commodity->name, 'unit' => $commodity->unit],
                'data' => $weeksData,
            ]);
        }

        if ($type === 'monthly') {
            $year = (int) $request->query('year', (int) now()->format('Y'));
            $startOfYear = Carbon::createFromDate($year, 1, 1)->startOfYear();
            $endOfYear = Carbon::createFromDate($year, 12, 31)->endOfYear();

            $prices = HargaSilinda::where('location_id', $locationId)
                ->where('commodity_id', $commodityId)
                ->whereBetween('date', [$startOfYear->format('Y-m-d'), $endOfYear->format('Y-m-d')])
                ->where('price', '>', 0)
                ->get();

            $monthlyData = [];
            for ($m = 1; $m <= 12; $m++) {
                $mCarbon = Carbon::createFromDate($year, $m, 1);
                $mStart = $mCarbon->copy()->startOfMonth();
                $mEnd = $mCarbon->copy()->endOfMonth();

                $mPrices = $prices->filter(fn ($item) => Carbon::parse($item->date)->betweenIncluded($mStart, $mEnd));
                $avgPrice = $mPrices->count() > 0 ? round((float) $mPrices->avg('price'), 0) : 0;
                $midDate = $mCarbon->copy()->day(15)->format('Y-m-d');
                $het = $localCommodity?->hetAt($midDate) ?? $localCommodity?->hets->first();

                $monthlyData[] = [
                    'month' => $m,
                    'label' => $mCarbon->translatedFormat('M'),
                    'full_month' => $mCarbon->translatedFormat('F Y'),
                    'price' => $avgPrice,
                    'het' => $het ? (float) $het->price : null,
                ];
            }

            return response()->json([
                'type' => 'monthly',
                'year' => $year,
                'commodity' => ['id' => $commodity->id, 'name' => $commodity->name, 'unit' => $commodity->unit],
                'data' => $monthlyData,
            ]);
        }

        return response()->json(['error' => 'Invalid chart type'], 400);
    }

    /**
     * @return array<string, mixed>
     */
    private function getHistoryPayload(Request $request): array
    {
        $locationId = SilindaSyncService::DEFAULT_LOCATION_ID;
        $commodities = $this->getMappedCommodities();

        $isSqlite = DB::connection()->getDriverName() === 'sqlite';
        $yearSql = $isSqlite ? "strftime('%Y', date)" : 'YEAR(date)';

        $availableYears = HargaSilinda::where('location_id', $locationId)
            ->selectRaw("DISTINCT {$yearSql} as yr")
            ->orderByDesc('yr')
            ->pluck('yr')
            ->map(fn ($y) => (int) $y)
            ->values()
            ->all();

        if (empty($availableYears)) {
            $availableYears = [(int) now()->year];
        }

        $startDate = (string) $request->query('start_date', '');
        $endDate = (string) $request->query('end_date', '');
        $month = (int) $request->query('month', 0);
        $year = (int) $request->query('year', 0);

        $maxRecordedRaw = HargaSilinda::where('location_id', $locationId)->max('date');
        $maxRecordedDate = $maxRecordedRaw ? Carbon::parse($maxRecordedRaw)->format('Y-m-d') : now('Asia/Jakarta')->format('Y-m-d');

        if ($month >= 1 && $month <= 12 && $year >= 2000 && $year <= 2100) {
            $startCarbon = Carbon::createFromDate($year, $month, 1)->startOfMonth();
            $endCarbon = $startCarbon->copy()->endOfMonth();
            $maxCarbon = Carbon::parse($maxRecordedDate);
            if ($endCarbon->gt($maxCarbon) && $startCarbon->lte($maxCarbon)) {
                $endCarbon = $maxCarbon->copy();
            }
            $startDate = $startCarbon->format('Y-m-d');
            $endDate = $endCarbon->format('Y-m-d');

            $dates = [];
            $cur = $endCarbon->copy();
            while ($cur->gte($startCarbon)) {
                $dates[] = $cur->format('Y-m-d');
                $cur->subDay();
            }
        } elseif (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $startDate) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $endDate)) {
            $latestDates = HargaSilinda::where('location_id', $locationId)
                ->distinct('date')
                ->orderBy('date', 'desc')
                ->limit(14)
                ->pluck('date')
                ->map(fn ($d) => Carbon::parse($d)->format('Y-m-d'))
                ->toArray();

            if (empty($latestDates)) {
                $today = now('Asia/Jakarta');
                $latestDates = [];
                for ($i = 0; $i < 14; $i++) {
                    $latestDates[] = $today->copy()->subDays($i)->format('Y-m-d');
                }
            }

            $dates = array_values($latestDates);
            $startDate = end($dates);
            $endDate = reset($dates);
        } else {
            $startCarbon = Carbon::parse($startDate);
            $endCarbon = Carbon::parse($endDate);
            if ($startCarbon->gt($endCarbon)) {
                [$startCarbon, $endCarbon] = [$endCarbon, $startCarbon];
            }
            if ($startCarbon->diffInDays($endCarbon) > 31) {
                $startCarbon = $endCarbon->copy()->subDays(30);
            }
            $startDate = $startCarbon->format('Y-m-d');
            $endDate = $endCarbon->format('Y-m-d');

            $dates = [];
            $cur = $endCarbon->copy();
            while ($cur->gte($startCarbon)) {
                $dates[] = $cur->format('Y-m-d');
                $cur->subDay();
            }
        }

        $distinctRecordedDates = HargaSilinda::where('location_id', $locationId)
            ->whereDate('date', '<=', $endDate)
            ->distinct('date')
            ->orderBy('date', 'desc')
            ->pluck('date')
            ->map(fn ($d) => Carbon::parse($d)->format('Y-m-d'))
            ->toArray();

        $prevDateBeforeStart = HargaSilinda::where('location_id', $locationId)
            ->whereDate('date', '<', $startDate)
            ->orderBy('date', 'desc')
            ->value('date');
        $prevDateBeforeStartStr = $prevDateBeforeStart ? Carbon::parse($prevDateBeforeStart)->format('Y-m-d') : null;

        $queryDates = array_values(array_unique(array_filter(array_merge($dates, [$prevDateBeforeStartStr]))));

        $prices = HargaSilinda::where('location_id', $locationId)
            ->whereIn('date', $queryDates)
            ->get();

        $groupedPrices = [];
        foreach ($prices as $p) {
            $d = Carbon::parse($p->date)->format('Y-m-d');
            $groupedPrices[$d][(int) $p->commodity_id] = (float) $p->price;
        }

        $rows = [];
        foreach ($dates as $dateStr) {
            $cDate = Carbon::parse($dateStr);
            $datePrices = $groupedPrices[$dateStr] ?? [];

            $curIdx = array_search($dateStr, $distinctRecordedDates, true);
            $yestDateStr = ($curIdx !== false && isset($distinctRecordedDates[$curIdx + 1]))
                ? $distinctRecordedDates[$curIdx + 1]
                : $cDate->copy()->subDay()->format('Y-m-d');
            $yestPrices = $yestDateStr ? ($groupedPrices[$yestDateStr] ?? []) : [];

            $commodityPriceMap = [];
            $commodityHetMap = [];
            $commodityAboveHetMap = [];
            $commodityDiffMap = [];

            foreach ($commodities as $c) {
                $todayPrice = $datePrices[$c->id] ?? null;
                $yestPrice = $yestPrices[$c->id] ?? null;
                /** @var Commodity|null $local */
                $local = $c->local_commodity;
                $applicableHet = $local?->hetAt($dateStr) ?? $local?->hets->first();
                $hetPrice = $applicableHet ? (float) $applicableHet->price : null;

                $isAboveHet = ($todayPrice !== null && $hetPrice !== null && $hetPrice > 0 && $todayPrice > $hetPrice);

                $diffType = null;
                if ($todayPrice !== null && $yestPrice !== null) {
                    if ($todayPrice > $yestPrice) {
                        $diffType = 'up';
                    } elseif ($todayPrice < $yestPrice) {
                        $diffType = 'down';
                    } else {
                        $diffType = 'stable';
                    }
                }

                $commodityPriceMap[$c->id] = $todayPrice;
                $commodityHetMap[$c->id] = $hetPrice;
                $commodityAboveHetMap[$c->id] = $isAboveHet;
                $commodityDiffMap[$c->id] = $diffType;
            }

            $rows[] = [
                'date' => $dateStr,
                'formatted_date' => $cDate->translatedFormat('d M Y'),
                'day_name' => $cDate->translatedFormat('l'),
                'prices' => $commodityPriceMap,
                'hets' => $commodityHetMap,
                'is_above_het' => $commodityAboveHetMap,
                'diffs' => $commodityDiffMap,
            ];
        }

        $endCarbon = Carbon::parse($endDate);
        $prevMonthCarbon = $endCarbon->copy()->startOfMonth()->subMonth();
        $prevMonthStart = $prevMonthCarbon->copy()->startOfMonth()->format('Y-m-d');
        $prevMonthEnd = $prevMonthCarbon->copy()->endOfMonth()->format('Y-m-d');
        $prevMonthLabel = $prevMonthCarbon->translatedFormat('F Y');

        $prevMonthPrices = HargaSilinda::where('location_id', $locationId)
            ->whereDate('date', '>=', $prevMonthStart)
            ->whereDate('date', '<=', $prevMonthEnd)
            ->where('price', '>', 0)
            ->selectRaw('commodity_id, AVG(price) as avg_price')
            ->groupBy('commodity_id')
            ->pluck('avg_price', 'commodity_id');

        $prevMonthAverages = [];
        $commodityHets = [];

        foreach ($commodities as $c) {
            $pmVal = $prevMonthPrices[$c->id] ?? null;
            $prevMonthAverages[$c->id] = $pmVal !== null ? round((float) $pmVal, 0) : null;

            /** @var Commodity|null $local */
            $local = $c->local_commodity;
            $applicableHet = $local?->hetAt($endDate) ?? $local?->hets->first();
            $commodityHets[$c->id] = $applicableHet ? (float) $applicableHet->price : null;
        }

        $resolvedMonth = ($month >= 1 && $month <= 12) ? $month : (int) Carbon::parse($startDate)->format('n');
        $resolvedYear = ($year >= 2000) ? $year : (int) Carbon::parse($startDate)->format('Y');

        $daysInMonth = Carbon::createFromDate($resolvedYear, $resolvedMonth, 1)->daysInMonth;
        $monthName = Carbon::createFromDate($resolvedYear, $resolvedMonth, 1)->translatedFormat('F');

        $weekDefinitions = [
            1 => ['num' => 1, 'label' => 'Minggu 1', 'start_day' => 1, 'end_day' => 7, 'range_label' => "1 - 7 {$monthName}"],
            2 => ['num' => 2, 'label' => 'Minggu 2', 'start_day' => 8, 'end_day' => 14, 'range_label' => "8 - 14 {$monthName}"],
            3 => ['num' => 3, 'label' => 'Minggu 3', 'start_day' => 15, 'end_day' => 21, 'range_label' => "15 - 21 {$monthName}"],
            4 => ['num' => 4, 'label' => 'Minggu 4', 'start_day' => 22, 'end_day' => 28, 'range_label' => "22 - 28 {$monthName}"],
        ];
        if ($daysInMonth > 28) {
            $weekDefinitions[5] = [
                'num' => 5,
                'label' => 'Minggu 5',
                'start_day' => 29,
                'end_day' => $daysInMonth,
                'range_label' => "29 - {$daysInMonth} {$monthName}",
            ];
        }

        $monthStartStr = sprintf('%04d-%02d-01', $resolvedYear, $resolvedMonth);
        $monthEndStr = sprintf('%04d-%02d-%02d', $resolvedYear, $resolvedMonth, $daysInMonth);

        $monthPrices = HargaSilinda::where('location_id', $locationId)
            ->whereDate('date', '>=', $monthStartStr)
            ->whereDate('date', '<=', $monthEndStr)
            ->get();

        $pricesByCommodityAndDay = [];
        foreach ($monthPrices as $mp) {
            $dayNum = (int) Carbon::parse($mp->date)->format('j');
            $pricesByCommodityAndDay[(int) $mp->commodity_id][$dayNum] = (float) $mp->price;
        }

        $weeklyCommodityRows = [];
        foreach ($commodities as $c) {
            $cHet = $commodityHets[$c->id] ?? null;
            $commDayPrices = $pricesByCommodityAndDay[$c->id] ?? [];

            $weeksData = [];
            $allRecordedPrices = [];

            foreach ($weekDefinitions as $wNum => $wDef) {
                $wPrices = [];
                for ($d = $wDef['start_day']; $d <= $wDef['end_day']; $d++) {
                    if (isset($commDayPrices[$d]) && $commDayPrices[$d] > 0) {
                        $wPrices[] = $commDayPrices[$d];
                        $allRecordedPrices[] = $commDayPrices[$d];
                    }
                }

                $wAvg = ! empty($wPrices) ? round(array_sum($wPrices) / count($wPrices), 0) : null;
                $status = 'normal';
                $diffPct = null;

                if ($wAvg !== null && $cHet !== null && $cHet > 0 && $wAvg > $cHet) {
                    $diffPct = round((($wAvg - $cHet) / $cHet) * 100, 1);
                    $status = $diffPct > 10 ? 'danger' : 'warning';
                }

                $weeksData[$wNum] = [
                    'average' => $wAvg,
                    'recorded_days' => count($wPrices),
                    'status' => $status,
                    'diff_pct' => $diffPct,
                ];
            }

            $monthAvg = ! empty($allRecordedPrices) ? round(array_sum($allRecordedPrices) / count($allRecordedPrices), 0) : null;
            $monthStatus = 'normal';
            $monthDiffPct = null;

            if ($monthAvg !== null && $cHet !== null && $cHet > 0 && $monthAvg > $cHet) {
                $monthDiffPct = round((($monthAvg - $cHet) / $cHet) * 100, 1);
                $monthStatus = $monthDiffPct > 10 ? 'danger' : 'warning';
            }

            $weeklyCommodityRows[] = [
                'id' => $c->id,
                'name' => $c->name,
                'category' => $c->category,
                'unit' => $c->unit,
                'het' => $cHet,
                'weeks' => $weeksData,
                'month_average' => $monthAvg,
                'month_status' => $monthStatus,
                'month_diff_pct' => $monthDiffPct,
            ];
        }

        return [
            'market' => ['id' => (int) $locationId, 'name' => 'Pasar Daerah Indramayu (Silinda Jabar)'],
            'start_date' => $startDate,
            'end_date' => $endDate,
            'selected_month' => $resolvedMonth,
            'selected_year' => $resolvedYear,
            'available_years' => $availableYears,
            'prev_month_label' => $prevMonthLabel,
            'prev_month_averages' => $prevMonthAverages,
            'commodity_hets' => $commodityHets,
            'commodities' => $commodities,
            'rows' => $rows,
            'weekly_data' => [
                'month' => $resolvedMonth,
                'year' => $resolvedYear,
                'month_name' => $monthName,
                'weeks' => array_values($weekDefinitions),
                'has_week_5' => isset($weekDefinitions[5]),
                'commodity_rows' => $weeklyCommodityRows,
            ],
        ];
    }

    public function historyData(Request $request): JsonResponse
    {
        $payload = $this->getHistoryPayload($request);

        return response()->json([
            'market' => $payload['market'],
            'start_date' => $payload['start_date'],
            'end_date' => $payload['end_date'],
            'selected_month' => $payload['selected_month'],
            'selected_year' => $payload['selected_year'],
            'available_years' => $payload['available_years'],
            'prev_month_label' => $payload['prev_month_label'],
            'prev_month_averages' => $payload['prev_month_averages'],
            'commodity_hets' => $payload['commodity_hets'],
            'commodities' => $payload['commodities']->map(fn ($c) => [
                'id' => $c->id,
                'name' => $c->name,
                'category' => $c->category,
                'unit' => $c->unit,
            ]),
            'rows' => $payload['rows'],
            'weekly_data' => $payload['weekly_data'],
        ]);
    }

    public function historyExcel(Request $request, SimpleExcelService $excelService): SymfonyResponse
    {
        $payload = $this->getHistoryPayload($request);
        $marketName = 'Pasar_Indramayu_Silinda';

        if ($request->query('view_mode') === 'weekly') {
            $xlsxContent = $excelService->generateWeeklyHistoricalXlsx(
                marketName: 'Pasar Daerah Indramayu (Silinda Jabar)',
                year: $payload['selected_year'],
                month: $payload['selected_month'],
                weeklyData: $payload['weekly_data']
            );
            $filename = 'Historis_Mingguan_'.$marketName.'_'.$payload['selected_year'].'_Bln_'.$payload['selected_month'].'.xlsx';
        } else {
            $xlsxContent = $excelService->generateHistoricalXlsx(
                marketName: 'Pasar Daerah Indramayu (Silinda Jabar)',
                startDate: $payload['start_date'],
                endDate: $payload['end_date'],
                commodities: $payload['commodities'],
                rows: $payload['rows']
            );
            $filename = 'Historis_Harga_'.$marketName.'_'.$payload['start_date'].'_sd_'.$payload['end_date'].'.xlsx';
        }

        return response($xlsxContent, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'Cache-Control' => 'max-age=0',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function getMonthlyHistoryPayload(Request $request): array
    {
        $locationId = SilindaSyncService::DEFAULT_LOCATION_ID;
        $isSqlite = DB::connection()->getDriverName() === 'sqlite';
        $yearSql = $isSqlite ? "strftime('%Y', date)" : 'YEAR(date)';
        $monthSql = $isSqlite ? "CAST(strftime('%m', date) AS INTEGER)" : 'MONTH(date)';

        $availableYears = HargaSilinda::where('location_id', $locationId)
            ->selectRaw("DISTINCT {$yearSql} as yr")
            ->orderByDesc('yr')
            ->pluck('yr')
            ->map(fn ($y) => (int) $y)
            ->values()
            ->all();

        $currentYear = (int) now()->format('Y');
        if (empty($availableYears)) {
            $availableYears = [$currentYear];
        }

        $requestedYear = (int) $request->query('year');
        if ($requestedYear > 2000 && $requestedYear < 2100) {
            $year = $requestedYear;
            if (! in_array($year, $availableYears, true)) {
                $availableYears[] = $year;
                rsort($availableYears);
            }
        } else {
            $year = $availableYears[0];
        }

        $commodities = $this->getMappedCommodities();

        $monthlyPricesRaw = HargaSilinda::where('location_id', $locationId)
            ->whereYear('date', $year)
            ->where('price', '>', 0)
            ->selectRaw("commodity_id, {$monthSql} as month_num, ROUND(AVG(price), 0) as avg_price")
            ->groupBy('commodity_id', DB::raw($monthSql))
            ->get();

        $groupedMonthlyPrices = [];
        foreach ($monthlyPricesRaw as $record) {
            $groupedMonthlyPrices[(int) $record->commodity_id][(int) $record->month_num] = (float) $record->avg_price;
        }

        $monthNames = [
            1 => ['name' => 'Januari', 'short' => 'Jan'],
            2 => ['name' => 'Februari', 'short' => 'Feb'],
            3 => ['name' => 'Maret', 'short' => 'Mar'],
            4 => ['name' => 'April', 'short' => 'Apr'],
            5 => ['name' => 'Mei', 'short' => 'Mei'],
            6 => ['name' => 'Juni', 'short' => 'Jun'],
            7 => ['name' => 'Juli', 'short' => 'Jul'],
            8 => ['name' => 'Agustus', 'short' => 'Agu'],
            9 => ['name' => 'September', 'short' => 'Sep'],
            10 => ['name' => 'Oktober', 'short' => 'Okt'],
            11 => ['name' => 'November', 'short' => 'Nov'],
            12 => ['name' => 'Desember', 'short' => 'Des'],
        ];

        $months = [];
        foreach ($monthNames as $mNum => $mInfo) {
            $months[] = ['num' => $mNum, 'name' => $mInfo['name'], 'short' => $mInfo['short']];
        }

        $commodityRows = [];
        $monthCommodityPrices = array_fill(1, 12, []);
        $monthAboveHetCounts = array_fill(1, 12, 0);

        foreach ($commodities as $c) {
            $monthlyPrices = [];
            $monthlyHets = [];
            $isAboveHet = [];
            $validPricesForYear = [];

            /** @var Commodity|null $local */
            $local = $c->local_commodity;
            $latestHetRecord = $local?->hetAt(sprintf('%04d-12-31', $year)) ?? $local?->hets->first();
            $currentHetPrice = $latestHetRecord ? (float) $latestHetRecord->price : null;

            for ($m = 1; $m <= 12; $m++) {
                $price = $groupedMonthlyPrices[$c->id][$m] ?? null;
                $midDate = sprintf('%04d-%02d-15', $year, $m);
                $hetRecord = $local?->hetAt($midDate) ?? $latestHetRecord;
                $hetPrice = $hetRecord ? (float) $hetRecord->price : null;

                $above = ($price !== null && $hetPrice !== null && $hetPrice > 0 && $price > $hetPrice);

                $monthlyPrices[$m] = $price;
                $monthlyHets[$m] = $hetPrice;
                $isAboveHet[$m] = $above;

                if ($price !== null) {
                    $validPricesForYear[] = $price;
                    $monthCommodityPrices[$m][] = $price;
                }
                if ($above) {
                    $monthAboveHetCounts[$m]++;
                }
            }

            $yearlyAvg = ! empty($validPricesForYear)
                ? round(array_sum($validPricesForYear) / count($validPricesForYear), 0)
                : null;

            $commodityRows[] = [
                'id' => $c->id,
                'name' => $c->name,
                'category' => $c->category,
                'unit' => $c->unit,
                'current_het' => $currentHetPrice,
                'monthly_prices' => $monthlyPrices,
                'monthly_hets' => $monthlyHets,
                'is_above_het' => $isAboveHet,
                'yearly_average' => $yearlyAvg,
            ];
        }

        $monthSummary = [];
        for ($m = 1; $m <= 12; $m++) {
            $pricesInMonth = $monthCommodityPrices[$m];
            $monthSummary[$m] = [
                'average' => ! empty($pricesInMonth) ? round(array_sum($pricesInMonth) / count($pricesInMonth), 0) : null,
                'above_het_count' => $monthAboveHetCounts[$m],
                'recorded_count' => count($pricesInMonth),
            ];
        }

        return [
            'market' => ['id' => (int) $locationId, 'name' => 'Pasar Daerah Indramayu (Silinda Jabar)'],
            'year' => $year,
            'available_years' => $availableYears,
            'months' => $months,
            'commodities' => $commodities,
            'commodity_rows' => $commodityRows,
            'month_summary' => $monthSummary,
        ];
    }

    public function monthlyHistoryData(Request $request): JsonResponse
    {
        $payload = $this->getMonthlyHistoryPayload($request);

        return response()->json([
            'market' => $payload['market'],
            'year' => $payload['year'],
            'available_years' => $payload['available_years'],
            'months' => $payload['months'],
            'commodities' => $payload['commodities']->map(fn ($c) => [
                'id' => $c->id,
                'name' => $c->name,
                'category' => $c->category,
                'unit' => $c->unit,
            ]),
            'commodity_rows' => $payload['commodity_rows'],
            'month_summary' => $payload['month_summary'],
        ]);
    }

    public function monthlyHistoryExcel(Request $request, SimpleExcelService $excelService): SymfonyResponse
    {
        $payload = $this->getMonthlyHistoryPayload($request);

        $xlsxContent = $excelService->generateMonthlyHistoricalXlsx(
            marketName: 'Pasar Daerah Indramayu (Silinda Jabar)',
            year: $payload['year'],
            commodities: $payload['commodities'],
            commodityRows: $payload['commodity_rows'],
            monthSummary: $payload['month_summary']
        );

        $filename = 'Historis_Rata_Rata_Bulanan_Pasar_Indramayu_Silinda_'.$payload['year'].'.xlsx';

        return response($xlsxContent, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'Cache-Control' => 'max-age=0',
        ]);
    }

    private function authorizePushToken(Request $request): ?JsonResponse
    {
        $provided = trim((string) (
            $request->header('X-Silinda-Token')
            ?: $request->bearerToken()
            ?: $request->input('token')
            ?: $request->query('token')
            ?: ''
        ));
        $setting = SilindaSetting::getOrCreate();
        $expected = (string) ($setting->push_token ?? '');

        if ($provided === '' || $expected === '' || ! hash_equals($expected, $provided)) {
            return response()->json([
                'ok' => false,
                'message' => 'Token sinkronisasi Silinda tidak valid.',
            ], 401);
        }

        return null;
    }

    public function pushCommodities(Request $request): JsonResponse
    {
        if ($err = $this->authorizePushToken($request)) {
            return $err;
        }

        $items = SilindaCommodity::query()
            ->where('is_active', true)
            ->orderBy('order')
            ->orderBy('id')
            ->get(['commodity_id', 'name', 'unit']);

        return response()->json([
            'ok' => true,
            'location_id' => SilindaSyncService::DEFAULT_LOCATION_ID,
            'location_name' => SilindaSyncService::DEFAULT_LOCATION_NAME,
            'commodities' => $items->isNotEmpty()
                ? $items->map(fn (SilindaCommodity $c) => [
                    'id' => (int) $c->commodity_id,
                    'name' => $c->name,
                    'unit' => $c->unit,
                ])->values()
                : SilindaSyncService::COMMODITIES,
        ]);
    }

    public function pushFromRemote(Request $request): JsonResponse
    {
        if ($err = $this->authorizePushToken($request)) {
            return $err;
        }

        $validated = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.location_id' => ['nullable', 'string', 'max:20'],
            'items.*.location_name' => ['nullable', 'string', 'max:120'],
            'items.*.commodity_id' => ['required', 'integer', 'min:1'],
            'items.*.commodity_name' => ['required', 'string', 'max:150'],
            'items.*.unit' => ['nullable', 'string', 'max:30'],
            'items.*.date' => ['required', 'date_format:Y-m-d'],
            'items.*.price' => ['required', 'numeric', 'min:0'],
        ]);

        $now = now();
        $syncedRows = 0;

        foreach ($validated['items'] as $item) {
            $locId = trim((string) ($item['location_id'] ?? SilindaSyncService::DEFAULT_LOCATION_ID)) ?: SilindaSyncService::DEFAULT_LOCATION_ID;
            $locName = trim((string) ($item['location_name'] ?? SilindaSyncService::DEFAULT_LOCATION_NAME)) ?: SilindaSyncService::DEFAULT_LOCATION_NAME;

            HargaSilinda::updateOrCreate(
                [
                    'location_id' => $locId,
                    'commodity_id' => (int) $item['commodity_id'],
                    'date' => $item['date'],
                ],
                [
                    'location_name' => $locName,
                    'commodity_name' => trim((string) $item['commodity_name']),
                    'unit' => trim((string) ($item['unit'] ?? 'Kg')) ?: 'Kg',
                    'price' => (float) $item['price'],
                    'synced_at' => $now,
                ]
            );
            $syncedRows++;
        }

        $todayWib = now('Asia/Jakarta')->toDateString();
        $setting = SilindaSetting::getOrCreate();
        $msg = "Berhasil menerima {$syncedRows} data harga Silinda dari sinkronisasi eksternal.";
        $setting->update([
            'last_auto_sync_date' => $todayWib,
            'last_auto_sync_status' => 'success',
            'last_auto_sync_message' => $msg,
        ]);

        return response()->json([
            'ok' => true,
            'synced_rows' => $syncedRows,
            'message' => $msg,
        ]);
    }
}
