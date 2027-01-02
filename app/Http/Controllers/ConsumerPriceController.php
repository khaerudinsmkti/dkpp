<?php

namespace App\Http\Controllers;

use App\Http\Requests\BulkConsumerPriceRequest;
use App\Http\Requests\StoreConsumerPriceRequest;
use App\Models\Commodity;
use App\Models\ConsumerPrice;
use App\Models\Market;
use App\Services\SimpleExcelService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class ConsumerPriceController extends Controller
{
    /**
     * Display a listing of consumer prices with HET comparison for the selected date and market.
     */
    public function index(Request $request): Response
    {
        $selectedDate = $request->query('date', now()->format('Y-m-d'));
        if (! is_string($selectedDate) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $selectedDate)) {
            $selectedDate = now()->format('Y-m-d');
        }

        $markets = Market::where('is_active', true)->orderBy('order')->get();
        $defaultMarketId = $markets->first()?->id;
        $selectedMarketId = (int) $request->query('market_id', $defaultMarketId ?? 0);

        $selectedMarket = $markets->firstWhere('id', $selectedMarketId) ?? $markets->first();

        // Eager-load HETs effective up to the selected date
        $commodities = Commodity::where('is_active', true)
            ->with(['hets' => fn ($query) => $query->where('effective_date', '<=', $selectedDate)->orderByDesc('effective_date')->orderByDesc('id')])
            ->orderBy('order')
            ->get();

        $existingPrices = ConsumerPrice::where('recorded_date', $selectedDate)
            ->where('market_id', $selectedMarket?->id)
            ->get()
            ->keyBy('commodity_id');

        $rows = $commodities->map(function (Commodity $commodity) use ($existingPrices, $selectedDate): array {
            $priceRecord = $existingPrices->get($commodity->id);
            $applicableHet = $commodity->hetAt($selectedDate);

            $currentPrice = $priceRecord ? (float) $priceRecord->price : null;
            $hetPrice = $applicableHet ? (float) $applicableHet->price : null;

            $diff = null;
            $diffPercentage = null;
            $status = 'not_recorded';

            if ($currentPrice !== null && $hetPrice !== null) {
                $diff = round($currentPrice - $hetPrice, 2);
                $diffPercentage = $hetPrice > 0 ? round(($diff / $hetPrice) * 100, 2) : 0;
                if ($diff > 0) {
                    $status = 'above';
                } elseif ($diff < 0) {
                    $status = 'below';
                } else {
                    $status = 'equal';
                }
            } elseif ($currentPrice !== null && $hetPrice === null) {
                $status = 'no_het';
            }

            return [
                'commodity_id' => $commodity->id,
                'commodity_name' => $commodity->name,
                'commodity_slug' => $commodity->slug,
                'category' => $commodity->category,
                'unit' => $commodity->unit,
                'order' => $commodity->order,
                'consumer_price_id' => $priceRecord?->id,
                'price' => $currentPrice,
                'notes' => $priceRecord?->notes,
                'applicable_het' => $applicableHet ? [
                    'id' => $applicableHet->id,
                    'price' => (float) $applicableHet->price,
                    'effective_date' => $applicableHet->effective_date->format('Y-m-d'),
                    'source_regulation' => $applicableHet->source_regulation,
                    'notes' => $applicableHet->notes,
                ] : null,
                'diff' => $diff,
                'diff_percentage' => $diffPercentage,
                'status' => $status,
            ];
        });

        // Summary statistics across all commodities
        $recordedCount = $rows->whereNotNull('price')->count();
        $aboveHetCount = $rows->where('status', 'above')->count();
        $belowHetCount = $rows->where('status', 'below')->count();
        $equalHetCount = $rows->where('status', 'equal')->count();

        // Unique categories for filtering
        $categories = $commodities->pluck('category')->unique()->values();

        // Optional filter application for displayed items
        $search = (string) $request->query('search', '');
        $categoryFilter = (string) $request->query('category', '');
        $statusFilter = (string) $request->query('status', 'all');

        $filteredRows = $rows->filter(function (array $item) use ($search, $categoryFilter, $statusFilter): bool {
            if ($search !== '' && ! str_contains(strtolower($item['commodity_name']), strtolower($search))) {
                return false;
            }
            if ($categoryFilter !== '' && $item['category'] !== $categoryFilter) {
                return false;
            }
            if ($statusFilter === 'above' && $item['status'] !== 'above') {
                return false;
            }
            if ($statusFilter === 'below' && $item['status'] !== 'below') {
                return false;
            }
            if ($statusFilter === 'equal' && $item['status'] !== 'equal') {
                return false;
            }
            if ($statusFilter === 'not_recorded' && $item['status'] !== 'not_recorded') {
                return false;
            }

            return true;
        })->values();

        return Inertia::render('consumer-prices/index', [
            'items' => $filteredRows,
            'allItemsForBulk' => $rows,
            'markets' => $markets,
            'selectedMarket' => $selectedMarket,
            'selectedDate' => $selectedDate,
            'categories' => $categories,
            'filters' => [
                'search' => $search,
                'category' => $categoryFilter,
                'status' => $statusFilter,
                'date' => $selectedDate,
                'market_id' => $selectedMarket?->id,
            ],
            'statistics' => [
                'total_commodities' => $commodities->count(),
                'recorded_count' => $recordedCount,
                'above_het_count' => $aboveHetCount,
                'below_het_count' => $belowHetCount,
                'equal_het_count' => $equalHetCount,
            ],
        ]);
    }

    /**
     * Store or update a single commodity price record.
     */
    public function store(StoreConsumerPriceRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        ConsumerPrice::updateOrCreate(
            [
                'commodity_id' => $validated['commodity_id'],
                'market_id' => $validated['market_id'],
                'recorded_date' => $validated['recorded_date'],
            ],
            [
                'price' => $validated['price'],
                'notes' => $validated['notes'] ?? null,
                'created_by' => $request->user()?->id,
            ]
        );

        return back()->with('success', 'Harga konsumen berhasil disimpan.');
    }

    /**
     * Bulk store or update consumer prices for a given date (or multi-day up to 31 days) and market.
     */
    public function bulkStore(BulkConsumerPriceRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $marketId = (int) $validated['market_id'];
        $defaultRecordedDate = $validated['recorded_date'] ?? null;
        $userId = $request->user()?->id;

        $recordedDates = [];
        $savedCount = 0;

        DB::transaction(function () use ($validated, $marketId, $defaultRecordedDate, $userId, &$recordedDates, &$savedCount): void {
            foreach ($validated['items'] as $item) {
                if (isset($item['price']) && $item['price'] !== null && $item['price'] !== '') {
                    $itemDate = $item['recorded_date'] ?? $defaultRecordedDate;
                    if (! $itemDate) {
                        continue;
                    }

                    ConsumerPrice::updateOrCreate(
                        [
                            'commodity_id' => $item['commodity_id'],
                            'market_id' => $marketId,
                            'recorded_date' => $itemDate,
                        ],
                        [
                            'price' => $item['price'],
                            'notes' => $item['notes'] ?? null,
                            'created_by' => $userId,
                        ]
                    );

                    $recordedDates[$itemDate] = true;
                    $savedCount++;
                }
            }
        });

        $dateCount = count($recordedDates);
        $message = $dateCount > 1
            ? "Berhasil menyimpan {$savedCount} data harga komoditas untuk {$dateCount} hari."
            : 'Semua data harga konsumen berhasil diperbarui.';

        return back()->with('success', $message);
    }

    /**
     * Remove the specified consumer price record.
     */
    public function destroy(ConsumerPrice $consumerPrice): RedirectResponse
    {
        $consumerPrice->delete();

        return back()->with('success', 'Data harga konsumen berhasil dihapus.');
    }

    /**
     * Download the official 25 commodities consumer prices template in Excel (.xlsx) or CSV format.
     * Supports daily (1 day), weekly (7 days), or monthly (up to 31 days).
     */
    public function downloadTemplate(Request $request, SimpleExcelService $excelService): SymfonyResponse
    {
        $selectedDate = $request->query('date', now()->format('Y-m-d'));
        if (! is_string($selectedDate) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $selectedDate)) {
            $selectedDate = now()->format('Y-m-d');
        }

        $format = strtolower((string) $request->query('format', 'xlsx'));
        $days = (int) $request->query('days', 1);
        $period = (string) $request->query('period', '');

        if ($period === 'weekly') {
            $days = 7;
        } elseif ($period === 'monthly') {
            $days = (int) Carbon::parse($selectedDate)->daysInMonth;
        }
        $days = max(1, min(31, $days));

        // Always query the 25 commodities in exact order
        $commodities = Commodity::where('is_active', true)
            ->with(['hets' => fn ($query) => $query->where('effective_date', '<=', $selectedDate)->orderByDesc('effective_date')->orderByDesc('id')])
            ->orderBy('order')
            ->get();

        $filenameBase = $days === 1
            ? 'format_harga_konsumen_25_komoditas'
            : ($days === 7
                ? 'format_harga_konsumen_mingguan_7_hari'
                : "format_harga_konsumen_bulanan_{$days}_hari");

        if ($format === 'csv') {
            $csv = $excelService->generateCsvTemplate($commodities, $selectedDate, [], $days);

            return response($csv, 200, [
                'Content-Type' => 'text/csv; charset=UTF-8',
                'Content-Disposition' => "attachment; filename=\"{$filenameBase}.csv\"",
            ]);
        }

        $xlsx = $excelService->generateXlsxTemplate($commodities, $selectedDate, [], $days);

        return response($xlsx, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => "attachment; filename=\"{$filenameBase}.xlsx\"",
        ]);
    }

    /**
     * Import consumer prices from an uploaded Excel or CSV file (1 day, 7 days, up to 31 days).
     */
    public function import(Request $request, SimpleExcelService $excelService): RedirectResponse
    {
        $validated = $request->validate([
            'file' => ['required', 'file', 'max:10240'],
            'market_id' => ['required', 'integer', 'exists:markets,id'],
            'recorded_date' => ['nullable', 'date_format:Y-m-d'],
            'start_date' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $file = $request->file('file');
        if (! $file) {
            return back()->withErrors(['file' => 'Berkas tidak ditemukan.']);
        }

        $extension = $file->getClientOriginalExtension();
        $allowed = ['xlsx', 'csv', 'txt', 'xls', 'tsv'];
        if (! in_array(strtolower($extension), $allowed, true)) {
            return back()->withErrors(['file' => 'Format berkas harus .xlsx atau .csv.']);
        }

        try {
            $rawRows = $excelService->parseFile($file->getRealPath(), $extension);
        } catch (\Throwable $e) {
            return back()->withErrors(['file' => 'Gagal membaca berkas Excel: '.$e->getMessage()]);
        }

        $commodities = Commodity::where('is_active', true)->orderBy('order')->get();
        $anchorDate = $validated['recorded_date'] ?? $validated['start_date'] ?? now()->format('Y-m-d');
        $result = $excelService->matchCommodityPrices($rawRows, $commodities, $anchorDate, 31);

        if (empty($result['matched'])) {
            return back()->withErrors(['file' => 'Tidak ditemukan data harga yang valid dalam berkas. Pastikan format kolom sesuai template.']);
        }

        $marketId = (int) $validated['market_id'];
        $userId = $request->user()?->id;

        DB::transaction(function () use ($result, $marketId, $anchorDate, $userId): void {
            foreach ($result['matched'] as $item) {
                $targetDate = $item['recorded_date'] ?? $anchorDate;
                ConsumerPrice::updateOrCreate(
                    [
                        'commodity_id' => $item['commodity_id'],
                        'market_id' => $marketId,
                        'recorded_date' => $targetDate,
                    ],
                    [
                        'price' => $item['price'],
                        'notes' => $item['notes'] ?? null,
                        'created_by' => $userId,
                    ]
                );
            }
        });

        $count = count($result['matched']);
        $market = Market::find($marketId);
        $marketName = $market ? $market->name : 'pasar terpilih';
        $dates = $result['dates'] ?? array_values(array_unique(array_column($result['matched'], 'recorded_date')));
        $dateCount = count($dates);

        if ($dateCount > 1) {
            $startDate = min($dates);
            $endDate = max($dates);
            $successMsg = "Berhasil mengimpor {$count} data harga komoditas ({$dateCount} hari, {$startDate} s/d {$endDate}) untuk {$marketName}.";
        } else {
            $singleDate = $dates[0] ?? $anchorDate;
            $successMsg = "Berhasil mengimpor {$count} data harga komoditas untuk {$marketName} pada tanggal {$singleDate}.";
        }

        return back()->with('success', $successMsg);
    }

    /**
     * Provide price trend data for public charts (daily, weekly, monthly).
     */
    public function chartData(Request $request): JsonResponse
    {
        $type = (string) $request->query('type', 'daily'); // 'daily', 'weekly', 'monthly'
        $commodityId = (int) $request->query('commodity_id');
        $marketId = (int) $request->query('market_id');

        if (! $commodityId) {
            $firstCommodity = Commodity::where('is_active', true)->orderBy('order')->first();
            $commodityId = $firstCommodity?->id ?? 1;
        }

        if (! $marketId) {
            $firstMarket = Market::where('is_active', true)->orderBy('order')->first();
            $marketId = $firstMarket?->id ?? 1;
        }

        $commodity = Commodity::with(['hets'])->find($commodityId);

        if ($type === 'daily') {
            // Daily chart: date range with max 31 days
            $endDate = (string) $request->query('end_date', '');
            $startDate = (string) $request->query('start_date', '');

            $latestRecordedDate = ConsumerPrice::where('market_id', $marketId)
                ->where('commodity_id', $commodityId)
                ->max('recorded_date')
                ?? ConsumerPrice::where('market_id', $marketId)->max('recorded_date')
                ?? ConsumerPrice::max('recorded_date')
                ?? now()->format('Y-m-d');

            if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $endDate)) {
                $endDate = $latestRecordedDate;
            }

            if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $startDate)) {
                $startDate = Carbon::parse($endDate)->subDays(30)->format('Y-m-d');
            } else {
                // Enforce valid order and max 31 days without shifting outside user's requested range
                $startCarbon = Carbon::parse($startDate);
                $endCarbon = Carbon::parse($endDate);
                if ($startCarbon->gt($endCarbon)) {
                    $startDate = $endCarbon->copy()->format('Y-m-d');
                } elseif ($startCarbon->diffInDays($endCarbon) > 31) {
                    $startDate = $endCarbon->copy()->subDays(30)->format('Y-m-d');
                }
            }

            $prices = ConsumerPrice::where('market_id', $marketId)
                ->where('commodity_id', $commodityId)
                ->whereBetween('recorded_date', [$startDate, $endDate])
                ->orderBy('recorded_date')
                ->get()
                ->keyBy(fn ($item) => Carbon::parse($item->recorded_date)->format('Y-m-d'));

            $chartPoints = [];
            $current = Carbon::parse($startDate);
            $end = Carbon::parse($endDate);

            while ($current->lte($end)) {
                $dStr = $current->format('Y-m-d');
                $priceRec = $prices->get($dStr);
                $het = $commodity?->hetAt($dStr);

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
                'commodity' => $commodity ? ['id' => $commodity->id, 'name' => $commodity->name, 'unit' => $commodity->unit] : null,
                'data' => $chartPoints,
            ]);
        }

        if ($type === 'weekly') {
            // Weekly chart: filter month (1-12) and year (e.g. 2026)
            $year = (int) $request->query('year', (int) now()->format('Y'));
            $month = (int) $request->query('month', (int) now()->format('n'));
            if ($month < 1 || $month > 12) {
                $month = (int) now()->format('n');
            }

            $startOfMonth = Carbon::createFromDate($year, $month, 1)->startOfMonth();
            $endOfMonth = $startOfMonth->copy()->endOfMonth();

            $prices = ConsumerPrice::where('market_id', $marketId)
                ->where('commodity_id', $commodityId)
                ->whereBetween('recorded_date', [$startOfMonth->format('Y-m-d'), $endOfMonth->format('Y-m-d')])
                ->where('price', '>', 0)
                ->orderBy('recorded_date')
                ->get();

            // Divide month into 4 or 5 weeks
            $weeksData = [];
            $wStart = $startOfMonth->copy();
            $weekNum = 1;

            while ($wStart->lte($endOfMonth)) {
                $wEnd = $wStart->copy()->addDays(6);
                if ($wEnd->gt($endOfMonth)) {
                    $wEnd = $endOfMonth->copy();
                }

                $wPrices = $prices->filter(function ($item) use ($wStart, $wEnd) {
                    $d = Carbon::parse($item->recorded_date);

                    return $d->betweenIncluded($wStart, $wEnd);
                });

                $avgPrice = $wPrices->count() > 0 ? round((float) $wPrices->avg('price'), 0) : 0;
                $midDate = $wStart->copy()->addDays((int) ($wStart->diffInDays($wEnd) / 2))->format('Y-m-d');
                $het = $commodity?->hetAt($midDate);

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
                'commodity' => $commodity ? ['id' => $commodity->id, 'name' => $commodity->name, 'unit' => $commodity->unit] : null,
                'data' => $weeksData,
            ]);
        }

        if ($type === 'monthly') {
            // Monthly chart: filter year only (12 months)
            $year = (int) $request->query('year', (int) now()->format('Y'));

            $startOfYear = Carbon::createFromDate($year, 1, 1)->startOfYear();
            $endOfYear = Carbon::createFromDate($year, 12, 31)->endOfYear();

            $prices = ConsumerPrice::where('market_id', $marketId)
                ->where('commodity_id', $commodityId)
                ->whereBetween('recorded_date', [$startOfYear->format('Y-m-d'), $endOfYear->format('Y-m-d')])
                ->where('price', '>', 0)
                ->get();

            $monthlyData = [];
            for ($m = 1; $m <= 12; $m++) {
                $mCarbon = Carbon::createFromDate($year, $m, 1);
                $mStart = $mCarbon->copy()->startOfMonth();
                $mEnd = $mCarbon->copy()->endOfMonth();

                $mPrices = $prices->filter(function ($item) use ($mStart, $mEnd) {
                    $d = Carbon::parse($item->recorded_date);

                    return $d->betweenIncluded($mStart, $mEnd);
                });

                $avgPrice = $mPrices->count() > 0 ? round((float) $mPrices->avg('price'), 0) : 0;
                $midDate = $mCarbon->copy()->day(15)->format('Y-m-d');
                $het = $commodity?->hetAt($midDate);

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
                'commodity' => $commodity ? ['id' => $commodity->id, 'name' => $commodity->name, 'unit' => $commodity->unit] : null,
                'data' => $monthlyData,
            ]);
        }

        return response()->json(['error' => 'Invalid chart type'], 400);
    }

    /**
     * Resolve historical price data for the specified market and date range.
     *
     * @return array{market: ?Market, start_date: string, end_date: string, commodities: Collection<int, Commodity>, rows: array<int, array{date: string, formatted_date: string, day_name: string, prices: array<int, float|null>}>}
     */
    protected function getHistoryPricePayload(Request $request): array
    {
        $marketId = (int) $request->query('market_id');
        if (! $marketId) {
            $firstMarket = Market::where('is_active', true)->orderBy('order')->first();
            $marketId = $firstMarket?->id ?? 1;
        }

        $market = Market::find($marketId);
        $commodities = Commodity::with(['hets'])->where('is_active', true)->orderBy('order')->get();

        $isSqlite = DB::connection()->getDriverName() === 'sqlite';
        $yearSql = $isSqlite ? "strftime('%Y', recorded_date)" : 'YEAR(recorded_date)';

        $availableYears = ConsumerPrice::where('market_id', $marketId)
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

        // 1. If explicit month and year are requested (Monthly Filter)
        if ($month >= 1 && $month <= 12 && $year >= 2000 && $year <= 2100) {
            $startCarbon = Carbon::createFromDate($year, $month, 1)->startOfMonth();
            $endCarbon = $startCarbon->copy()->endOfMonth();

            $maxRecordedDate = ConsumerPrice::where('market_id', $marketId)->max('recorded_date')
                ?? ConsumerPrice::max('recorded_date')
                ?? now()->format('Y-m-d');
            $maxCarbon = Carbon::parse($maxRecordedDate);

            // If selected month is current/future and max recorded date falls within this month, cap to maxRecordedDate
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
        }
        // 2. If date range is not specified or invalid, default to 14 latest distinct dates in this market
        elseif (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $startDate) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $endDate)) {
            $latestDates = ConsumerPrice::where('market_id', $marketId)
                ->distinct('recorded_date')
                ->orderBy('recorded_date', 'desc')
                ->limit(14)
                ->pluck('recorded_date')
                ->map(fn ($d) => Carbon::parse($d)->format('Y-m-d'))
                ->toArray();

            if (empty($latestDates)) {
                $today = now();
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

            $maxRecordedDate = ConsumerPrice::where('market_id', $marketId)->max('recorded_date')
                ?? ConsumerPrice::max('recorded_date')
                ?? now()->format('Y-m-d');
            $maxCarbon = Carbon::parse($maxRecordedDate);

            if ($endCarbon->gt($maxCarbon) && ! ConsumerPrice::where('market_id', $marketId)->where('recorded_date', $endCarbon->format('Y-m-d'))->exists()) {
                if ($startCarbon->isSameMonth($endCarbon)) {
                    $endCarbon = $maxCarbon->copy();
                    if ($startCarbon->gt($endCarbon)) {
                        $startCarbon = $endCarbon->copy()->startOfMonth();
                    }
                } else {
                    $diffDays = $startCarbon->diffInDays($endCarbon);
                    $endCarbon = $maxCarbon->copy();
                    $startCarbon = $endCarbon->copy()->subDays(min(30, max(6, $diffDays)));
                }
            }

            if ($startCarbon->gt($endCarbon)) {
                $temp = $startCarbon;
                $startCarbon = $endCarbon;
                $endCarbon = $temp;
            }

            // Enforce max 31 days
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

        // Distinct recorded dates up to endDate in this market to find yesterday's record
        $distinctRecordedDates = ConsumerPrice::where('market_id', $marketId)
            ->where('recorded_date', '<=', $endDate)
            ->distinct('recorded_date')
            ->orderBy('recorded_date', 'desc')
            ->pluck('recorded_date')
            ->map(fn ($d) => Carbon::parse($d)->format('Y-m-d'))
            ->toArray();

        // Get the date before $startDate to query its prices as well
        $prevDateBeforeStart = ConsumerPrice::where('market_id', $marketId)
            ->where('recorded_date', '<', $startDate)
            ->orderBy('recorded_date', 'desc')
            ->value('recorded_date');
        $prevDateBeforeStartStr = $prevDateBeforeStart ? Carbon::parse($prevDateBeforeStart)->format('Y-m-d') : null;

        $queryDates = array_values(array_unique(array_filter(array_merge($dates, [$prevDateBeforeStartStr]))));

        $prices = ConsumerPrice::where('market_id', $marketId)
            ->whereIn('recorded_date', $queryDates)
            ->get();

        $groupedPrices = [];
        foreach ($prices as $p) {
            $d = Carbon::parse($p->recorded_date)->format('Y-m-d');
            $groupedPrices[$d][$p->commodity_id] = (float) $p->price;
        }

        $rows = [];
        foreach ($dates as $dateStr) {
            $cDate = Carbon::parse($dateStr);
            $datePrices = $groupedPrices[$dateStr] ?? [];

            // Find yesterday date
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

                $applicableHet = $c->hetAt($dateStr);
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

        // Calculate previous month's date bounds & averages
        $endCarbon = Carbon::parse($endDate);
        $prevMonthCarbon = $endCarbon->copy()->startOfMonth()->subMonth();
        $prevMonthStart = $prevMonthCarbon->copy()->startOfMonth()->format('Y-m-d');
        $prevMonthEnd = $prevMonthCarbon->copy()->endOfMonth()->format('Y-m-d');
        $prevMonthLabel = $prevMonthCarbon->translatedFormat('F Y');

        $prevMonthPrices = ConsumerPrice::where('market_id', $marketId)
            ->where('recorded_date', '>=', $prevMonthStart)
            ->where('recorded_date', '<=', $prevMonthEnd)
            ->selectRaw('commodity_id, AVG(price) as avg_price')
            ->groupBy('commodity_id')
            ->pluck('avg_price', 'commodity_id');

        $prevMonthAverages = [];
        $commodityHets = [];

        foreach ($commodities as $c) {
            $pmVal = $prevMonthPrices[$c->id] ?? null;
            $prevMonthAverages[$c->id] = $pmVal !== null ? round((float) $pmVal, 0) : null;

            $applicableHet = $c->hetAt($endDate) ?? $c->hets->first();
            $commodityHets[$c->id] = $applicableHet ? (float) $applicableHet->price : null;
        }

        $resolvedMonth = ($month >= 1 && $month <= 12) ? $month : (int) Carbon::parse($startDate)->format('n');
        $resolvedYear = ($year >= 2000) ? $year : (int) Carbon::parse($startDate)->format('Y');

        // Build Weekly Data for the resolved month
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

        // Query all prices for this entire resolved month to build complete weekly stats
        $monthStartStr = sprintf('%04d-%02d-01', $resolvedYear, $resolvedMonth);
        $monthEndStr = sprintf('%04d-%02d-%02d', $resolvedYear, $resolvedMonth, $daysInMonth);

        $monthPrices = ConsumerPrice::where('market_id', $marketId)
            ->where('recorded_date', '>=', $monthStartStr)
            ->where('recorded_date', '<=', $monthEndStr)
            ->get();

        $pricesByCommodityAndDay = [];
        foreach ($monthPrices as $mp) {
            $dayNum = (int) Carbon::parse($mp->recorded_date)->format('j');
            $pricesByCommodityAndDay[$mp->commodity_id][$dayNum] = (float) $mp->price;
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

                $wAvg = !empty($wPrices) ? round(array_sum($wPrices) / count($wPrices), 0) : null;
                $status = 'normal';
                $diffPct = null;

                if ($wAvg !== null && $cHet !== null && $cHet > 0 && $wAvg > $cHet) {
                    $diffPct = round((($wAvg - $cHet) / $cHet) * 100, 1);
                    if ($diffPct > 10) {
                        $status = 'danger'; // merah (> 10%)
                    } elseif ($diffPct > 0) {
                        $status = 'warning'; // kuning (1-10%)
                    }
                }

                $weeksData[$wNum] = [
                    'average' => $wAvg,
                    'recorded_days' => count($wPrices),
                    'status' => $status,
                    'diff_pct' => $diffPct,
                ];
            }

            $monthAvg = !empty($allRecordedPrices) ? round(array_sum($allRecordedPrices) / count($allRecordedPrices), 0) : null;
            $monthStatus = 'normal';
            $monthDiffPct = null;

            if ($monthAvg !== null && $cHet !== null && $cHet > 0 && $monthAvg > $cHet) {
                $monthDiffPct = round((($monthAvg - $cHet) / $cHet) * 100, 1);
                if ($monthDiffPct > 10) {
                    $monthStatus = 'danger';
                } elseif ($monthDiffPct > 0) {
                    $monthStatus = 'warning';
                }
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

        $weeklyPayload = [
            'month' => $resolvedMonth,
            'year' => $resolvedYear,
            'month_name' => $monthName,
            'weeks' => array_values($weekDefinitions),
            'has_week_5' => isset($weekDefinitions[5]),
            'commodity_rows' => $weeklyCommodityRows,
        ];

        return [
            'market' => $market,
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
            'weekly_data' => $weeklyPayload,
        ];
    }

    /**
     * Get historical price data in JSON format for the interactive table.
     */
    public function historyData(Request $request): JsonResponse
    {
        $payload = $this->getHistoryPricePayload($request);

        return response()->json([
            'market' => $payload['market'] ? [
                'id' => $payload['market']->id,
                'name' => $payload['market']->name,
            ] : null,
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

    /**
     * Download historical price data as Excel (.xlsx).
     */
    public function historyExcel(Request $request, SimpleExcelService $excelService): SymfonyResponse
    {
        $payload = $this->getHistoryPricePayload($request);
        $marketName = $payload['market']?->name ?? 'Pasar Indramayu';
        $safeMarketName = preg_replace('/[^A-Za-z0-9_-]/', '_', $marketName);

        if ($request->query('view_mode') === 'weekly') {
            $xlsxContent = $excelService->generateWeeklyHistoricalXlsx(
                marketName: $marketName,
                year: $payload['selected_year'],
                month: $payload['selected_month'],
                weeklyData: $payload['weekly_data']
            );
            $filename = 'Historis_Mingguan_'.$safeMarketName.'_'.$payload['selected_year'].'_Bln_'.$payload['selected_month'].'.xlsx';
        } else {
            $xlsxContent = $excelService->generateHistoricalXlsx(
                marketName: $marketName,
                startDate: $payload['start_date'],
                endDate: $payload['end_date'],
                commodities: $payload['commodities'],
                rows: $payload['rows']
            );
            $filename = 'Historis_Harga_'.$safeMarketName.'_'.$payload['start_date'].'_sd_'.$payload['end_date'].'.xlsx';
        }

        return response($xlsxContent, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'Cache-Control' => 'max-age=0',
        ]);
    }

    /**
     * Stream / download daily or weekly historical consumer price report as A4 Landscape PDF (DomPDF).
     */
    public function historyPdf(Request $request): SymfonyResponse
    {
        $payload = $this->getHistoryPricePayload($request);
        $marketName = $payload['market']?->name ?? 'Pasar Daerah Indramayu';
        $safeMarketName = preg_replace('/[^A-Za-z0-9_-]/', '_', $marketName);
        $viewMode = $request->query('view_mode') === 'weekly' ? 'weekly' : 'daily';

        $monthNames = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
        ];
        $selectedMonth = (int) ($payload['selected_month'] ?? now()->month);
        $selectedYear = (int) ($payload['selected_year'] ?? now()->year);
        $monthLabel = $monthNames[$selectedMonth] ?? '';

        $periodText = $viewMode === 'weekly'
            ? "Bulan {$monthLabel} {$selectedYear} ({$payload['start_date']} s/d {$payload['end_date']})"
            : "{$payload['start_date']} s/d {$payload['end_date']}";

        $computeStdevCv = static function (array $vals): array {
            $valid = [];
            foreach ($vals as $v) {
                if ($v !== null && is_numeric($v) && (float) $v > 0) {
                    $valid[] = (float) $v;
                }
            }
            $n = count($valid);
            if ($n === 0) {
                return ['stdev' => null, 'cv' => null];
            }
            if ($n === 1) {
                return ['stdev' => 0.0, 'cv' => 0.0];
            }
            $mean = array_sum($valid) / $n;
            $sumSq = 0.0;
            foreach ($valid as $v) {
                $sumSq += ($v - $mean) ** 2;
            }
            $sd = sqrt($sumSq / ($n - 1));

            return [
                'stdev' => round($sd),
                'cv' => $mean > 0 ? round(($sd / $mean) * 100, 2) : 0.0,
            ];
        };

        $formatPctCell = static function (?float $current, ?float $base): array {
            if ($current === null || $base === null || $base <= 0) {
                return ['text' => '-', 'style' => 'color:#94a3b8;'];
            }
            $pct = (($current - $base) / $base) * 100;
            $sign = $pct > 0 ? '+' : '';
            $text = $sign.number_format($pct, 1, ',', '.').'%';

            if ($pct < 0) {
                return ['text' => $text, 'style' => 'background-color:#dcfce7;color:#15803d;font-weight:bold;'];
            }
            if ($pct > 10) {
                return ['text' => $text, 'style' => 'background-color:#fee2e2;color:#b91c1c;font-weight:bold;'];
            }
            if ($pct > 0) {
                return ['text' => $text, 'style' => 'background-color:#fef9c3;color:#a16207;font-weight:bold;'];
            }

            return ['text' => '0,0%', 'style' => 'color:#0f172a;'];
        };

        $logoDataUri = null;
        $logoPath = storage_path('app/public/indramayu_logo.png');
        if (is_file($logoPath)) {
            $logoDataUri = 'data:image/png;base64,'.base64_encode((string) file_get_contents($logoPath));
        }

        // Weekly data preparation
        $weeklyWeeks = $payload['weekly_data']['weeks'] ?? [];
        $weeklyRows = [];
        $weekSums = [];
        $weekCounts = [];
        $allMonthAvgs = [];

        foreach (($payload['weekly_data']['commodity_rows'] ?? []) as $r) {
            $weekVals = [];
            foreach ($weeklyWeeks as $w) {
                $wNum = $w['num'];
                $avg = $r['weeks'][$wNum]['average'] ?? null;
                $weekVals[] = $avg;
                if ($avg !== null && is_numeric($avg) && (float) $avg > 0) {
                    $weekSums[$wNum] = ($weekSums[$wNum] ?? 0.0) + (float) $avg;
                    $weekCounts[$wNum] = ($weekCounts[$wNum] ?? 0) + 1;
                }
            }
            if (! empty($r['month_average']) && (float) $r['month_average'] > 0) {
                $allMonthAvgs[] = (float) $r['month_average'];
            }
            $stats = $computeStdevCv($weekVals);
            $r['stdev'] = $stats['stdev'];
            $r['cv'] = $stats['cv'];
            $weeklyRows[] = $r;
        }

        $weeklySummaryAvgs = [];
        foreach ($weeklyWeeks as $w) {
            $wNum = $w['num'];
            $weeklySummaryAvgs[$wNum] = ! empty($weekCounts[$wNum])
                ? round($weekSums[$wNum] / $weekCounts[$wNum])
                : null;
        }
        $weeklyOverallAvg = ! empty($allMonthAvgs)
            ? round(array_sum($allMonthAvgs) / count($allMonthAvgs))
            : null;

        // Daily data preparation
        $commodities = $payload['commodities']->map(fn ($c) => [
            'id' => $c->id,
            'name' => $c->name,
            'unit' => $c->unit,
        ])->values()->all();

        $dailyRows = $payload['rows'] ?? [];
        $commodityHets = $payload['commodity_hets'] ?? [];
        $prevMonthAvgs = $payload['prev_month_averages'] ?? [];

        $dailyPeriodAvgs = [];
        $dailyStdevCv = [];
        $pctHetCells = [];
        $pctPrevMonthCells = [];

        foreach ($commodities as $c) {
            $cid = $c['id'];
            $vals = [];
            foreach ($dailyRows as $r) {
                $p = $r['prices'][$cid] ?? null;
                if ($p !== null && is_numeric($p) && (float) $p > 0) {
                    $vals[] = (float) $p;
                }
            }
            $avg = ! empty($vals) ? round(array_sum($vals) / count($vals)) : null;
            $dailyPeriodAvgs[$cid] = $avg;
            $dailyStdevCv[$cid] = $computeStdevCv($vals);

            $hetVal = isset($commodityHets[$cid]) && (float) $commodityHets[$cid] > 0
                ? (float) $commodityHets[$cid]
                : (isset($dailyRows[0]['hets'][$cid]) && (float) $dailyRows[0]['hets'][$cid] > 0
                    ? (float) $dailyRows[0]['hets'][$cid]
                    : null);
            $commodityHets[$cid] = $hetVal;

            $prevVal = isset($prevMonthAvgs[$cid]) && (float) $prevMonthAvgs[$cid] > 0
                ? (float) $prevMonthAvgs[$cid]
                : null;

            $pctHetCells[$cid] = $formatPctCell($avg, $hetVal);
            $pctPrevMonthCells[$cid] = $formatPctCell($avg, $prevVal);
        }

        $pdf = Pdf::loadView('pdf.harga-konsumen-history-report', [
            'logoDataUri' => $logoDataUri,
            'marketName' => $marketName,
            'viewMode' => $viewMode,
            'periodText' => $periodText,
            'printedAt' => now('Asia/Jakarta')->translatedFormat('d F Y H:i').' WIB',
            'weeklyWeeks' => $weeklyWeeks,
            'weeklyRows' => $weeklyRows,
            'weeklySummaryAvgs' => $weeklySummaryAvgs,
            'weeklyOverallAvg' => $weeklyOverallAvg,
            'commodities' => $commodities,
            'dailyRows' => $dailyRows,
            'dailyPeriodAvgs' => $dailyPeriodAvgs,
            'commodityHets' => $commodityHets,
            'prevMonthAvgs' => $prevMonthAvgs,
            'pctHetCells' => $pctHetCells,
            'pctPrevMonthCells' => $pctPrevMonthCells,
            'dailyStdevCv' => $dailyStdevCv,
        ])->setPaper('a4', 'landscape');

        $filename = $viewMode === 'weekly'
            ? "Perkembangan_Harga_Mingguan_{$safeMarketName}_{$selectedYear}_Bln_{$selectedMonth}.pdf"
            : "Perkembangan_Harga_Harian_{$safeMarketName}_{$payload['start_date']}_sd_{$payload['end_date']}.pdf";

        return $pdf->stream($filename);
    }

    /**
     * Resolve monthly historical price data (Jan - Dec) for the specified market and year.
     *
     * @return array{
     *     market: ?Market,
     *     year: int,
     *     available_years: array<int, int>,
     *     months: array<int, array{num: int, name: string, short: string}>,
     *     commodities: Collection<int, Commodity>,
     *     commodity_rows: array<int, array{
     *         id: int,
     *         name: string,
     *         category: string,
     *         unit: string,
     *         current_het: float|null,
     *         monthly_prices: array<int, float|null>,
     *         monthly_hets: array<int, float|null>,
     *         is_above_het: array<int, bool>,
     *         yearly_average: float|null,
     *     }>,
     *     month_summary: array<int, array{
     *         average: float|null,
     *         above_het_count: int,
     *         recorded_count: int,
     *     }>,
     * }
     */
    protected function getMonthlyHistoryPricePayload(Request $request): array
    {
        $marketId = (int) $request->query('market_id');
        if (! $marketId) {
            $firstMarket = Market::where('is_active', true)->orderBy('order')->first();
            $marketId = $firstMarket?->id ?? 1;
        }

        $market = Market::find($marketId);

        $isSqlite = DB::connection()->getDriverName() === 'sqlite';
        $yearSql = $isSqlite ? "strftime('%Y', recorded_date)" : 'YEAR(recorded_date)';
        $monthSql = $isSqlite ? "CAST(strftime('%m', recorded_date) AS INTEGER)" : 'MONTH(recorded_date)';

        // Get available recorded years for this market
        $availableYears = ConsumerPrice::where('market_id', $marketId)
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

        $commodities = Commodity::with(['hets'])->where('is_active', true)->orderBy('order')->get();

        // Query monthly averages in a single aggregated SQL query
        $monthlyPricesRaw = ConsumerPrice::where('market_id', $marketId)
            ->whereYear('recorded_date', $year)
            ->where('price', '>', 0)
            ->selectRaw("commodity_id, {$monthSql} as month_num, ROUND(AVG(price), 0) as avg_price, COUNT(*) as sample_count")
            ->groupBy('commodity_id', DB::raw($monthSql))
            ->get();

        $groupedMonthlyPrices = [];
        foreach ($monthlyPricesRaw as $record) {
            $groupedMonthlyPrices[(int) $record->commodity_id][(int) $record->month_num] = (float) $record->avg_price;
        }

        // Query previous year monthly averages to compute previous year average & YoY % change
        $prevYear = $year - 1;
        $prevYearMonthlyRaw = ConsumerPrice::where('market_id', $marketId)
            ->whereYear('recorded_date', $prevYear)
            ->where('price', '>', 0)
            ->selectRaw("commodity_id, {$monthSql} as month_num, ROUND(AVG(price), 0) as avg_price")
            ->groupBy('commodity_id', DB::raw($monthSql))
            ->get();

        $prevYearMonthlyGrouped = [];
        foreach ($prevYearMonthlyRaw as $rec) {
            $prevYearMonthlyGrouped[(int) $rec->commodity_id][] = (float) $rec->avg_price;
        }
        $prevYearAverages = [];
        foreach ($prevYearMonthlyGrouped as $cid => $vals) {
            if (! empty($vals)) {
                $prevYearAverages[$cid] = round(array_sum($vals) / count($vals), 0);
            }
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
            $months[] = [
                'num' => $mNum,
                'name' => $mInfo['name'],
                'short' => $mInfo['short'],
            ];
        }

        $commodityRows = [];
        $monthCommodityPrices = array_fill(1, 12, []);
        $monthAboveHetCounts = array_fill(1, 12, 0);

        foreach ($commodities as $c) {
            $monthlyPrices = [];
            $monthlyHets = [];
            $isAboveHet = [];
            $validPricesForYear = [];

            $latestHetRecord = $c->hetAt(sprintf('%04d-12-31', $year)) ?? $c->hets->first();
            $currentHetPrice = $latestHetRecord ? (float) $latestHetRecord->price : null;

            for ($m = 1; $m <= 12; $m++) {
                $price = $groupedMonthlyPrices[$c->id][$m] ?? null;
                $midDate = sprintf('%04d-%02d-15', $year, $m);
                $hetRecord = $c->hetAt($midDate) ?? $latestHetRecord;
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
            $prevYearAvg = $prevYearAverages[$c->id] ?? null;
            $yoyChangePct = ($yearlyAvg !== null && $prevYearAvg !== null && $prevYearAvg > 0)
                ? round((($yearlyAvg - $prevYearAvg) / $prevYearAvg) * 100, 2)
                : null;
            $hetDiffPct = ($yearlyAvg !== null && $currentHetPrice !== null && $currentHetPrice > 0)
                ? round((($yearlyAvg - $currentHetPrice) / $currentHetPrice) * 100, 2)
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
                'prev_year_average' => $prevYearAvg,
                'yoy_change_pct' => $yoyChangePct,
                'het_diff_pct' => $hetDiffPct,
            ];
        }

        $monthSummary = [];
        for ($m = 1; $m <= 12; $m++) {
            $pricesInMonth = $monthCommodityPrices[$m];
            $monthAvg = ! empty($pricesInMonth) ? round(array_sum($pricesInMonth) / count($pricesInMonth), 0) : null;
            $monthSummary[$m] = [
                'average' => $monthAvg,
                'above_het_count' => $monthAboveHetCounts[$m],
                'recorded_count' => count($pricesInMonth),
            ];
        }

        return [
            'market' => $market,
            'year' => $year,
            'available_years' => $availableYears,
            'months' => $months,
            'commodities' => $commodities,
            'commodity_rows' => $commodityRows,
            'month_summary' => $monthSummary,
        ];
    }

    /**
     * Get monthly historical price data in JSON format for the interactive table.
     */
    public function monthlyHistoryData(Request $request): JsonResponse
    {
        $payload = $this->getMonthlyHistoryPricePayload($request);

        return response()->json([
            'market' => $payload['market'] ? [
                'id' => $payload['market']->id,
                'name' => $payload['market']->name,
            ] : null,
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

    /**
     * Download monthly historical price data as Excel (.xlsx).
     */
    public function monthlyHistoryExcel(Request $request, SimpleExcelService $excelService): SymfonyResponse
    {
        $payload = $this->getMonthlyHistoryPricePayload($request);
        $marketName = $payload['market']?->name ?? 'Pasar Indramayu';
        $safeMarketName = preg_replace('/[^A-Za-z0-9_-]/', '_', $marketName);
        $viewMode = $request->query('view_mode') === 'by_month' ? 'by_month' : 'by_commodity';

        if ($viewMode === 'by_month') {
            $targetCvMap = [
                'beraspremium' => 5,
                'berasmedium' => 5,
                'kedelaibijikeringimpor' => 10,
                'bawangmerah' => 25,
                'bawangputihbonggol' => 25,
                'cabaimerahkeriting' => 50,
                'cabairawitmerah' => 50,
                'dagingsapimurni' => 10,
                'dagingayamras' => 10,
                'telurayamras' => 10,
                'gulapasirlokal' => 10,
                'gulakonsumsi' => 10,
                'minyakgorengkemasan' => 10,
                'minyakgorengcurah' => 10,
                'jagungtkpeternak' => 10,
                'cabaimerahbesar' => 50,
                'minyakita' => 10,
                'minyakkita' => 10,
            ];

            $rows = [];
            foreach ($payload['commodity_rows'] as $row) {
                $validVals = [];
                for ($m = 1; $m <= 12; $m++) {
                    $val = $row['monthly_prices'][$m] ?? null;
                    if ($val !== null && is_numeric($val) && (float) $val > 0) {
                        $validVals[] = (float) $val;
                    }
                }

                $stdev = null;
                $cv = null;
                $minPrice = ! empty($validVals) ? min($validVals) : null;
                $maxPrice = ! empty($validVals) ? max($validVals) : null;
                $count = count($validVals);
                if ($count === 1) {
                    $stdev = 0.0;
                    $cv = 0.0;
                } elseif ($count > 1) {
                    $mean = array_sum($validVals) / $count;
                    $sumSq = 0.0;
                    foreach ($validVals as $v) {
                        $sumSq += ($v - $mean) ** 2;
                    }
                    $sd = sqrt($sumSq / ($count - 1));
                    $stdev = round($sd);
                    $cv = $mean > 0 ? round(($sd / $mean) * 100, 2) : 0.0;
                }

                $normName = preg_replace('/[^a-z0-9]/', '', mb_strtolower((string) ($row['name'] ?? '')));
                $row['target_cv'] = $targetCvMap[$normName] ?? null;
                $row['min_price'] = $minPrice;
                $row['max_price'] = $maxPrice;
                $row['stdev'] = $stdev;
                $row['cv'] = $cv;
                $rows[] = $row;
            }

            $xlsxContent = $excelService->generateMonthlyCalendarHistoricalXlsx(
                marketName: $marketName,
                year: (int) $payload['year'],
                months: $payload['months'],
                rows: $rows
            );
            $filename = 'Historis_Rata_Rata_Bulanan_Kalender_'.$safeMarketName.'_'.$payload['year'].'.xlsx';
        } else {
            $xlsxContent = $excelService->generateMonthlyHistoricalXlsx(
                marketName: $marketName,
                year: $payload['year'],
                commodities: $payload['commodities'],
                commodityRows: $payload['commodity_rows'],
                monthSummary: $payload['month_summary']
            );
            $filename = 'Historis_Rata_Rata_Bulanan_'.$safeMarketName.'_'.$payload['year'].'.xlsx';
        }

        return response($xlsxContent, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'Cache-Control' => 'max-age=0',
        ]);
    }

    /**
     * Stream / download monthly historical average price table as A4 Landscape PDF (DomPDF).
     */
    public function monthlyHistoryPdf(Request $request): SymfonyResponse
    {
        $payload = $this->getMonthlyHistoryPricePayload($request);
        $marketName = $payload['market']?->name ?? 'Pasar Daerah Indramayu';
        $year = (int) $payload['year'];
        $search = mb_strtolower(trim((string) $request->query('search', '')));
        $viewMode = $request->query('view_mode') === 'by_month' ? 'by_month' : 'by_commodity';

        $targetCvMap = [
            'beraspremium' => 5,
            'berasmedium' => 5,
            'kedelaibijikeringimpor' => 10,
            'bawangmerah' => 25,
            'bawangputihbonggol' => 25,
            'cabaimerahkeriting' => 50,
            'cabairawitmerah' => 50,
            'dagingsapimurni' => 10,
            'dagingayamras' => 10,
            'telurayamras' => 10,
            'gulapasirlokal' => 10,
            'gulakonsumsi' => 10,
            'minyakgorengkemasan' => 10,
            'minyakgorengcurah' => 10,
            'jagungtkpeternak' => 10,
            'cabaimerahbesar' => 50,
            'minyakita' => 10,
            'minyakkita' => 10,
        ];

        $rows = [];
        foreach ($payload['commodity_rows'] as $row) {
            if ($viewMode === 'by_commodity' && $search !== '') {
                $nameMatch = str_contains(mb_strtolower((string) ($row['name'] ?? '')), $search);
                $catMatch = str_contains(mb_strtolower((string) ($row['category'] ?? '')), $search);
                if (! $nameMatch && ! $catMatch) {
                    continue;
                }
            }

            $validVals = [];
            for ($m = 1; $m <= 12; $m++) {
                $val = $row['monthly_prices'][$m] ?? null;
                if ($val !== null && is_numeric($val) && (float) $val > 0) {
                    $validVals[] = (float) $val;
                }
            }

            $stdev = null;
            $cv = null;
            $minPrice = ! empty($validVals) ? min($validVals) : null;
            $maxPrice = ! empty($validVals) ? max($validVals) : null;
            $count = count($validVals);
            if ($count === 1) {
                $stdev = 0.0;
                $cv = 0.0;
            } elseif ($count > 1) {
                $mean = array_sum($validVals) / $count;
                $sumSq = 0.0;
                foreach ($validVals as $v) {
                    $sumSq += ($v - $mean) ** 2;
                }
                $sd = sqrt($sumSq / ($count - 1));
                $stdev = round($sd);
                $cv = $mean > 0 ? round(($sd / $mean) * 100, 2) : 0.0;
            }

            $normName = preg_replace('/[^a-z0-9]/', '', mb_strtolower((string) ($row['name'] ?? '')));
            $row['target_cv'] = $targetCvMap[$normName] ?? null;
            $row['min_price'] = $minPrice;
            $row['max_price'] = $maxPrice;
            $row['stdev'] = $stdev;
            $row['cv'] = $cv;
            $rows[] = $row;
        }

        $logoDataUri = null;
        $logoPath = storage_path('app/public/indramayu_logo.png');
        if (is_file($logoPath)) {
            $logoDataUri = 'data:image/png;base64,'.base64_encode((string) file_get_contents($logoPath));
        }

        $pdf = Pdf::loadView('pdf.harga-konsumen-monthly-report', [
            'logoDataUri' => $logoDataUri,
            'marketName' => $marketName,
            'year' => $year,
            'viewMode' => $viewMode,
            'months' => $payload['months'],
            'monthShorts' => ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'],
            'rows' => $rows,
            'monthSummary' => $payload['month_summary'],
            'printedAt' => now('Asia/Jakarta')->translatedFormat('d F Y H:i').' WIB',
        ])->setPaper('a4', 'landscape');

        $safeMarketName = preg_replace('/[^A-Za-z0-9_-]/', '_', $marketName);
        $suffix = $viewMode === 'by_month' ? '_Kalender' : '';
        $filename = "Historis_Rata_Rata_Bulanan{$suffix}_{$safeMarketName}_{$year}.pdf";

        return $pdf->stream($filename);
    }

    /**
     * Stream / download 1-page A4 Portrait Infographic Brochure PDF ("INFO HARGA PANGAN")
     * supporting daily (specific date), monthly (month + year), and yearly (year) modes.
     */
    public function brochurePdf(Request $request): SymfonyResponse
    {
        $markets = Market::where('is_active', true)->orderBy('order')->get();
        $defaultMarketId = $markets->first()?->id ?? 1;
        $requestedMarketId = (int) $request->query('market_id', $defaultMarketId);
        $market = $markets->firstWhere('id', $requestedMarketId) ?? $markets->first();
        $marketId = $market?->id ?? $defaultMarketId;
        $marketName = $market?->name ?? 'Pasar Daerah Indramayu';

        $mode = (string) $request->query('mode', 'daily');
        if (! in_array($mode, ['daily', 'weekly', 'monthly', 'yearly'], true)) {
            $mode = 'daily';
        }

        $latestDate = ConsumerPrice::where('market_id', $marketId)->max('recorded_date')
            ?? ConsumerPrice::max('recorded_date')
            ?? now()->format('Y-m-d');
        $latestCarbon = Carbon::parse($latestDate);

        $monthNames = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
        ];
        $monthShorts = [
            1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr',
            5 => 'Mei', 6 => 'Jun', 7 => 'Jul', 8 => 'Agu',
            9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des',
        ];

        $commodities = Commodity::with(['hets'])
            ->where('is_active', true)
            ->orderBy('order')
            ->limit(25)
            ->get();

        $currentValues = [];
        $prevValues = [];
        $trendSeries = [];
        $comparisonLabel = '';

        if ($mode === 'daily') {
            $reqDate = $request->query('date');
            if (! is_string($reqDate) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $reqDate)) {
                $reqDate = $latestDate;
            }
            $hasOnReq = ConsumerPrice::where('market_id', $marketId)
                ->where('recorded_date', $reqDate)
                ->exists();
            if ($hasOnReq) {
                $effectiveDate = $reqDate;
            } else {
                $effectiveDate = ConsumerPrice::where('market_id', $marketId)
                    ->where('recorded_date', '<=', $reqDate)
                    ->max('recorded_date') ?? $latestDate;
            }
            $effCarbon = Carbon::parse($effectiveDate);
            $refHetDate = $effectiveDate;

            $periodRibbon = "Harga Harian di {$marketName}";
            $periodLeft = $effCarbon->format('j').' '.($monthNames[(int) $effCarbon->format('n')] ?? '');
            $periodRight = $effCarbon->format('Y');
            $priceLabel = 'Harga Harian';
            $fileSuffix = 'Harian_'.$effectiveDate;

            // Current day prices
            $dayRows = ConsumerPrice::where('market_id', $marketId)
                ->where('recorded_date', $effectiveDate)
                ->get();
            foreach ($dayRows as $r) {
                if ($r->price !== null && (float) $r->price > 0) {
                    $currentValues[$r->commodity_id] = round((float) $r->price);
                }
            }

            // Previous recorded date prices
            $prevDate = ConsumerPrice::where('market_id', $marketId)
                ->where('recorded_date', '<', $effectiveDate)
                ->max('recorded_date');
            if ($prevDate) {
                $prevCarbonDaily = Carbon::parse($prevDate);
                $comparisonLabel = 'vs Hari Kemarin ('.$prevCarbonDaily->format('j').' '.($monthNames[(int) $prevCarbonDaily->format('n')] ?? '').' '.$prevCarbonDaily->format('Y').')';
                $prevRows = ConsumerPrice::where('market_id', $marketId)
                    ->where('recorded_date', $prevDate)
                    ->get();
                foreach ($prevRows as $r) {
                    if ($r->price !== null && (float) $r->price > 0) {
                        $prevValues[$r->commodity_id] = round((float) $r->price);
                    }
                }
            } else {
                $comparisonLabel = 'vs Hari Kemarin';
            }

            // Last 14 recorded dates up to effectiveDate for sparkline
            $recentDates = ConsumerPrice::where('market_id', $marketId)
                ->where('recorded_date', '<=', $effectiveDate)
                ->select('recorded_date')
                ->distinct()
                ->orderByDesc('recorded_date')
                ->limit(14)
                ->pluck('recorded_date')
                ->reverse()
                ->values()
                ->all();

            if (! empty($recentDates)) {
                $histRows = ConsumerPrice::where('market_id', $marketId)
                    ->whereIn('recorded_date', $recentDates)
                    ->orderBy('recorded_date')
                    ->get();
                foreach ($histRows as $r) {
                    if ($r->price !== null && (float) $r->price > 0) {
                        $trendSeries[$r->commodity_id][] = (float) $r->price;
                    }
                }
            }
        } elseif ($mode === 'weekly') {
            $year = (int) $request->query('year', (int) $latestCarbon->format('Y'));
            $month = (int) $request->query('month', (int) $latestCarbon->format('n'));
            if ($year < 2020 || $year > 2035) {
                $year = (int) $latestCarbon->format('Y');
            }
            if ($month < 1 || $month > 12) {
                $month = (int) $latestCarbon->format('n');
            }

            $daysInMonth = Carbon::createFromDate($year, $month, 1)->daysInMonth;
            $maxWeek = $daysInMonth > 28 ? 5 : 4;
            $week = (int) $request->query('week', 1);
            if ($week < 1) {
                $week = 1;
            } elseif ($week > $maxWeek) {
                $week = $maxWeek;
            }

            $startDay = ($week - 1) * 7 + 1;
            $endDay = $week === 5 ? $daysInMonth : min($week * 7, $daysInMonth);

            $weekStart = sprintf('%04d-%02d-%02d', $year, $month, $startDay);
            $weekEnd = sprintf('%04d-%02d-%02d', $year, $month, $endDay);
            $refHetDate = $weekEnd;

            $mName = $monthNames[$month] ?? '';
            $mShort = $monthShorts[$month] ?? '';
            $periodRibbon = "Rata-rata Mingguan di {$marketName}";
            $periodLeft = "Minggu {$week} ({$startDay}-{$endDay} {$mShort})";
            $periodRight = (string) $year;
            $priceLabel = 'Rata-rata Harga';
            $fileSuffix = sprintf('Mingguan_%04d_%02d_Minggu%d', $year, $month, $week);

            $weekRows = ConsumerPrice::where('market_id', $marketId)
                ->whereBetween('recorded_date', [$weekStart, $weekEnd])
                ->orderBy('recorded_date')
                ->get();

            $sumByComm = [];
            $cntByComm = [];
            foreach ($weekRows as $r) {
                if ($r->price !== null && (float) $r->price > 0) {
                    $val = (float) $r->price;
                    $sumByComm[$r->commodity_id] = ($sumByComm[$r->commodity_id] ?? 0.0) + $val;
                    $cntByComm[$r->commodity_id] = ($cntByComm[$r->commodity_id] ?? 0) + 1;
                    $trendSeries[$r->commodity_id][] = $val;
                }
            }
            foreach ($sumByComm as $cid => $sum) {
                $currentValues[$cid] = round($sum / max(1, $cntByComm[$cid]));
            }

            // Previous week comparison:
            // If Minggu 1 -> compare with last week of previous month
            if ($week === 1) {
                $prevMonthCarbon = Carbon::createFromDate($year, $month, 1)->subMonth();
                $prevYearNum = (int) $prevMonthCarbon->format('Y');
                $prevMonthNum = (int) $prevMonthCarbon->format('n');
                $prevDaysInMonth = $prevMonthCarbon->daysInMonth;
                $prevWeekNum = $prevDaysInMonth > 28 ? 5 : 4;
                $prevStartDay = ($prevWeekNum - 1) * 7 + 1;
                $prevEndDay = $prevDaysInMonth;

                $prevStart = sprintf('%04d-%02d-%02d', $prevYearNum, $prevMonthNum, $prevStartDay);
                $prevEnd = sprintf('%04d-%02d-%02d', $prevYearNum, $prevMonthNum, $prevEndDay);
                $prevMName = $monthNames[$prevMonthNum] ?? '';
                $comparisonLabel = "vs Minggu {$prevWeekNum} {$prevMName} {$prevYearNum}";
            } else {
                $prevWeekNum = $week - 1;
                $prevStartDay = ($prevWeekNum - 1) * 7 + 1;
                $prevEndDay = $prevWeekNum * 7;

                $prevStart = sprintf('%04d-%02d-%02d', $year, $month, $prevStartDay);
                $prevEnd = sprintf('%04d-%02d-%02d', $year, $month, $prevEndDay);
                $comparisonLabel = "vs Minggu {$prevWeekNum} {$mName} {$year}";
            }

            $prevRows = ConsumerPrice::where('market_id', $marketId)
                ->whereBetween('recorded_date', [$prevStart, $prevEnd])
                ->where('price', '>', 0)
                ->selectRaw('commodity_id, AVG(price) as avg_price')
                ->groupBy('commodity_id')
                ->get();
            foreach ($prevRows as $r) {
                $prevValues[$r->commodity_id] = round((float) $r->avg_price);
            }
        } elseif ($mode === 'monthly') {
            $year = (int) $request->query('year', (int) $latestCarbon->format('Y'));
            $month = (int) $request->query('month', (int) $latestCarbon->format('n'));
            if ($year < 2020 || $year > 2035) {
                $year = (int) $latestCarbon->format('Y');
            }
            if ($month < 1 || $month > 12) {
                $month = (int) $latestCarbon->format('n');
            }

            $monthStart = sprintf('%04d-%02d-01', $year, $month);
            $monthEnd = Carbon::createFromDate($year, $month, 1)->endOfMonth()->format('Y-m-d');
            $refHetDate = $monthEnd;

            $mName = $monthNames[$month] ?? '';
            $periodRibbon = "Rata-rata Harga di {$marketName}";
            $periodLeft = $mName;
            $periodRight = (string) $year;
            $priceLabel = 'Rata-rata Harga';
            $fileSuffix = sprintf('Bulanan_%04d_%02d_%s', $year, $month, $monthShorts[$month] ?? '');

            $monthRows = ConsumerPrice::where('market_id', $marketId)
                ->whereBetween('recorded_date', [$monthStart, $monthEnd])
                ->orderBy('recorded_date')
                ->get();

            $sumByComm = [];
            $cntByComm = [];
            foreach ($monthRows as $r) {
                if ($r->price !== null && (float) $r->price > 0) {
                    $val = (float) $r->price;
                    $sumByComm[$r->commodity_id] = ($sumByComm[$r->commodity_id] ?? 0.0) + $val;
                    $cntByComm[$r->commodity_id] = ($cntByComm[$r->commodity_id] ?? 0) + 1;
                    $trendSeries[$r->commodity_id][] = $val;
                }
            }
            foreach ($sumByComm as $cid => $sum) {
                $currentValues[$cid] = round($sum / max(1, $cntByComm[$cid]));
            }

            // Previous month averages for arrow indicator
            $prevCarbon = Carbon::createFromDate($year, $month, 1)->subMonth();
            $prevMonthName = $monthNames[(int) $prevCarbon->format('n')] ?? '';
            $comparisonLabel = "vs Bulan Lalu ({$prevMonthName} {$prevCarbon->format('Y')})";
            $prevStart = $prevCarbon->copy()->startOfMonth()->format('Y-m-d');
            $prevEnd = $prevCarbon->copy()->endOfMonth()->format('Y-m-d');
            $prevRows = ConsumerPrice::where('market_id', $marketId)
                ->whereBetween('recorded_date', [$prevStart, $prevEnd])
                ->where('price', '>', 0)
                ->selectRaw('commodity_id, AVG(price) as avg_price')
                ->groupBy('commodity_id')
                ->get();
            foreach ($prevRows as $r) {
                $prevValues[$r->commodity_id] = round((float) $r->avg_price);
            }
        } else {
            // yearly
            $year = (int) $request->query('year', (int) $latestCarbon->format('Y'));
            if ($year < 2020 || $year > 2035) {
                $year = (int) $latestCarbon->format('Y');
            }

            $yearStart = sprintf('%04d-01-01', $year);
            $yearEnd = sprintf('%04d-12-31', $year);
            $refHetDate = $yearEnd;

            $periodRibbon = "Rata-rata Harga Tahunan di {$marketName}";
            $periodLeft = 'Tahun';
            $periodRight = (string) $year;
            $priceLabel = 'Rata-rata Harga';
            $fileSuffix = "Tahunan_{$year}";

            $yearRows = ConsumerPrice::where('market_id', $marketId)
                ->whereBetween('recorded_date', [$yearStart, $yearEnd])
                ->where('price', '>', 0)
                ->orderBy('recorded_date')
                ->get();

            $byCommMonth = [];
            foreach ($yearRows as $r) {
                $mNum = (int) Carbon::parse($r->recorded_date)->format('n');
                $byCommMonth[$r->commodity_id][$mNum][] = (float) $r->price;
            }
            foreach ($byCommMonth as $cid => $monthsMap) {
                $mAvgs = [];
                for ($m = 1; $m <= 12; $m++) {
                    if (! empty($monthsMap[$m])) {
                        $mAvg = array_sum($monthsMap[$m]) / count($monthsMap[$m]);
                        $mAvgs[] = $mAvg;
                        $trendSeries[$cid][] = round($mAvg);
                    }
                }
                if (! empty($mAvgs)) {
                    $currentValues[$cid] = round(array_sum($mAvgs) / count($mAvgs));
                }
            }

            // Previous year averages for arrow indicator
            $prevYear = $year - 1;
            $comparisonLabel = "vs Tahun Lalu ({$prevYear})";
            $prevRows = ConsumerPrice::where('market_id', $marketId)
                ->whereBetween('recorded_date', ["{$prevYear}-01-01", "{$prevYear}-12-31"])
                ->where('price', '>', 0)
                ->selectRaw('commodity_id, AVG(price) as avg_price')
                ->groupBy('commodity_id')
                ->get();
            foreach ($prevRows as $r) {
                $prevValues[$r->commodity_id] = round((float) $r->avg_price);
            }
        }

        // Default fallback images map (matches frontend DEFAULT_COMMODITY_IMAGES)
        $defaultImageMap = [
            1 => 'commodities/hKdKadrI97IHeK1n4L8X31wEYTww23NqwRrVFKQt.png',
            2 => 'commodities/fyXYHTyLXfLB3FhAbY7pp9lqpNRu5XQkYW8plzS6.png',
            3 => 'commodities/joOvhuKhA00v8mlaEFWXiKPNE2UQvhdCxdbOGEKr.png',
            4 => 'commodities/ZqZ3uICW5w6RIS4ChEl2kvRKABAT22iKp5R76C5O.png',
            5 => 'commodities/eh7UlONntX7nCBCU7ustQtXAN8OiEsEs4R9R6xJ8.png',
            6 => 'commodities/wu2n8VSdrbNoBRFLyFDi5AUYKG66gOFyA35XoDFT.png',
            7 => 'commodities/pc142xa3e9nxs6rABpaxoTbnzBzfYjXMthfB1QKi.png',
            8 => 'commodities/4CX9z6FQ8zmA67QsIAM78v9ASQqLhOZE0ifCn1z1.png',
            9 => 'commodities/zAIoHA80YBephRFY6G4dj2VKO1Cxl7VS92OC8Q0x.png',
            10 => 'commodities/QkbWiZbX0nVAxzthjZrE0TAY36Es0xqN212MQNJj.png',
            11 => 'commodities/3OOshqbUc5myBwLQGOkN2KzygPHYXISA1NTJDep2.png',
            12 => 'commodities/nnT6yfaXaCA4kD8cwa6d6DlRbBdzyvw7c0VXLgXh.png',
            13 => 'commodities/9fAnVftG5KUTodIur1Rh0zB6v3j74y8fnsdHeQJp.png',
            14 => 'commodities/zdkSinG23HxKG0DsgljwSB3vwKM3Hk7YV2aw1gLa.png',
            15 => 'commodities/4vxUaBOHmzBQyHByhZ7D21vQ89BguzkhHF0QcAYz.png',
            16 => 'commodities/TagggXN8oxImnz6XotC0W3WqpCpf78ErZmdtAaWv.png',
            17 => 'commodities/qhTqbU8YxpSEiBL7DParkSgB6ndrqAEJM2ZlA3wJ.png',
            18 => 'commodities/1GvQzzo05K4QklViHlmqHGirPvrfz3qI9PdP2uwF.png',
            19 => 'commodities/zFiEcm0bw48HLTMmajKrrc4AGHjEJlkNi5pQ2rQ5.png',
            20 => 'commodities/kjqeyogAgRupExoFsm2p4DjDM12dXUJV1RFab53A.png',
            21 => 'commodities/E1KdgmB01XGOdlkUykKzoCtrTIljMcbGrDPmNGFY.png',
            22 => 'commodities/HWcQRUGLDXniB8y5Hwnt5WRvLXCNwyb7OMfnyYnc.png',
            23 => 'commodities/Sl65xf0kXGNBkEZ58N0cCZHVdDhmTCzDvBzvhEBL.png',
            24 => 'commodities/CgV9uTmFUxyGoBiftLAnVrGrZ7ZlZJFcUsfZU7Iy.png',
            25 => 'commodities/toBEb01LaD6AQvlzpDlfirLVYZAegVRZjFHR3GYq.png',
        ];

        $toDataUri = static function (?string $relativePath): ?string {
            if (! $relativePath) {
                return null;
            }
            $clean = ltrim(str_replace(['/storage/', 'storage/'], '', $relativePath), '/');
            $full = storage_path('app/public/'.$clean);
            if (! is_file($full)) {
                return null;
            }
            $ext = strtolower(pathinfo($full, PATHINFO_EXTENSION));
            $mime = match ($ext) {
                'jpg', 'jpeg' => 'image/jpeg',
                'webp' => 'image/webp',
                'gif' => 'image/gif',
                default => 'image/png',
            };

            return "data:{$mime};base64,".base64_encode((string) file_get_contents($full));
        };

        $cards = [];
        $aboveHetList = [];
        $belowHetList = [];
        $priceUpList = [];
        $priceFlatList = [];
        $priceDownList = [];

        foreach ($commodities as $c) {
            $price = $currentValues[$c->id] ?? null;
            $prevPrice = $prevValues[$c->id] ?? null;
            $hetObj = $c->hetAt($refHetDate);
            $het = $hetObj && (float) $hetObj->price > 0 ? round((float) $hetObj->price) : null;

            // Determine pill status & diff against HET/HAP
            $hetDiffNominal = null;
            $hetDiffPct = null;
            if ($het === null) {
                $status = 'no_het';
            } elseif ($price === null || $price <= 0) {
                $status = 'no_het';
            } else {
                $hetDiffNominal = $price - $het;
                $hetDiffPct = round((($price - $het) / $het) * 100, 1);
                if ($price > $het) {
                    $status = $hetDiffPct > 10 ? 'danger' : 'warning';
                    $aboveHetList[] = $c->name.' (+'.number_format($hetDiffPct, 1, ',', '.').'%)';
                } else {
                    $status = 'normal';
                    $belowHetList[] = $c->name;
                }
            }

            // Trend direction arrow vs previous period
            $trendDir = 'flat';
            if ($price !== null && $price > 0 && $prevPrice !== null && $prevPrice > 0) {
                $delta = $price - $prevPrice;
                if ($delta > 0) {
                    $trendDir = 'up';
                    $priceUpList[] = $c->name.' (+Rp '.number_format($delta, 0, ',', '.').')';
                } elseif ($delta < 0) {
                    $trendDir = 'down';
                    $priceDownList[] = $c->name.' (-Rp '.number_format(abs($delta), 0, ',', '.').')';
                } else {
                    $trendDir = 'flat';
                    $priceFlatList[] = $c->name;
                }
            }

            // HET vs HAP label (HET for Beras & Minyakita, HAP for others)
            $lowerName = mb_strtolower($c->name);
            $hetLabelType = (str_contains($lowerName, 'beras') || str_contains($lowerName, 'minyakita')) ? 'HET' : 'HAP';

            $rawImg = $c->image ?: ($defaultImageMap[$c->id] ?? null);
            $imgDataUri = $toDataUri($rawImg);

            $sparklinePoints = $trendSeries[$c->id] ?? ($price ? [$price] : []);
            $strokeColor = match ($status) {
                'danger' => '#dc2626',
                'warning' => '#d97706',
                'normal' => '#15803d',
                default => '#0f766e',
            };
            $sparklineUri = $this->buildBrochureSparklineSvg($sparklinePoints, $strokeColor);

            $cards[] = [
                'id' => $c->id,
                'name' => $c->name,
                'unit' => $c->unit ?: 'Kg',
                'price' => $price,
                'het' => $het,
                'het_label_type' => $hetLabelType,
                'het_diff_nominal' => $hetDiffNominal,
                'het_diff_pct' => $hetDiffPct,
                'status' => $status,
                'trend_dir' => $trendDir,
                'image_uri' => $imgDataUri,
                'sparkline_uri' => $sparklineUri,
            ];
        }

        // Pad to multiple of 5 for clean 5-column table grid
        while (count($cards) % 5 !== 0) {
            $cards[] = null;
        }
        $cardRows = array_chunk($cards, 5);

        $indramayuLogoUri = $toDataUri('indramayu_logo.png');
        $bapanasLogoUri = $toDataUri('bapanas_logo.png');

        $pdf = Pdf::loadView('pdf.harga-konsumen-brochure', [
            'mode' => $mode,
            'marketName' => $marketName,
            'periodRibbon' => $periodRibbon,
            'periodLeft' => $periodLeft,
            'periodRight' => $periodRight,
            'priceLabel' => $priceLabel,
            'comparisonLabel' => $comparisonLabel,
            'aboveHetList' => $aboveHetList,
            'belowHetList' => $belowHetList,
            'priceUpList' => $priceUpList,
            'priceFlatList' => $priceFlatList,
            'priceDownList' => $priceDownList,
            'cardRows' => $cardRows,
            'indramayuLogoUri' => $indramayuLogoUri,
            'bapanasLogoUri' => $bapanasLogoUri,
            'printedAt' => now('Asia/Jakarta')->translatedFormat('d F Y H:i').' WIB',
        ])->setPaper('a4', 'portrait');

        $safeMarketName = preg_replace('/[^A-Za-z0-9_-]/', '_', $marketName);
        $filename = "Brosur_Harga_Pangan_{$fileSuffix}_{$safeMarketName}.pdf";

        return $pdf->stream($filename);
    }

    /**
     * Build a compact SVG mini-sparkline data URI (DomPDF-safe via base64 <img>)
     * with matched aspect ratio so Y-axis tick labels stay razor-sharp.
     */
    private function buildBrochureSparklineSvg(array $points, string $strokeColor = '#15803d'): string
    {
        $w = 136;
        $h = 30;
        $plotLeft = 34;
        $plotRight = 132;
        $plotTop = 4;
        $plotBottom = 26;
        $plotW = $plotRight - $plotLeft;
        $plotH = $plotBottom - $plotTop;

        $valid = [];
        foreach ($points as $p) {
            if (is_numeric($p) && (float) $p > 0) {
                $valid[] = (float) $p;
            }
        }

        if (empty($valid)) {
            $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="'.$w.'" height="'.$h.'" viewBox="0 0 '.$w.' '.$h.'">'
                .'<line x1="'.$plotLeft.'" y1="8" x2="'.$plotRight.'" y2="8" stroke="#e2e8f0" stroke-width="0.6"/>'
                .'<line x1="'.$plotLeft.'" y1="15" x2="'.$plotRight.'" y2="15" stroke="#e2e8f0" stroke-width="0.6"/>'
                .'<line x1="'.$plotLeft.'" y1="22" x2="'.$plotRight.'" y2="22" stroke="#e2e8f0" stroke-width="0.6"/>'
                .'<text x="83" y="17.5" text-anchor="middle" font-family="DejaVu Sans, sans-serif" font-size="6.2" fill="#94a3b8">Belum ada data</text>'
                .'</svg>';

            return 'data:image/svg+xml;base64,'.base64_encode($svg);
        }

        $minVal = min($valid);
        $maxVal = max($valid);
        if ($maxVal - $minVal < 100) {
            $pad = max(500, round($maxVal * 0.08, -2));
            $yMin = max(0, $minVal - $pad);
            $yMax = $maxVal + $pad;
        } else {
            $span = $maxVal - $minVal;
            $yMin = max(0, floor(($minVal - $span * 0.15) / 500) * 500);
            $yMax = ceil(($maxVal + $span * 0.15) / 500) * 500;
        }
        if ($yMax <= $yMin) {
            $yMax = $yMin + 1000;
        }

        // 3 clean horizontal ticks (top, mid, bottom) — crisp & uncluttered
        $gridSvg = '';
        $ticks = 2;
        for ($i = 0; $i <= $ticks; $i++) {
            $ratio = $i / $ticks;
            $yPos = round($plotTop + $ratio * $plotH, 1);
            $valTick = $yMax - $ratio * ($yMax - $yMin);
            $label = number_format(round($valTick / 100) * 100, 0, ',', '.');
            $gridSvg .= '<line x1="'.$plotLeft.'" y1="'.$yPos.'" x2="'.$plotRight.'" y2="'.$yPos.'" stroke="#e2e8f0" stroke-width="0.55" stroke-dasharray="2,1.5"/>';
            $gridSvg .= '<text x="'.($plotLeft - 3).'" y="'.($yPos + 2).'" text-anchor="end" font-family="DejaVu Sans, sans-serif" font-size="5.6" fill="#64748b">'.$label.'</text>';
        }

        // Plot polyline
        $n = count($valid);
        $coords = [];
        for ($i = 0; $i < $n; $i++) {
            $x = $n === 1
                ? $plotLeft + $plotW / 2
                : $plotLeft + ($i / ($n - 1)) * $plotW;
            $norm = ($valid[$i] - $yMin) / ($yMax - $yMin);
            $y = $plotBottom - $norm * $plotH;
            $coords[] = [round($x, 1), round($y, 1)];
        }

        $polyPoints = implode(' ', array_map(fn ($c) => $c[0].','.$c[1], $coords));
        $last = $coords[$n - 1];

        $areaSvg = '';
        if ($n >= 2) {
            $first = $coords[0];
            $areaPoints = $first[0].','.$plotBottom.' '.$polyPoints.' '.$last[0].','.$plotBottom;
            $areaSvg = '<polygon points="'.$areaPoints.'" fill="'.$strokeColor.'" fill-opacity="0.13"/>';
            $lineSvg = '<polyline points="'.$polyPoints.'" fill="none" stroke="'.$strokeColor.'" stroke-width="1.5" stroke-linejoin="round" stroke-linecap="round"/>';
        } else {
            $lineSvg = '<line x1="'.$plotLeft.'" y1="'.$last[1].'" x2="'.$plotRight.'" y2="'.$last[1].'" stroke="'.$strokeColor.'" stroke-width="1.5"/>';
        }

        $dotSvg = '<circle cx="'.$last[0].'" cy="'.$last[1].'" r="2" fill="#ffffff" stroke="'.$strokeColor.'" stroke-width="1.2"/>';

        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="'.$w.'" height="'.$h.'" viewBox="0 0 '.$w.' '.$h.'">'
            .$gridSvg
            .$areaSvg
            .$lineSvg
            .$dotSvg
            .'</svg>';

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }
}
