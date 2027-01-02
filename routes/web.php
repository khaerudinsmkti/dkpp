<?php

use App\Http\Controllers\CommodityController;
use App\Http\Controllers\CommodityHetController;
use App\Http\Controllers\ConsumerPriceController;
use App\Http\Controllers\CppdController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\FoodBalanceCommodityController;
use App\Http\Controllers\FoodBalanceController;
use App\Http\Controllers\FsvaController;
use App\Http\Controllers\GpmController;
use App\Http\Controllers\IkpScoreController;
use App\Http\Controllers\MarketController;
use App\Http\Controllers\PphFoodGroupController;
use App\Http\Controllers\PphScoreController;
use App\Http\Controllers\PphScoreDetailController;
use App\Http\Controllers\ProducerCommodityController;
use App\Http\Controllers\ProducerHapController;
use App\Http\Controllers\ProducerPriceController;
use App\Http\Controllers\RealisasiAnggaranController;
use App\Http\Controllers\SkpgController;
use App\Http\Controllers\SppdDalamKotaController;
use App\Http\Controllers\SppdLuarKotaController;
use App\Http\Controllers\SuratTugasController;
use App\Http\Controllers\UserRoleController;
use App\Models\Commodity;
use App\Models\ConsumerPrice;
use App\Models\Market;
use App\Models\ProducerCommodity;
use App\Models\ProducerPrice;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    return redirect()->route('ikp');
})->name('home');

Route::get('/gpm', [GpmController::class, 'publicIndex'])->name('gpm.public');
Route::get('/gpm/pdf', [GpmController::class, 'downloadPdf'])->name('gpm.pdf');
Route::get('/api/gpm/kecamatan-geojson', [GpmController::class, 'kecamatanGeoJson'])->name('gpm.kecamatan-geojson');

Route::redirect('/register', '/login');

Route::get('/harga-konsumen', function (Request $request) {
    // Hanya tampilkan pasar yang statusnya aktif (is_active = true)
    $markets = Market::where('is_active', true)->orderBy('order')->get();

    $defaultMarketId = $markets->first()?->id ?? 1;
    $selectedMarketId = (int) $request->query('market_id', $defaultMarketId);
    $selectedMarket = $markets->firstWhere('id', $selectedMarketId) ?? $markets->first();
    $marketId = $selectedMarket?->id ?? $defaultMarketId;

    // Available recorded dates in DB
    $maxRecordedDate = ConsumerPrice::where('market_id', $marketId)->max('recorded_date')
        ?? ConsumerPrice::max('recorded_date')
        ?? now()->format('Y-m-d');
    $minRecordedDate = ConsumerPrice::where('market_id', $marketId)->min('recorded_date')
        ?? ConsumerPrice::min('recorded_date')
        ?? '2026-01-01';

    $todayStr = now()->format('Y-m-d');
    $hasTodayData = ConsumerPrice::where('market_id', $marketId)->where('recorded_date', $todayStr)->exists();

    $requestedDate = $request->query('date');
    if (! is_string($requestedDate) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $requestedDate)) {
        $requestedDate = null;
    }

    if ($requestedDate) {
        $hasDataOnRequested = ConsumerPrice::where('market_id', $marketId)->where('recorded_date', $requestedDate)->exists();
        if ($hasDataOnRequested) {
            $effectiveDate = $requestedDate;
            $isFallback = false;
        } else {
            $latestBefore = ConsumerPrice::where('market_id', $marketId)->where('recorded_date', '<=', $requestedDate)->max('recorded_date');
            $effectiveDate = $latestBefore ?? $maxRecordedDate;
            $isFallback = true;
        }
    } else {
        $effectiveDate = $hasTodayData ? $todayStr : $maxRecordedDate;
        $isFallback = ! $hasTodayData;
    }

    // Previous date before effectiveDate for this market to calculate yesterday change
    $prevDate = ConsumerPrice::where('market_id', $marketId)
        ->where('recorded_date', '<', $effectiveDate)
        ->max('recorded_date');

    if (! $prevDate) {
        $prevDate = Carbon::parse($effectiveDate)->subDay()->format('Y-m-d');
    }

    $commodities = Commodity::with(['hets'])->where('is_active', true)->orderBy('order')->get();

    // Query prices for effective date and market
    $currentPrices = ConsumerPrice::where('market_id', $marketId)
        ->where('recorded_date', $effectiveDate)
        ->get()
        ->keyBy('commodity_id');

    // Query prices for previous date and market
    $prevPrices = ConsumerPrice::where('market_id', $marketId)
        ->where('recorded_date', $prevDate)
        ->get()
        ->keyBy('commodity_id');

    $consumerCommodities = $commodities->map(function ($c) use ($currentPrices, $prevPrices, $effectiveDate) {
        $priceRecord = $currentPrices->get($c->id);
        $prevPriceRecord = $prevPrices->get($c->id);
        $applicableHet = $c->hetAt($effectiveDate);

        // Satu paket semua komoditi pada tanggal yang sama: jika tidak tercatat atau null, tetap tampilkan 0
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
    });

    return Inertia::render('harga-konsumen', [
        'consumerCommodities' => $consumerCommodities,
        'markets' => $markets->map(fn ($m) => [
            'id' => $m->id,
            'name' => $m->name,
            'location' => $m->location,
        ]),
        'selectedMarketId' => $marketId,
        'selectedMarketName' => $selectedMarket?->name ?? 'Pasar Daerah Indramayu',
        'selectedDate' => $effectiveDate,
        'latestDate' => $maxRecordedDate,
        'requestedDate' => $requestedDate ?? ($hasTodayData ? $todayStr : null),
        'isFallback' => $isFallback,
        'hasTodayData' => $hasTodayData,
        'prevDate' => $prevDate,
        'minDate' => $minRecordedDate,
        'maxDate' => now()->format('Y-m-d'),
    ]);
})->name('harga-konsumen');

Route::get('/tv', function (Request $request) {
    // TV Lobby Display - Tidak ditampilkan pada mega menu
    $markets = Market::where('is_active', true)->orderBy('order')->get();
    $selectedMarket = $markets->first();
    $marketId = $selectedMarket?->id ?? 1;

    $maxRecordedDate = ConsumerPrice::where('market_id', $marketId)->max('recorded_date')
        ?? ConsumerPrice::max('recorded_date')
        ?? now()->format('Y-m-d');

    $effectiveDate = $maxRecordedDate;

    $prevDate = ConsumerPrice::where('market_id', $marketId)
        ->where('recorded_date', '<', $effectiveDate)
        ->max('recorded_date');

    if (! $prevDate) {
        $prevDate = Carbon::parse($effectiveDate)->subDay()->format('Y-m-d');
    }

    $commodities = Commodity::with(['hets'])->where('is_active', true)->orderBy('order')->get();

    $currentPrices = ConsumerPrice::where('market_id', $marketId)
        ->where('recorded_date', $effectiveDate)
        ->get()
        ->keyBy('commodity_id');

    $prevPrices = ConsumerPrice::where('market_id', $marketId)
        ->where('recorded_date', $prevDate)
        ->get()
        ->keyBy('commodity_id');

    $consumerCommodities = $commodities->map(function ($c) use ($currentPrices, $prevPrices, $effectiveDate) {
        $priceRecord = $currentPrices->get($c->id);
        $prevPriceRecord = $prevPrices->get($c->id);
        $applicableHet = $c->hetAt($effectiveDate);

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
    });

    return Inertia::render('tv', [
        'consumerCommodities' => $consumerCommodities,
        'marketName' => $selectedMarket?->name ?? 'Pasar Daerah Indramayu',
        'effectiveDate' => $effectiveDate,
    ]);
})->name('tv');

