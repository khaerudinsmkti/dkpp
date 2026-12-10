<?php

namespace App\Http\Controllers;

use App\Models\CiayumajakuningCity;
use App\Models\Commodity;
use App\Models\HargaCiayumajakuning;
use App\Models\PanelHargaSetting;
use App\Services\CiayumajakuningSyncService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

class CiayumajakuningController extends Controller
{
    public function index(Request $request): Response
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

        $requestedDate = trim((string) $request->query('date', ''));
        $selectedDate = preg_match('/^\d{4}-\d{2}-\d{2}$/', $requestedDate)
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

        // Kumpulkan semua komoditas unik dari data tanggal terpilih (atau semua komoditas terbaru bila tanggal terpilih kosong)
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

        $setting = PanelHargaSetting::first();
        $lastSyncedAt = HargaCiayumajakuning::max('synced_at');

        return Inertia::render('panel-harga/ciayumajakuning', [
            'selectedDate' => $selectedDate,
            'availableDates' => $availableDates,
            'cities' => $cities->map(fn (CiayumajakuningCity $c): array => [
                'id' => $c->id,
                'province_id' => $c->province_id,
                'city_id' => (int) $c->city_id,
                'city_name' => $c->city_name,
                'short_name' => $c->short_name,
                'is_reference' => (bool) $c->is_reference,
                'is_active' => (bool) $c->is_active,
            ])->values(),
            'activeCities' => $activeCities->map(fn (CiayumajakuningCity $c): array => [
                'city_id' => (int) $c->city_id,
                'city_name' => $c->city_name,
                'short_name' => $c->short_name,
                'is_reference' => (bool) $c->is_reference,
            ])->values(),
            'rows' => $matrixRows,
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
                'selected_commodities' => $matrixRows->count(),
                'active_cities_count' => $activeCities->count(),
                'last_synced_at' => $lastSyncedAt
                    ? Carbon::parse($lastSyncedAt)->timezone('Asia/Jakarta')->format('d M Y H:i:s').' WIB'
                    : null,
            ],
        ]);
    }

    public function sync(CiayumajakuningSyncService $syncService): RedirectResponse
    {
        $result = $syncService->syncAllCities();

        $setting = PanelHargaSetting::first();
        if ($setting) {
            $setting->update([
                'last_auto_sync_ciayumajakuning_date' => now('Asia/Jakarta')->toDateString(),
                'last_auto_sync_ciayumajakuning_at' => now(),
                'last_auto_sync_ciayumajakuning_summary' => $result['message'] ?? null,
            ]);
        }

        if (! ($result['ok'] ?? false)) {
            return back()->with('error', (string) ($result['message'] ?? 'Gagal menarik data Ciayumajakuning.'));
        }

        return back()->with('success', (string) $result['message']);
    }

    public function updateSchedule(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'auto_sync_enabled' => ['required', 'boolean'],
            'sync_time' => ['required', 'regex:/^\d{2}:\d{2}$/'],
        ]);

        $setting = PanelHargaSetting::first();
        if (! $setting) {
            $setting = PanelHargaSetting::create([
                'api_url' => PanelHargaSetting::DEFAULT_API_URL,
                'auto_sync_ciayumajakuning_enabled' => (bool) $validated['auto_sync_enabled'],
                'auto_sync_ciayumajakuning_time' => $validated['sync_time'],
                'updated_by' => $request->user()?->id,
            ]);
        } else {
            $setting->update([
                'auto_sync_ciayumajakuning_enabled' => (bool) $validated['auto_sync_enabled'],
                'auto_sync_ciayumajakuning_time' => $validated['sync_time'],
                'updated_by' => $request->user()?->id,
            ]);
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
