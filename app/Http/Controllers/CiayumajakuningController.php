<?php

namespace App\Http\Controllers;

use App\Models\CiayumajakuningCity;
use App\Models\Commodity;
use App\Models\HargaCiayumajakuning;
use App\Models\PanelHargaSetting;
use App\Services\CiayumajakuningSyncService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class CiayumajakuningController extends Controller
{
    public function index(Request $request): Response
    {
        $matrix = $this->buildMatrixData(
            trim((string) $request->query('date', ''))
        );

        $setting = PanelHargaSetting::first();
        $lastSyncedAt = HargaCiayumajakuning::max('synced_at');

        return Inertia::render('panel-harga/ciayumajakuning', [
            'selectedDate' => $matrix['selectedDate'],
            'availableDates' => $matrix['availableDates'],
            'cities' => $matrix['cities']->map(fn (CiayumajakuningCity $c): array => [
                'id' => $c->id,
                'province_id' => $c->province_id,
                'city_id' => (int) $c->city_id,
                'city_name' => $c->city_name,
                'short_name' => $c->short_name,
                'is_reference' => (bool) $c->is_reference,
                'is_active' => (bool) $c->is_active,
            ])->values(),
            'activeCities' => $matrix['activeCities']->map(fn (CiayumajakuningCity $c): array => [
                'city_id' => (int) $c->city_id,
                'city_name' => $c->city_name,
                'short_name' => $c->short_name,
                'is_reference' => (bool) $c->is_reference,
            ])->values(),
            'rows' => $matrix['rows'],
            'scheduleSetting' => [
                'auto_sync_enabled' => (bool) ($setting?->auto_sync_ciayumajakuning_enabled ?? true),
                'sync_time' => $setting?->auto_sync_ciayumajakuning_time ?: '16:00',
                'last_auto_sync_date' => $setting?->last_auto_sync_ciayumajakuning_date?->format('Y-m-d'),
                'last_auto_sync_at' => $setting?->last_auto_sync_ciayumajakuning_at
                    ? $setting->last_auto_sync_ciayumajakuning_at->copy()->timezone('Asia/Jakarta')->format('d M Y H:i:s').' WIB'
                    : null,
                'last_auto_sync_summary' => $setting?->last_auto_sync_ciayumajakuning_summary,
            ],
            'statistics' => [
                'total_records' => HargaCiayumajakuning::count(),
                'selected_commodities' => $matrix['rows']->count(),
                'active_cities_count' => $matrix['activeCities']->count(),
                'last_synced_at' => $lastSyncedAt
                    ? Carbon::parse($lastSyncedAt)->timezone('Asia/Jakarta')->format('d M Y H:i:s').' WIB'
                    : null,
            ],
        ]);
    }

    public function previewPdf(Request $request): HttpResponse
    {
        $search = trim((string) $request->query('search', ''));
        $matrix = $this->buildMatrixData(
            trim((string) $request->query('date', '')),
            $search
        );

        $logoDataUri = null;
        $logoPath = storage_path('app/public/indramayu_logo.png');
        if (is_file($logoPath)) {
            $logoDataUri = 'data:image/png;base64,'.base64_encode((string) file_get_contents($logoPath));
        }

        $selectedDate = $matrix['selectedDate'];
        $formattedDate = Carbon::parse($selectedDate, 'Asia/Jakarta')->translatedFormat('d F Y');

        $pdf = Pdf::loadView('pdf.ciayumajakuning-report', [
            'logoDataUri' => $logoDataUri,
            'selectedDate' => $selectedDate,
            'formattedDate' => $formattedDate,
            'search' => $search,
            'activeCities' => $matrix['activeCities'],
            'rows' => $matrix['rows'],
            'printedAt' => now('Asia/Jakarta')->translatedFormat('d F Y H:i').' WIB',
        ])->setPaper('a4', 'landscape');

        return $pdf->stream("perbandingan-harga-ciayumajakuning-{$selectedDate}.pdf");
    }

    public function destroyMonthlyNonIndramayu(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'month' => ['required', 'regex:/^\d{4}-\d{2}$/'],
            'city_id' => ['nullable', 'string'],
        ], [
            'month.required' => 'Bulan wajib dipilih.',
            'month.regex' => 'Format bulan harus YYYY-MM.',
        ]);

        // Lindungi Kab. Indramayu (city_id = 170 / is_reference = true) agar tidak pernah ikut terhapus
        $protectedIds = CiayumajakuningCity::query()
            ->where('is_reference', true)
            ->orWhere('city_id', 170)
            ->pluck('city_id')
            ->push(170)
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        $cityParam = trim((string) ($validated['city_id'] ?? 'ALL'));
        if ($cityParam !== '' && $cityParam !== 'ALL') {
            if (! ctype_digit($cityParam) || in_array((int) $cityParam, $protectedIds, true)) {
                return back()->with('error', 'Data Kab. Indramayu dilindungi dan tidak dapat dihapus.');
            }
        }

        $monthCarbon = Carbon::createFromFormat('Y-m', $validated['month'], 'Asia/Jakarta');
        $query = HargaCiayumajakuning::query()
            ->whereYear('date', $monthCarbon->year)
            ->whereMonth('date', $monthCarbon->month)
            ->whereNotIn('city_id', $protectedIds);

        $targetLabel = 'seluruh kab/kota selain Kab. Indramayu';
        if ($cityParam !== '' && $cityParam !== 'ALL') {
            $targetCityId = (int) $cityParam;
            $query->where('city_id', $targetCityId);
            $cityName = CiayumajakuningCity::where('city_id', $targetCityId)->value('city_name');
            $targetLabel = $cityName ?: "City ID {$targetCityId}";
        }

        $deletedCount = $query->delete();
        $monthLabel = $monthCarbon->translatedFormat('F Y');

        return back()->with(
            'success',
            "Berhasil menghapus {$deletedCount} baris harga {$targetLabel} untuk bulan {$monthLabel} (data Kab. Indramayu & tabel Harga Konsumen tetap aman)."
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function buildMatrixData(?string $requestedDate = null, string $search = ''): array
    {
        $today = now('Asia/Jakarta')->toDateString();

        $availableDates = HargaCiayumajakuning::query()
            ->select('date')
            ->distinct()
            ->orderByDesc('date')
            ->limit(60)
            ->pluck('date')
            ->map(fn ($d) => Carbon::parse($d)->toDateString())
            ->values()
            ->all();

        $selectedDate = ($requestedDate && preg_match('/^\d{4}-\d{2}-\d{2}$/', $requestedDate))
            ? $requestedDate
            : ($availableDates[0] ?? $today);

        $cities = CiayumajakuningCity::query()
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $activeCities = $cities->where('is_active', true)->values();
        $referenceCity = $cities->firstWhere('is_reference', true) ?? $cities->first();

        $records = HargaCiayumajakuning::query()
            ->whereDate('date', $selectedDate)
            ->get();

        $commodityOrders = Commodity::query()
            ->pluck('order', 'id')
            ->all();

        $commoditySource = $records;
        if ($commoditySource->isEmpty()) {
            $commoditySource = HargaCiayumajakuning::query()
                ->select(['bapanas_commodity_id', 'commodity_name', 'commodity_id', 'unit'])
                ->distinct()
                ->get();
        }

        $uniqueCommodities = $commoditySource
            ->unique('bapanas_commodity_id')
            ->sortBy(function ($item) use ($commodityOrders) {
                $localOrder = $item->commodity_id ? ($commodityOrders[$item->commodity_id] ?? 9999) : 9999;

                return sprintf('%05d-%05d', $localOrder, (int) $item->bapanas_commodity_id);
            })
            ->values();

        if ($search !== '') {
            $needle = mb_strtolower($search);
            $uniqueCommodities = $uniqueCommodities->filter(
                fn ($c) => str_contains(mb_strtolower((string) $c->commodity_name), $needle)
            )->values();
        }

        $priceMap = [];
        foreach ($records as $rec) {
            $priceMap[(int) $rec->bapanas_commodity_id][(int) $rec->city_id] = $rec;
        }

        $matrixRows = $uniqueCommodities->map(function ($comm) use ($activeCities, $referenceCity, $priceMap): array {
            $bapId = (int) $comm->bapanas_commodity_id;
            $refRec = $referenceCity ? ($priceMap[$bapId][(int) $referenceCity->city_id] ?? null) : null;
            $refPrice = $refRec && $refRec->price > 0 ? (float) $refRec->price : null;

            $cityPrices = [];
            $validPrices = [];

            foreach ($activeCities as $city) {
                $rec = $priceMap[$bapId][(int) $city->city_id] ?? null;
                $price = $rec && $rec->price > 0 ? (float) $rec->price : null;

                $diffVsRef = ($price !== null && $refPrice !== null && ! $city->is_reference)
                    ? $price - $refPrice
                    : null;
                $diffPctVsRef = ($diffVsRef !== null && $refPrice > 0)
                    ? round(($diffVsRef / $refPrice) * 100, 2)
                    : null;

                if ($price !== null) {
                    $validPrices[] = ['city' => $city->short_name, 'price' => $price];
                }

                $cityPrices[(string) $city->city_id] = [
                    'price' => $price,
                    'yesterday_price' => $rec && $rec->yesterday_price > 0 ? (float) $rec->yesterday_price : null,
                    'diff_vs_ref' => $diffVsRef,
                    'diff_pct_vs_ref' => $diffPctVsRef,
                    'synced_at' => $rec?->synced_at
                        ? $rec->synced_at->copy()->timezone('Asia/Jakarta')->format('d M Y H:i')
                        : null,
                ];
            }

            $avgPrice = count($validPrices) > 0
                ? round(array_sum(array_column($validPrices, 'price')) / count($validPrices), 0)
                : null;

            $minCity = null;
            $maxCity = null;
            if (count($validPrices) > 0) {
                usort($validPrices, fn ($a, $b) => $a['price'] <=> $b['price']);
                $minCity = $validPrices[0];
                $maxCity = $validPrices[count($validPrices) - 1];
            }

            return [
                'bapanas_commodity_id' => $bapId,
                'commodity_id' => $comm->commodity_id ? (int) $comm->commodity_id : null,
                'commodity_name' => $comm->commodity_name,
                'unit' => $comm->unit ?: 'Rp./Kg',
                'prices' => $cityPrices,
                'avg_price' => $avgPrice,
                'min_city' => $minCity,
                'max_city' => $maxCity,
            ];
        })->values();

        return [
            'selectedDate' => $selectedDate,
            'availableDates' => $availableDates,
            'cities' => $cities,
            'activeCities' => $activeCities,
            'rows' => $matrixRows,
        ];
    }

    public function sync(Request $request, CiayumajakuningSyncService $syncService): RedirectResponse
    {
        $validated = $request->validate([
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date'],
        ]);

        $startDate = $validated['start_date'] ?? null;
        $endDate = $validated['end_date'] ?? null;

        if ($startDate && $endDate) {
            $result = $syncService->syncDateRange($startDate, $endDate);
        } elseif ($startDate || $endDate) {
            $singleDate = $startDate ?: $endDate;
            $result = $syncService->syncAllCities($singleDate);
        } else {
            $result = $syncService->syncAllCities();
        }

        $setting = PanelHargaSetting::first();
        if ($setting) {
            // Jangan menimpa last_auto_sync_ciayumajakuning_date saat tarik manual
            // agar jadwal otomatis harian tetap berjalan sesuai jam yang diatur.
            $setting->update([
                'last_auto_sync_ciayumajakuning_at' => now(),
                'last_auto_sync_ciayumajakuning_summary' => $result['message'] ?? null,
            ]);
        }

        if (! ($result['ok'] ?? false)) {
            return back()->with('error', (string) ($result['message'] ?? 'Gagal menarik data Ciayumajakuning.'));
        }

        return back()->with('success', (string) ($result['message'] ?? 'Sinkronisasi berhasil.'));
    }

    public function updateSchedule(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'auto_sync_enabled' => ['required', 'boolean'],
            'sync_time' => ['required', 'regex:/^\d{2}:\d{2}(:\d{2})?$/'],
        ]);

        $normalizedTime = substr((string) $validated['sync_time'], 0, 5);
        $nowTime = now('Asia/Jakarta')->format('H:i');

        $setting = PanelHargaSetting::first();
        if (! $setting) {
            $setting = PanelHargaSetting::create([
                'api_url' => PanelHargaSetting::DEFAULT_API_URL,
                'auto_sync_ciayumajakuning_enabled' => (bool) $validated['auto_sync_enabled'],
                'auto_sync_ciayumajakuning_time' => $normalizedTime,
                'updated_by' => $request->user()?->id,
            ]);
        } else {
            $update = [
                'auto_sync_ciayumajakuning_enabled' => (bool) $validated['auto_sync_enabled'],
                'auto_sync_ciayumajakuning_time' => $normalizedTime,
                'updated_by' => $request->user()?->id,
            ];

            // Jika jadwal diubah ke jam yang belum lewat hari ini, reset tanggal auto-sync agar tetap jalan hari ini
            if ($normalizedTime > $nowTime) {
                $update['last_auto_sync_ciayumajakuning_date'] = null;
            }

            $setting->update($update);
        }

        return back()->with('success', 'Jadwal sinkronisasi otomatis Ciayumajakuning diperbarui.');
    }

    public function toggleCity(CiayumajakuningCity $city): RedirectResponse
    {
        $city->update([
            'is_active' => ! $city->is_active,
        ]);

        $statusLabel = $city->is_active ? 'diaktifkan' : 'dinonaktifkan';

        return back()->with('success', "{$city->city_name} berhasil {$statusLabel}.");
    }
}