Route::get('/silinda', [\App\Http\Controllers\SilindaPublicController::class, 'index'])->name('silinda.public');
Route::get('/distribusi-pangan', [\App\Http\Controllers\FoodDistributionPublicController::class, 'index'])->name('distribusi-pangan.public');

Route::get('/harga-produsen', function (Request $request) {
    $maxRecordedDate = ProducerPrice::max('recorded_date') ?? now()->format('Y-m-d');
    $minRecordedDate = ProducerPrice::min('recorded_date') ?? '2026-01-01';

    $todayStr = now()->format('Y-m-d');
    $hasTodayData = ProducerPrice::where('recorded_date', $todayStr)->exists();

    $requestedDate = $request->query('date');
    if (! is_string($requestedDate) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $requestedDate)) {
        $requestedDate = null;
    }

    if ($requestedDate) {
        $currentRecord = ProducerPrice::where('recorded_date', $requestedDate)->first();
        if ($currentRecord) {
            $effectiveDate = $requestedDate;
            $isFallback = false;
        } else {
            $currentRecord = ProducerPrice::where('recorded_date', '<=', $requestedDate)->orderByDesc('recorded_date')->first()
                ?? ProducerPrice::orderByDesc('recorded_date')->first();
            $effectiveDate = $currentRecord ? Carbon::parse($currentRecord->recorded_date)->format('Y-m-d') : $maxRecordedDate;
            $isFallback = true;
        }
    } else {
        if ($hasTodayData) {
            $effectiveDate = $todayStr;
            $currentRecord = ProducerPrice::where('recorded_date', $todayStr)->first();
            $isFallback = false;
        } else {
            $effectiveDate = $maxRecordedDate;
            $currentRecord = ProducerPrice::where('recorded_date', $maxRecordedDate)->first()
                ?? ProducerPrice::orderByDesc('recorded_date')->first();
            $isFallback = true;
        }
    }

    $prevDate = $currentRecord
        ? ProducerPrice::where('recorded_date', '<', $effectiveDate)->max('recorded_date')
        : null;
    $prevRecord = $prevDate ? ProducerPrice::where('recorded_date', $prevDate)->first() : null;

    $dbCommodities = ProducerCommodity::where('is_active', true)
        ->with(['haps' => fn ($q) => $q->where('effective_date', '<=', $effectiveDate)->orderByDesc('effective_date')->orderByDesc('id')])
        ->orderBy('order')
        ->get();

    if ($dbCommodities->isNotEmpty()) {
        $commoditiesConfig = $dbCommodities->map(function ($c) use ($effectiveDate) {
            $hap = $c->hapAt($effectiveDate);

            return [
                'id' => $c->id,
                'key' => $c->key,
                'name' => $c->name,
                'short_name' => $c->name,
                'category' => $c->category,
                'unit' => $c->unit,
                'order' => $c->order,
                'hap' => $hap ? (float) $hap->price : 0,
                'hap_label' => $hap?->source_regulation ?? 'HAP Bapanas',
                'description' => $c->description ?? '',
                'image' => $c->image_url,
                'image_url' => $c->image_url,
            ];
        })->toArray();
    } else {
        $commoditiesConfig = [];
    }

    $producerCommodities = array_map(function ($cfg) use ($currentRecord, $prevRecord): array {
        $key = $cfg['key'];
        // Satu paket semua komoditi pada tanggal yang sama: jika tidak tercatat atau null, tetap tampilkan 0
        $currentPrice = $currentRecord && $currentRecord->{$key} !== null ? (float) $currentRecord->{$key} : 0;
        $prevPrice = $prevRecord && $prevRecord->{$key} !== null ? (float) $prevRecord->{$key} : 0;
        $hapPrice = (float) $cfg['hap'];

        $diffHap = null;
        $diffHapPercentage = null;
        $status = 'not_recorded';

        if ($currentPrice > 0) {
            $diffHap = round($currentPrice - $hapPrice, 2);
            $diffHapPercentage = $hapPrice > 0 ? round(($diffHap / $hapPrice) * 100, 2) : 0;
            if ($diffHap > 0) {
                $status = 'above';
            } elseif ($diffHap < 0) {
                $status = 'below';
            } else {
                $status = 'equal';
            }
        }

        $diffYesterday = null;
        $diffYesterdayPercentage = null;
        $changeType = 'stable';

        if ($currentPrice > 0 && $prevPrice > 0) {
            $diffYesterday = round($currentPrice - $prevPrice, 2);
            $diffYesterdayPercentage = $prevPrice > 0 ? round(($diffYesterday / $prevPrice) * 100, 2) : 0;
            if ($diffYesterday > 0) {
                $changeType = 'up';
            } elseif ($diffYesterday < 0) {
                $changeType = 'down';
            } else {
                $changeType = 'stable';
            }
        }

        return [
            'id' => (int) ($cfg['id'] ?? $cfg['order']),
            'key' => $key,
            'name' => $cfg['name'],
            'short_name' => $cfg['short_name'],
            'category' => $cfg['category'],
            'unit' => $cfg['unit'],
            'order' => $cfg['order'],
            'hap' => $hapPrice,
            'hap_label' => $cfg['hap_label'],
            'description' => $cfg['description'],
            'image' => $cfg['image'] ?? null,
            'image_url' => $cfg['image_url'] ?? null,
            'today_price' => $currentPrice,
            'yesterday_price' => $prevPrice,
            'diff_hap' => $diffHap,
            'diff_hap_percentage' => $diffHapPercentage,
            'status' => $status,
            'diff_yesterday' => $diffYesterday,
            'diff_yesterday_percentage' => $diffYesterdayPercentage,
            'change_type' => $changeType,
        ];
    }, $commoditiesConfig);

    return Inertia::render('harga-produsen', [
        'marketName' => 'Kabupaten Indramayu',
        'selectedDate' => $effectiveDate,
        'latestDate' => $maxRecordedDate,
        'requestedDate' => $requestedDate ?? ($hasTodayData ? $todayStr : null),
        'isFallback' => $isFallback,
        'hasTodayData' => $hasTodayData,
        'prevDate' => $prevDate,
        'minDate' => $minRecordedDate,
        'maxDate' => now()->format('Y-m-d'),
        'commodities' => $producerCommodities,
    ]);
})->name('harga-produsen');

Route::get('/api/public-chart-data', [ConsumerPriceController::class, 'chartData'])->name('public.chart-data');
Route::get('/api/public-history-data', [ConsumerPriceController::class, 'historyData'])->name('public.history-data');
Route::get('/api/public-history-excel', [ConsumerPriceController::class, 'historyExcel'])->name('public.history-excel');
Route::get('/api/public-history-pdf', [ConsumerPriceController::class, 'historyPdf'])->name('public.history-pdf');
Route::get('/api/public-monthly-history-data', [ConsumerPriceController::class, 'monthlyHistoryData'])->name('public.monthly-history-data');
Route::get('/api/public-monthly-history-excel', [ConsumerPriceController::class, 'monthlyHistoryExcel'])->name('public.monthly-history-excel');
Route::get('/api/public-monthly-history-pdf', [ConsumerPriceController::class, 'monthlyHistoryPdf'])->name('public.monthly-history-pdf');
Route::get('/api/public-brochure-pdf', [ConsumerPriceController::class, 'brochurePdf'])->name('public.brochure-pdf');

Route::get('/api/silinda-chart-data', [\App\Http\Controllers\SilindaPublicController::class, 'chartData'])->name('public.silinda-chart-data');
Route::get('/api/silinda-history-data', [\App\Http\Controllers\SilindaPublicController::class, 'historyData'])->name('public.silinda-history-data');
Route::get('/api/silinda-history-excel', [\App\Http\Controllers\SilindaPublicController::class, 'historyExcel'])->name('public.silinda-history-excel');
Route::get('/api/silinda-monthly-history-data', [\App\Http\Controllers\SilindaPublicController::class, 'monthlyHistoryData'])->name('public.silinda-monthly-history-data');
Route::get('/api/silinda-monthly-history-excel', [\App\Http\Controllers\SilindaPublicController::class, 'monthlyHistoryExcel'])->name('public.silinda-monthly-history-excel');
Route::get('/api/silinda-push/commodities', [\App\Http\Controllers\SilindaPublicController::class, 'pushCommodities'])->name('public.silinda-push.commodities');
Route::post('/api/silinda-push', [\App\Http\Controllers\SilindaPublicController::class, 'pushFromRemote'])->name('public.silinda-push');

Route::get('/api/public-producer-chart-data', [ProducerPriceController::class, 'chartData'])->name('public.producer-chart-data');
Route::get('/api/public-producer-history-data', [ProducerPriceController::class, 'historyData'])->name('public.producer-history-data');
Route::get('/api/public-producer-history-excel', [ProducerPriceController::class, 'historyExcel'])->name('public.producer-history-excel');
Route::get('/api/public-producer-monthly-history-data', [ProducerPriceController::class, 'monthlyHistoryData'])->name('public.producer-monthly-history-data');
Route::get('/api/public-producer-monthly-history-excel', [ProducerPriceController::class, 'monthlyHistoryExcel'])->name('public.producer-monthly-history-excel');

Route::get('/neraca-pangan', [FoodBalanceController::class, 'publicIndex'])->name('neraca-pangan');

Route::get('/pph', [PphScoreController::class, 'publicIndex'])->name('pph');
Route::redirect('/skor-pph', '/pph');

Route::get('/ikp', [IkpScoreController::class, 'publicIndex'])->name('ikp');

// Modul Publik SKPG (Sistem Peringatan Dini Kerawanan Pangan dan Gizi)
Route::get('/skpg', [SkpgController::class, 'publicIndex'])->name('skpg');
Route::get('/api/skpg/geojson', [SkpgController::class, 'geojson'])->name('skpg.geojson');
Route::get('/skpg/calendar-pdf', [SkpgController::class, 'calendarPdf'])->name('skpg.calendar-pdf');

// Modul Publik FSVA (Peta Ketahanan dan Kerentanan Pangan / Food Security and Vulnerability Atlas)
Route::get('/fsva', [FsvaController::class, 'publicIndex'])->name('fsva');
Route::get('/api/fsva/geojson', [FsvaController::class, 'geojson'])->name('fsva.geojson');
Route::get('/fsva/export', [FsvaController::class, 'exportExcel'])->name('fsva.public-export');
Route::get('/fsva/map-pdf', [FsvaController::class, 'previewMapPdf'])->name('fsva.map-pdf');

Route::get('/cppd', [CppdController::class, 'publicIndex'])->name('cppd');
Route::get('/cppd/export-excel', [CppdController::class, 'exportExcel'])->name('cppd.export-excel');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    // Modul FSVA (Peta Ketahanan dan Kerentanan Pangan / Food Security and Vulnerability Atlas)
    Route::get('/fsva-admin', [FsvaController::class, 'index'])->name('fsva.index');
    Route::get('/fsva-admin/template', [FsvaController::class, 'downloadTemplate'])->name('fsva.template');
    Route::get('/fsva-admin/export', [FsvaController::class, 'exportExcel'])->name('fsva.export');
    Route::post('/fsva-admin/import', [FsvaController::class, 'import'])->name('fsva.import');
    Route::post('/fsva-admin', [FsvaController::class, 'store'])->name('fsva.store');
    Route::post('/fsva-admin/bulk', [FsvaController::class, 'bulkStore'])->name('fsva.bulk-store');
    Route::put('/fsva-admin/{fsva}', [FsvaController::class, 'update'])->name('fsva.update');
    Route::delete('/fsva-admin/{fsva}', [FsvaController::class, 'destroy'])->name('fsva.destroy');

    // Modul CPPD (Cadangan Pangan Pemerintah Daerah)
    Route::get('/cppd-admin', [CppdController::class, 'index'])->name('cppd.index');
    Route::post('/cppd-admin', [CppdController::class, 'store'])->name('cppd.store');
    Route::put('/cppd-admin/{cppd}', [CppdController::class, 'update'])->name('cppd.update');
    Route::delete('/cppd-admin/{cppd}', [CppdController::class, 'destroy'])->name('cppd.destroy');
    Route::post('/cppd-admin/initial-stock', [CppdController::class, 'setInitialStock'])->name('cppd.initial-stock');

    // Modul SKPG (Sistem Peringatan Dini Kerawanan Pangan dan Gizi)
    Route::get('/skpg-admin', [SkpgController::class, 'index'])->name('skpg.index');
    Route::get('/skpg-admin/template', [SkpgController::class, 'downloadTemplate'])->name('skpg.template');
    Route::get('/skpg-admin/export', [SkpgController::class, 'exportExcel'])->name('skpg.export');
    Route::post('/skpg-admin/import', [SkpgController::class, 'import'])->name('skpg.import');
    Route::post('/skpg-admin', [SkpgController::class, 'store'])->name('skpg.store');
    Route::post('/skpg-admin/bulk', [SkpgController::class, 'bulkStore'])->name('skpg.bulk-store');
    Route::put('/skpg-admin/{skpg}', [SkpgController::class, 'update'])->name('skpg.update');
    Route::delete('/skpg-admin/{skpg}', [SkpgController::class, 'destroy'])->name('skpg.destroy');

    // Modul IKP (Indeks Ketahanan Pangan)
    Route::get('/ikp-scores', [IkpScoreController::class, 'index'])->name('ikp-scores.index');
    Route::post('/ikp-scores', [IkpScoreController::class, 'store'])->name('ikp-scores.store');
    Route::put('/ikp-scores/{ikpScore}', [IkpScoreController::class, 'update'])->name('ikp-scores.update');
    Route::delete('/ikp-scores/{ikpScore}', [IkpScoreController::class, 'destroy'])->name('ikp-scores.destroy');

    // Modul Neraca Pangan Bulanan
    Route::get('/food-balances', [FoodBalanceController::class, 'index'])->name('food-balances.index');
    Route::get('/food-balances/template', [FoodBalanceController::class, 'downloadTemplate'])->name('food-balances.template');
    Route::get('/food-balances/export', [FoodBalanceController::class, 'exportExcel'])->name('food-balances.export');
    Route::post('/food-balances/import', [FoodBalanceController::class, 'import'])->name('food-balances.import');
    Route::post('/food-balances', [FoodBalanceController::class, 'store'])->name('food-balances.store');
    Route::post('/food-balances/bulk', [FoodBalanceController::class, 'bulkStore'])->name('food-balances.bulk-store');
    Route::delete('/food-balances/{foodBalance}', [FoodBalanceController::class, 'destroy'])->name('food-balances.destroy');

    // Modul Kelola Komoditas Neraca Pangan
    Route::get('/food-balance-commodities', [FoodBalanceCommodityController::class, 'index'])->name('food-balance-commodities.index');
    Route::post('/food-balance-commodities', [FoodBalanceCommodityController::class, 'store'])->name('food-balance-commodities.store');
    Route::put('/food-balance-commodities/{foodBalanceCommodity}', [FoodBalanceCommodityController::class, 'update'])->name('food-balance-commodities.update');
    Route::post('/food-balance-commodities/{foodBalanceCommodity}/toggle', [FoodBalanceCommodityController::class, 'toggleStatus'])->name('food-balance-commodities.toggle');
    Route::delete('/food-balance-commodities/{foodBalanceCommodity}', [FoodBalanceCommodityController::class, 'destroy'])->name('food-balance-commodities.destroy');

    // Modul Kelola Pasar
    Route::get('/markets', [MarketController::class, 'index'])->name('markets.index');
    Route::post('/markets', [MarketController::class, 'store'])->name('markets.store');
    Route::put('/markets/{market}', [MarketController::class, 'update'])->name('markets.update');
    Route::post('/markets/{market}/toggle', [MarketController::class, 'toggleStatus'])->name('markets.toggle');
    Route::delete('/markets/{market}', [MarketController::class, 'destroy'])->name('markets.destroy');

    // Modul Kelola Komoditas
    Route::get('/commodities', [CommodityController::class, 'index'])->name('commodities.index');
    Route::post('/commodities', [CommodityController::class, 'store'])->name('commodities.store');
    Route::put('/commodities/{commodity}', [CommodityController::class, 'update'])->name('commodities.update');
    Route::delete('/commodities/{commodity}', [CommodityController::class, 'destroy'])->name('commodities.destroy');

    // Modul Harga Konsumen
    Route::get('/consumer-prices', [ConsumerPriceController::class, 'index'])->name('consumer-prices.index');
    Route::get('/consumer-prices/template', [ConsumerPriceController::class, 'downloadTemplate'])->name('consumer-prices.template');
    Route::post('/consumer-prices/import', [ConsumerPriceController::class, 'import'])->name('consumer-prices.import');
    Route::post('/consumer-prices', [ConsumerPriceController::class, 'store'])->name('consumer-prices.store');
    Route::post('/consumer-prices/bulk', [ConsumerPriceController::class, 'bulkStore'])->name('consumer-prices.bulk-store');
    Route::delete('/consumer-prices/{consumerPrice}', [ConsumerPriceController::class, 'destroy'])->name('consumer-prices.destroy');

    // Modul Harga Produsen
    Route::get('/producer-prices', [ProducerPriceController::class, 'index'])->name('producer-prices.index');
    Route::get('/producer-prices/template', [ProducerPriceController::class, 'downloadTemplate'])->name('producer-prices.template');
    Route::post('/producer-prices/import', [ProducerPriceController::class, 'import'])->name('producer-prices.import');
    Route::post('/producer-prices', [ProducerPriceController::class, 'store'])->name('producer-prices.store');
    Route::post('/producer-prices/bulk', [ProducerPriceController::class, 'bulkStore'])->name('producer-prices.bulk-store');
    Route::post('/producer-prices/bapanas-sync', [ProducerPriceController::class, 'syncBapanas'])->name('producer-prices.bapanas-sync');
    Route::post('/producer-prices/bapanas-schedule', [ProducerPriceController::class, 'saveBapanasSchedule'])->name('producer-prices.bapanas-schedule');
    Route::post('/producer-prices/bapanas-token', [ProducerPriceController::class, 'saveBapanasToken'])->name('producer-prices.bapanas-token');
    Route::delete('/producer-prices/{producerPrice}', [ProducerPriceController::class, 'destroy'])->name('producer-prices.destroy');

    // Modul Pengelolaan HET Komoditas (Dinamis)
    Route::get('/hets', [CommodityHetController::class, 'index'])->name('hets.index');
    Route::post('/hets', [CommodityHetController::class, 'store'])->name('hets.store');
    Route::put('/hets/{het}', [CommodityHetController::class, 'update'])->name('hets.update');
    Route::delete('/hets/{het}', [CommodityHetController::class, 'destroy'])->name('hets.destroy');

    // Modul Kelola Komoditas Produsen
    Route::get('/producer-commodities', [ProducerCommodityController::class, 'index'])->name('producer-commodities.index');
    Route::post('/producer-commodities', [ProducerCommodityController::class, 'store'])->name('producer-commodities.store');
    Route::put('/producer-commodities/{producerCommodity}', [ProducerCommodityController::class, 'update'])->name('producer-commodities.update');
    Route::post('/producer-commodities/{producerCommodity}/photo', [ProducerCommodityController::class, 'updatePhoto'])->name('producer-commodities.photo');
    Route::delete('/producer-commodities/{producerCommodity}', [ProducerCommodityController::class, 'destroy'])->name('producer-commodities.destroy');

    // Modul Pengelolaan HAP Produsen (Dinamis)
    Route::get('/producer-haps', [ProducerHapController::class, 'index'])->name('producer-haps.index');
    Route::post('/producer-haps', [ProducerHapController::class, 'store'])->name('producer-haps.store');
    Route::put('/producer-haps/{hap}', [ProducerHapController::class, 'update'])->name('producer-haps.update');
    Route::delete('/producer-haps/{hap}', [ProducerHapController::class, 'destroy'])->name('producer-haps.destroy');

    // Modul Skor PPH
    Route::get('/pph-scores', [PphScoreController::class, 'index'])->name('pph-scores.index');
    Route::post('/pph-scores', [PphScoreController::class, 'store'])->name('pph-scores.store');
    Route::put('/pph-scores/{pphScore}', [PphScoreController::class, 'update'])->name('pph-scores.update');
    Route::post('/pph-scores/{pphScore}/recalculate', [PphScoreController::class, 'recalculate'])->name('pph-scores.recalculate');
    Route::delete('/pph-scores/{pphScore}', [PphScoreController::class, 'destroy'])->name('pph-scores.destroy');

    // Modul Detail Skor PPH
    Route::get('/pph-score-details', [PphScoreDetailController::class, 'index'])->name('pph-score-details.index');
    Route::post('/pph-score-details', [PphScoreDetailController::class, 'store'])->name('pph-score-details.store');
    Route::post('/pph-score-details/bulk', [PphScoreDetailController::class, 'bulkStore'])->name('pph-score-details.bulk-store');
    Route::put('/pph-score-details/{pphScoreDetail}', [PphScoreDetailController::class, 'update'])->name('pph-score-details.update');
    Route::delete('/pph-score-details/{pphScoreDetail}', [PphScoreDetailController::class, 'destroy'])->name('pph-score-details.destroy');

    // Modul Kelola Kelompok Bahan Pangan PPH (Dinamis)
    Route::get('/pph-food-groups', [PphFoodGroupController::class, 'index'])->name('pph-food-groups.index');
    Route::post('/pph-food-groups', [PphFoodGroupController::class, 'store'])->name('pph-food-groups.store');
    Route::put('/pph-food-groups/{pphFoodGroup}', [PphFoodGroupController::class, 'update'])->name('pph-food-groups.update');
    Route::post('/pph-food-groups/{pphFoodGroup}/toggle', [PphFoodGroupController::class, 'toggleStatus'])->name('pph-food-groups.toggle');
    Route::delete('/pph-food-groups/{pphFoodGroup}', [PphFoodGroupController::class, 'destroy'])->name('pph-food-groups.destroy');

    // Modul Kelola User, Role & Matriks Hak Akses
    Route::get('/users-roles', [UserRoleController::class, 'index'])->name('users-roles.index');
    Route::post('/users-roles/users', [UserRoleController::class, 'storeUser'])->name('users-roles.users.store');
    Route::put('/users-roles/users/{user}', [UserRoleController::class, 'updateUser'])->name('users-roles.users.update');
    Route::post('/users-roles/users/{user}/toggle', [UserRoleController::class, 'toggleUserStatus'])->name('users-roles.users.toggle');
    Route::delete('/users-roles/users/{user}', [UserRoleController::class, 'destroyUser'])->name('users-roles.users.destroy');

    Route::post('/users-roles/roles', [UserRoleController::class, 'storeRole'])->name('users-roles.roles.store');
    Route::put('/users-roles/roles/{role}', [UserRoleController::class, 'updateRole'])->name('users-roles.roles.update');
    Route::put('/users-roles/roles/{role}/matrix', [UserRoleController::class, 'updateMatrix'])->name('users-roles.roles.matrix');
    Route::delete('/users-roles/roles/{role}', [UserRoleController::class, 'destroyRole'])->name('users-roles.roles.destroy');

    // Modul Realisasi Anggaran per Sub Kegiatan (Dipisah: Anggaran Murni & Anggaran Perubahan)
    Route::get('/realisasi-anggaran', [RealisasiAnggaranController::class, 'index'])->name('realisasi-anggaran.index');
    Route::get('/realisasi-anggaran/murni', [RealisasiAnggaranController::class, 'index'])->defaults('jenis', 'murni')->name('realisasi-anggaran.murni');
    Route::get('/realisasi-anggaran/perubahan', [RealisasiAnggaranController::class, 'index'])->defaults('jenis', 'perubahan')->name('realisasi-anggaran.perubahan');
    Route::post('/realisasi-anggaran/copy-murni-to-perubahan', [RealisasiAnggaranController::class, 'copyMurniToPerubahan'])->name('realisasi-anggaran.copy-murni-to-perubahan');
    Route::post('/realisasi-anggaran/toggle-lock', [RealisasiAnggaranController::class, 'toggleMurniLock'])->name('realisasi-anggaran.toggle-lock');
    Route::post('/realisasi-anggaran/parse-rka', [RealisasiAnggaranController::class, 'parseRkaPdf'])->name('realisasi-anggaran.parse-rka');
    Route::post('/realisasi-anggaran/sub-kegiatan', [RealisasiAnggaranController::class, 'storeSubKegiatan'])->name('realisasi-anggaran.sub-kegiatan.store');
    Route::post('/realisasi-anggaran/sub-kegiatan/{subKegiatan}', [RealisasiAnggaranController::class, 'updateSubKegiatan'])->name('realisasi-anggaran.sub-kegiatan.update');
    Route::post('/realisasi-anggaran/sub-kegiatan/{subKegiatan}/keterangan', [RealisasiAnggaranController::class, 'updateKeterangan'])->name('realisasi-anggaran.sub-kegiatan.keterangan');
    Route::post('/realisasi-anggaran/sub-kegiatan/{subKegiatan}/akb', [RealisasiAnggaranController::class, 'saveAkb'])->name('realisasi-anggaran.akb.save');
    Route::post('/realisasi-anggaran/sub-kegiatan/{subKegiatan}/matrix', [RealisasiAnggaranController::class, 'saveMatrix'])->name('realisasi-anggaran.matrix.save');
    Route::post('/realisasi-anggaran/pergeseran/manual', [RealisasiAnggaranController::class, 'storePergeseranManual'])->name('realisasi-anggaran.pergeseran.manual');
    Route::post('/realisasi-anggaran/pergeseran/pdf', [RealisasiAnggaranController::class, 'storePergeseranPdf'])->name('realisasi-anggaran.pergeseran.pdf');
    Route::delete('/realisasi-anggaran/pergeseran/{pergeseran}', [RealisasiAnggaranController::class, 'destroyPergeseran'])->name('realisasi-anggaran.pergeseran.destroy');
    Route::delete('/realisasi-anggaran/sub-kegiatan/{subKegiatan}', [RealisasiAnggaranController::class, 'destroySubKegiatan'])->name('realisasi-anggaran.sub-kegiatan.destroy');
    Route::get('/realisasi-anggaran/sub-kegiatan/{subKegiatan}/pdf', [RealisasiAnggaranController::class, 'downloadPdf'])->name('realisasi-anggaran.pdf');
    Route::get('/realisasi-anggaran/sub-kegiatan/{subKegiatan}/akb-pdf', [RealisasiAnggaranController::class, 'downloadAkbPdf'])->name('realisasi-anggaran.akb-pdf');
    Route::get('/realisasi-anggaran/kode-rekening/pdf', [RealisasiAnggaranController::class, 'downloadKodeRekeningPdf'])->name('realisasi-anggaran.kode-rekening.pdf');
    Route::get('/realisasi-anggaran/program-kegiatan/pdf', [RealisasiAnggaranController::class, 'downloadProgramKegiatanPdf'])->name('realisasi-anggaran.program-kegiatan.pdf');

    // Modul Surat Tugas Mandiri (SPPD)
    Route::get('/surat-tugas', [SuratTugasController::class, 'index'])->name('surat-tugas.index');
    Route::post('/surat-tugas', [SuratTugasController::class, 'store'])->name('surat-tugas.store');
    Route::post('/surat-tugas/{suratTugas}', [SuratTugasController::class, 'update'])->name('surat-tugas.update');
    Route::delete('/surat-tugas/{suratTugas}', [SuratTugasController::class, 'destroy'])->name('surat-tugas.destroy');
    Route::get('/surat-tugas/{suratTugas}/pdf', [SuratTugasController::class, 'downloadPdf'])->name('surat-tugas.pdf');

    // Modul SPPD Dalam Kota & 7 Master Data Perjalanan Dinas
    Route::get('/sppd-dalam-kota', [SppdDalamKotaController::class, 'index'])->name('sppd-dalam-kota.index');
    Route::post('/sppd-dalam-kota/sppd', [SppdDalamKotaController::class, 'storeSppd'])->name('sppd-dalam-kota.sppd.store');
    Route::post('/sppd-dalam-kota/batches/merge', [SppdDalamKotaController::class, 'mergeBatches'])->name('sppd-dalam-kota.batches.merge');
    Route::get('/sppd-dalam-kota/batch/{batchCode}/pdf', [SppdDalamKotaController::class, 'downloadBatchPdf'])->name('sppd-dalam-kota.batch.pdf');
    Route::get('/sppd-dalam-kota/batch/{batchCode}/sptjb-pdf', [SppdDalamKotaController::class, 'downloadBatchSptjbPdf'])->name('sppd-dalam-kota.batch.sptjb-pdf');
    Route::get('/sppd-dalam-kota/batch/{batchCode}/c2-pdf', [SppdDalamKotaController::class, 'downloadBatchC2Pdf'])->name('sppd-dalam-kota.batch.c2-pdf');
    Route::get('/sppd-dalam-kota/batch/{batchCode}/rincian-pdf', [SppdDalamKotaController::class, 'downloadBatchRincianPdf'])->name('sppd-dalam-kota.batch.rincian-pdf');
    Route::get('/sppd-dalam-kota/batch/{batchCode}/kwitansi-pdf', [SppdDalamKotaController::class, 'downloadBatchKwitansiPdf'])->name('sppd-dalam-kota.batch.kwitansi-pdf');
    Route::get('/sppd-dalam-kota/batch/{batchCode}/kwitansi-2-pdf', [SppdDalamKotaController::class, 'downloadBatchKwitansi2Pdf'])->name('sppd-dalam-kota.batch.kwitansi-2-pdf');
    Route::get('/sppd-dalam-kota/batch/{batchCode}/sppd-pdf', [SppdDalamKotaController::class, 'downloadBatchSppdPdf'])->name('sppd-dalam-kota.batch.sppd-pdf');
    Route::get('/sppd-dalam-kota/batch/{batchCode}/rekap-pdf', [SppdDalamKotaController::class, 'downloadBatchRekapPdf'])->name('sppd-dalam-kota.batch.rekap-pdf');
    Route::get('/sppd-dalam-kota/batch/{batchCode}/lhpd-pdf', [SppdDalamKotaController::class, 'downloadBatchLhpdPdf'])->name('sppd-dalam-kota.batch.lhpd-pdf');
    Route::delete('/sppd-dalam-kota/batch/{batchCode}', [SppdDalamKotaController::class, 'destroyBatch'])->name('sppd-dalam-kota.batch.destroy');
    Route::put('/sppd-dalam-kota/sppd/{sppd}', [SppdDalamKotaController::class, 'updateSppd'])->name('sppd-dalam-kota.sppd.update');
    Route::put('/sppd-dalam-kota/sppd/{sppd}/lhpd', [SppdDalamKotaController::class, 'updateLhpd'])->name('sppd-dalam-kota.sppd.lhpd.update');
    Route::delete('/sppd-dalam-kota/sppd/{sppd}', [SppdDalamKotaController::class, 'destroySppd'])->name('sppd-dalam-kota.sppd.destroy');

    Route::post('/sppd-dalam-kota/pegawai', [SppdDalamKotaController::class, 'storePegawai'])->name('sppd-dalam-kota.pegawai.store');
    Route::put('/sppd-dalam-kota/pegawai/{pegawai}', [SppdDalamKotaController::class, 'updatePegawai'])->name('sppd-dalam-kota.pegawai.update');
    Route::delete('/sppd-dalam-kota/pegawai/{pegawai}', [SppdDalamKotaController::class, 'destroyPegawai'])->name('sppd-dalam-kota.pegawai.destroy');

    Route::post('/sppd-dalam-kota/pejabat', [SppdDalamKotaController::class, 'storePejabat'])->name('sppd-dalam-kota.pejabat.store');
    Route::put('/sppd-dalam-kota/pejabat/{pejabat}', [SppdDalamKotaController::class, 'updatePejabat'])->name('sppd-dalam-kota.pejabat.update');
    Route::delete('/sppd-dalam-kota/pejabat/{pejabat}', [SppdDalamKotaController::class, 'destroyPejabat'])->name('sppd-dalam-kota.pejabat.destroy');

    Route::post('/sppd-dalam-kota/zonasi', [SppdDalamKotaController::class, 'storeZonasi'])->name('sppd-dalam-kota.zonasi.store');
    Route::put('/sppd-dalam-kota/zonasi/{zonasi}', [SppdDalamKotaController::class, 'updateZonasi'])->name('sppd-dalam-kota.zonasi.update');
    Route::delete('/sppd-dalam-kota/zonasi/{zonasi}', [SppdDalamKotaController::class, 'destroyZonasi'])->name('sppd-dalam-kota.zonasi.destroy');

    Route::post('/sppd-dalam-kota/sub-kegiatan', [SppdDalamKotaController::class, 'storeSubKegiatan'])->name('sppd-dalam-kota.sub-kegiatan.store');
    Route::put('/sppd-dalam-kota/sub-kegiatan/{subKegiatan}', [SppdDalamKotaController::class, 'updateSubKegiatan'])->name('sppd-dalam-kota.sub-kegiatan.update');
    Route::delete('/sppd-dalam-kota/sub-kegiatan/{subKegiatan}', [SppdDalamKotaController::class, 'destroySubKegiatan'])->name('sppd-dalam-kota.sub-kegiatan.destroy');
    Route::post('/sppd-dalam-kota/parse-rka-pdf', [SppdDalamKotaController::class, 'parseRkaPdf'])->name('sppd-dalam-kota.parse-rka-pdf');
    Route::post('/sppd-dalam-kota/import-rka', [SppdDalamKotaController::class, 'importFromRka'])->name('sppd-dalam-kota.import-rka');
    Route::post('/sppd-dalam-kota/sync-sub-kegiatan-realisasi', [SppdDalamKotaController::class, 'syncSubKegiatanFromRealisasi'])->name('sppd-dalam-kota.sync-sub-kegiatan-realisasi');

    Route::post('/sppd-dalam-kota/dpa', [SppdDalamKotaController::class, 'storeDpa'])->name('sppd-dalam-kota.dpa.store');
    Route::put('/sppd-dalam-kota/dpa/{dpa}', [SppdDalamKotaController::class, 'updateDpa'])->name('sppd-dalam-kota.dpa.update');
    Route::delete('/sppd-dalam-kota/dpa/{dpa}', [SppdDalamKotaController::class, 'destroyDpa'])->name('sppd-dalam-kota.dpa.destroy');

    // Modul SPPD Luar Kota
    Route::get('/sppd-luar-kota', [SppdLuarKotaController::class, 'index'])->name('sppd-luar-kota.index');
    Route::post('/sppd-luar-kota/sppd', [SppdLuarKotaController::class, 'store'])->name('sppd-luar-kota.sppd.store');
    Route::get('/sppd-luar-kota/batch/{batchCode}/spt-pdf', [SppdLuarKotaController::class, 'downloadBatchSptPdf'])->name('sppd-luar-kota.batch.spt-pdf');
    Route::get('/sppd-luar-kota/batch/{batchCode}/sptjb-pdf', [SppdLuarKotaController::class, 'downloadBatchSptjbPdf'])->name('sppd-luar-kota.batch.sptjb-pdf');
    Route::get('/sppd-luar-kota/batch/{batchCode}/c2-pdf', [SppdLuarKotaController::class, 'downloadBatchC2Pdf'])->name('sppd-luar-kota.batch.c2-pdf');
    Route::get('/sppd-luar-kota/batch/{batchCode}/rincian-pdf', [SppdLuarKotaController::class, 'downloadBatchRincianPdf'])->name('sppd-luar-kota.batch.rincian-pdf');
    Route::get('/sppd-luar-kota/batch/{batchCode}/kwitansi-pdf', [SppdLuarKotaController::class, 'downloadBatchKwitansiPdf'])->name('sppd-luar-kota.batch.kwitansi-pdf');
    Route::get('/sppd-luar-kota/batch/{batchCode}/kwitansi-2-pdf', [SppdLuarKotaController::class, 'downloadBatchKwitansi2Pdf'])->name('sppd-luar-kota.batch.kwitansi-2-pdf');
    Route::get('/sppd-luar-kota/batch/{batchCode}/sppd-pdf', [SppdLuarKotaController::class, 'downloadBatchSppdPdf'])->name('sppd-luar-kota.batch.sppd-pdf');
    Route::get('/sppd-luar-kota/batch/{batchCode}/rekap-pdf', [SppdLuarKotaController::class, 'downloadBatchRekapPdf'])->name('sppd-luar-kota.batch.rekap-pdf');
    Route::get('/sppd-luar-kota/batch/{batchCode}/lhpd-pdf', [SppdLuarKotaController::class, 'downloadBatchLhpdPdf'])->name('sppd-luar-kota.batch.lhpd-pdf');
    Route::get('/sppd-luar-kota/batch/{batchCode}/bensin-pdf', [SppdLuarKotaController::class, 'downloadBatchBensinPdf'])->name('sppd-luar-kota.batch.bensin-pdf');
    Route::get('/sppd-luar-kota/sppd/{sppdLuarKota}/spt-pdf', [SppdLuarKotaController::class, 'downloadItemSptPdf'])->name('sppd-luar-kota.sppd.spt-pdf');
    Route::put('/sppd-luar-kota/sppd/{sppdLuarKota}/lhpd', [SppdLuarKotaController::class, 'updateLhpd'])->name('sppd-luar-kota.sppd.lhpd.update');
    Route::put('/sppd-luar-kota/sppd/{sppdLuarKota}', [SppdLuarKotaController::class, 'update'])->name('sppd-luar-kota.sppd.update');
    Route::delete('/sppd-luar-kota/sppd/{sppdLuarKota}', [SppdLuarKotaController::class, 'destroy'])->name('sppd-luar-kota.sppd.destroy');
    Route::delete('/sppd-luar-kota/batch/{batchCode}', [SppdLuarKotaController::class, 'destroyBatch'])->name('sppd-luar-kota.batch.destroy');

    // Modul Cetak dan Mamin (SPTJB)
    Route::get('/cetak-mamin', [\App\Http\Controllers\CetakMaminController::class, 'index'])->name('cetak-mamin.index');
    Route::post('/cetak-mamin', [\App\Http\Controllers\CetakMaminController::class, 'store'])->name('cetak-mamin.store');
    Route::put('/cetak-mamin/{cetakMamin}', [\App\Http\Controllers\CetakMaminController::class, 'update'])->name('cetak-mamin.update');
    Route::delete('/cetak-mamin/{cetakMamin}', [\App\Http\Controllers\CetakMaminController::class, 'destroy'])->name('cetak-mamin.destroy');
    Route::get('/cetak-mamin/{cetakMamin}/sptjb-pdf', [\App\Http\Controllers\CetakMaminController::class, 'downloadSptjbPdf'])->name('cetak-mamin.sptjb-pdf');

    // Modul Nota Pencairan Dana (NPD)
    Route::get('/npd', [\App\Http\Controllers\NpdController::class, 'index'])->name('npd.index');
    Route::post('/npd', [\App\Http\Controllers\NpdController::class, 'store'])->name('npd.store');
    Route::put('/npd/{npd}', [\App\Http\Controllers\NpdController::class, 'update'])->name('npd.update');
    Route::get('/npd/{npd}/pdf', [\App\Http\Controllers\NpdController::class, 'downloadPdf'])->name('npd.pdf');
    Route::delete('/npd/{npd}', [\App\Http\Controllers\NpdController::class, 'destroy'])->name('npd.destroy');
    Route::post('/npd/rekening', [\App\Http\Controllers\NpdController::class, 'storeRekening'])->name('npd.rekening.store');
    Route::post('/npd/rekening/parse-sipd-pdf', [\App\Http\Controllers\NpdController::class, 'parseSipdPdf'])->name('npd.rekening.parse-sipd-pdf');
    Route::post('/npd/rekening/sync-realisasi', [\App\Http\Controllers\NpdController::class, 'syncFromRealisasi'])->name('npd.rekening.sync-realisasi');
    Route::put('/npd/rekening/{npdRekening}', [\App\Http\Controllers\NpdController::class, 'updateRekening'])->name('npd.rekening.update');
    Route::delete('/npd/rekening/{npdRekening}', [\App\Http\Controllers\NpdController::class, 'destroyRekening'])->name('npd.rekening.destroy');

    // Modul Import Panel Harga Pangan (Bapanas) — Role Khusus Panel Harga & Super Admin
    Route::prefix('panel-harga')->name('panel-harga.')->group(function () {
        Route::get('/', [\App\Http\Controllers\PanelHargaController::class, 'index'])
            ->middleware('module.permission:panel_harga,view')
            ->name('index');
        Route::get('/template', [\App\Http\Controllers\PanelHargaController::class, 'downloadTemplate'])
            ->middleware('module.permission:panel_harga,import_export')
            ->name('template');
        Route::post('/token', [\App\Http\Controllers\PanelHargaController::class, 'saveToken'])
            ->middleware('module.permission:panel_harga,update')
            ->name('token.save');
        Route::delete('/token', [\App\Http\Controllers\PanelHargaController::class, 'clearToken'])
            ->middleware('module.permission:panel_harga,delete')
            ->name('token.clear');
        Route::post('/auto-send', [\App\Http\Controllers\PanelHargaController::class, 'saveAutoSend'])
            ->middleware('module.permission:panel_harga,update')
            ->name('auto-send.save');
        Route::post('/auto-send/reroll', [\App\Http\Controllers\PanelHargaController::class, 'rerollAutoSend'])
            ->middleware('module.permission:panel_harga,update')
            ->name('auto-send.reroll');
        Route::post('/auto-sync-consumer', [\App\Http\Controllers\PanelHargaController::class, 'saveAutoSyncConsumer'])
            ->middleware('module.permission:panel_harga,update')
            ->name('auto-sync-consumer.save');
        Route::post('/sync-consumer-now', [\App\Http\Controllers\PanelHargaController::class, 'syncConsumerNow'])
            ->middleware('module.permission:panel_harga,create')
            ->name('sync-consumer-now');
        Route::post('/parse-excel', [\App\Http\Controllers\PanelHargaController::class, 'parseExcel'])
            ->middleware('module.permission:panel_harga,import_export')
            ->name('parse-excel');
        Route::post('/send-row', [\App\Http\Controllers\PanelHargaController::class, 'sendRow'])
            ->middleware('module.permission:panel_harga,create')
            ->name('send-row');
        Route::post('/logs/{panelHargaLog}/retry', [\App\Http\Controllers\PanelHargaController::class, 'retryLog'])
            ->middleware('module.permission:panel_harga,create')
            ->name('logs.retry');
        Route::delete('/logs/{panelHargaLog}', [\App\Http\Controllers\PanelHargaController::class, 'destroyLog'])
            ->middleware('module.permission:panel_harga,delete')
            ->name('logs.destroy');
        Route::delete('/logs-bulk/monthly', [\App\Http\Controllers\PanelHargaController::class, 'destroyMonthlyLogs'])
            ->middleware('module.permission:panel_harga,delete')
            ->name('logs.destroy-monthly');
        Route::post('/holidays', [\App\Http\Controllers\PanelHargaController::class, 'storeHoliday'])
            ->middleware('module.permission:panel_harga,create')
            ->name('holidays.store');
        Route::post('/holidays/sync', [\App\Http\Controllers\PanelHargaController::class, 'syncHolidays'])
            ->middleware('module.permission:panel_harga,create')
            ->name('holidays.sync');
        Route::post('/holidays/{holiday}/toggle', [\App\Http\Controllers\PanelHargaController::class, 'toggleHoliday'])
            ->middleware('module.permission:panel_harga,update')
            ->name('holidays.toggle');
        Route::delete('/holidays/{holiday}', [\App\Http\Controllers\PanelHargaController::class, 'destroyHoliday'])
            ->middleware('module.permission:panel_harga,delete')
            ->name('holidays.destroy');
    });

    // Modul Tabel Harga Pangan Harian (Editable Spreadsheet + Kirim Langsung ke API Bapanas)
    Route::prefix('harga-pangan')->name('harga-pangan.')->group(function () {
        Route::get('/', [\App\Http\Controllers\HargaPanganController::class, 'index'])
            ->middleware('module.permission:panel_harga,view')
            ->name('index');
        Route::post('/save-all', [\App\Http\Controllers\HargaPanganController::class, 'saveAll'])
            ->middleware('module.permission:panel_harga,update')
            ->name('save-all');
        Route::post('/copy-previous', [\App\Http\Controllers\HargaPanganController::class, 'copyFromDate'])
            ->middleware('module.permission:panel_harga,create')
            ->name('copy-previous');
        Route::post('/auto-copy-schedule', [\App\Http\Controllers\HargaPanganController::class, 'updateAutoCopySchedule'])
            ->middleware('module.permission:panel_harga,update')
            ->name('auto-copy-schedule');
        Route::post('/entries/{entry}/send', [\App\Http\Controllers\HargaPanganController::class, 'sendEntry'])
            ->middleware('module.permission:panel_harga,create')
            ->name('entries.send');
        Route::post('/set-holiday-zero', [\App\Http\Controllers\HargaPanganController::class, 'setHolidayZero'])
            ->middleware('module.permission:panel_harga,update')
            ->name('set-holiday-zero');
        Route::get('/export', [\App\Http\Controllers\HargaPanganController::class, 'exportExcel'])
            ->middleware('module.permission:panel_harga,import_export')
            ->name('export');
    });

    // Modul Harga Silinda Jabar (Auto-sync harian jam 12:30 WIB dari API Silinda)
    Route::prefix('panel-harga/silinda')->name('silinda.')->group(function () {
        Route::get('/', [\App\Http\Controllers\SilindaController::class, 'index'])
            ->middleware('module.permission:panel_harga,view')
            ->name('index');
        Route::post('/sync', [\App\Http\Controllers\SilindaController::class, 'sync'])
            ->middleware('module.permission:panel_harga,create')
            ->name('sync');
        Route::post('/schedule', [\App\Http\Controllers\SilindaController::class, 'updateSchedule'])
            ->middleware('module.permission:panel_harga,update')
            ->name('schedule.update');
        Route::post('/regenerate-token', [\App\Http\Controllers\SilindaController::class, 'regenerateToken'])
            ->middleware('module.permission:panel_harga,update')
            ->name('token.regenerate');
        Route::post('/commodities', [\App\Http\Controllers\SilindaController::class, 'storeCommodity'])
            ->middleware('module.permission:panel_harga,create')
            ->name('commodities.store');
        Route::put('/commodities/{silindaCommodity}', [\App\Http\Controllers\SilindaController::class, 'updateCommodity'])
            ->middleware('module.permission:panel_harga,update')
            ->name('commodities.update');
        Route::delete('/commodities/{silindaCommodity}', [\App\Http\Controllers\SilindaController::class, 'destroyCommodity'])
            ->middleware('module.permission:panel_harga,delete')
            ->name('commodities.destroy');
    });

    // Modul Kelola Gerakan Pangan Murah (GPM)
    Route::prefix('gpm-admin')->name('gpm.')->group(function () {
        Route::get('/', [GpmController::class, 'adminIndex'])
            ->middleware('module.permission:gpm,view')
            ->name('index');
        Route::post('/', [GpmController::class, 'store'])
            ->middleware('module.permission:gpm,create')
            ->name('store');
        Route::post('/{gpm}', [GpmController::class, 'update'])
            ->middleware('module.permission:gpm,update')
            ->name('update');
        Route::delete('/{gpm}', [GpmController::class, 'destroy'])
            ->middleware('module.permission:gpm,delete')
            ->name('destroy');
    });

    // Modul Perbandingan Harga Konsumen Ciayumajakuning (Tabel khusus harga_ciayumajakuning)
    Route::prefix('panel-harga/ciayumajakuning')->name('panel-harga.ciayumajakuning.')->group(function () {
        Route::get('/', [\App\Http\Controllers\CiayumajakuningController::class, 'index'])
            ->middleware('module.permission:panel_harga,view')
            ->name('index');
        Route::post('/sync', [\App\Http\Controllers\CiayumajakuningController::class, 'sync'])
            ->middleware('module.permission:panel_harga,create')
            ->name('sync');
        Route::post('/schedule', [\App\Http\Controllers\CiayumajakuningController::class, 'updateSchedule'])
            ->middleware('module.permission:panel_harga,update')
            ->name('schedule.update');
        Route::post('/cities/{city}/toggle', [\App\Http\Controllers\CiayumajakuningController::class, 'toggleCity'])
            ->middleware('module.permission:panel_harga,update')
            ->name('cities.toggle');
        Route::get('/pdf', [\App\Http\Controllers\CiayumajakuningController::class, 'previewPdf'])
            ->middleware('module.permission:panel_harga,view')
            ->name('pdf');
        Route::delete('/bulk-monthly', [\App\Http\Controllers\CiayumajakuningController::class, 'destroyMonthlyNonIndramayu'])
            ->middleware('module.permission:panel_harga,delete')
            ->name('bulk-monthly');
    });

    // Modul Sync Harga Produsen Bapanas untuk Role Panel Harga
    Route::prefix('panel-harga/produsen')->name('panel-harga.produsen.')->group(function () {
        Route::get('/', [ProducerPriceController::class, 'panelHargaIndex'])
            ->middleware('module.permission:panel_harga,view')
            ->name('index');
        Route::post('/sync', [ProducerPriceController::class, 'syncBapanas'])
            ->middleware('module.permission:panel_harga,create')
            ->name('sync');
        Route::post('/schedule', [ProducerPriceController::class, 'saveBapanasSchedule'])
            ->middleware('module.permission:panel_harga,update')
            ->name('schedule.update');
        Route::post('/token', [ProducerPriceController::class, 'saveBapanasToken'])
            ->middleware('module.permission:panel_harga,update')
            ->name('token.save');
    });

    // Modul Kelola Distribusi Pangan (Keluar/Masuk Komoditas Harga Konsumen)
    Route::prefix('food-distributions')->name('food-distributions.')->group(function () {
        Route::get('/', [\App\Http\Controllers\FoodDistributionController::class, 'index'])
            ->middleware('module.permission:consumer_prices,view')
            ->name('index');
        Route::post('/', [\App\Http\Controllers\FoodDistributionController::class, 'store'])
            ->middleware('module.permission:consumer_prices,create')
            ->name('store');
        Route::put('/{foodDistribution}', [\App\Http\Controllers\FoodDistributionController::class, 'update'])
            ->middleware('module.permission:consumer_prices,update')
            ->name('update');
        Route::delete('/{foodDistribution}', [\App\Http\Controllers\FoodDistributionController::class, 'destroy'])
            ->middleware('module.permission:consumer_prices,delete')
            ->name('destroy');
    });
});

require __DIR__.'/settings.php';
