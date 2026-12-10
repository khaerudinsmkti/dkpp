<?php

namespace App\Http\Controllers;

use App\Models\Commodity;
use App\Models\DistributionRegion;
use App\Models\FoodDistribution;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class FoodDistributionController extends Controller
{
    public function index(Request $request): Response
    {
        $commodities = Commodity::query()
            ->where('is_active', true)
            ->orderBy('order')
            ->orderBy('name')
            ->get(['id', 'name', 'unit', 'category']);

        $regions = DistributionRegion::query()
            ->orderBy('province_name')
            ->orderBy('name')
            ->get([
                'id',
                'code',
                'province_name',
                'name',
                'latitude',
                'longitude',
                'is_origin_default',
            ]);

        $defaultOrigin = $regions->firstWhere('is_origin_default', true);

        $commodityId = $request->integer('commodity_id') ?: null;
        $direction = in_array($request->query('direction'), ['out', 'in'], true)
            ? (string) $request->query('direction')
            : null;
        $search = trim((string) $request->query('search', ''));

        $query = FoodDistribution::query()
            ->with([
                'commodity:id,name,unit',
                'originRegion:id,code,name,province_name,latitude,longitude',
                'destinationRegion:id,code,name,province_name,latitude,longitude',
            ])
            ->orderByDesc('distribution_date')
            ->orderByDesc('id');

        if ($commodityId) {
            $query->where('commodity_id', $commodityId);
        }
        if ($direction) {
            $query->where('direction', $direction);
        }
        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->whereHas('commodity', fn ($cq) => $cq->where('name', 'like', "%{$search}%"))
                    ->orWhereHas('originRegion', fn ($oq) => $oq->where('name', 'like', "%{$search}%")->orWhere('province_name', 'like', "%{$search}%"))
                    ->orWhereHas('destinationRegion', fn ($dq) => $dq->where('name', 'like', "%{$search}%")->orWhere('province_name', 'like', "%{$search}%"))
                    ->orWhere('notes', 'like', "%{$search}%");
            });
        }

        $distributions = $query->limit(250)->get()->map(fn (FoodDistribution $d): array => [
            'id' => $d->id,
            'commodity_id' => $d->commodity_id,
            'commodity_name' => $d->commodity?->name ?? '-',
            'direction' => $d->direction,
            'origin_region_id' => $d->origin_region_id,
            'origin_name' => $d->originRegion?->name ?? '-',
            'origin_province' => $d->originRegion?->province_name ?? '-',
            'origin_coords' => $d->originRegion
                ? [$d->originRegion->latitude, $d->originRegion->longitude]
                : null,
            'destination_region_id' => $d->destination_region_id,
            'destination_name' => $d->destinationRegion?->name ?? '-',
            'destination_province' => $d->destinationRegion?->province_name ?? '-',
            'destination_coords' => $d->destinationRegion
                ? [$d->destinationRegion->latitude, $d->destinationRegion->longitude]
                : null,
            'distribution_date' => $d->distribution_date?->format('Y-m-d'),
            'volume' => (float) $d->volume,
            'unit' => $d->unit,
            'transport_mode' => $d->transport_mode,
            'notes' => $d->notes,
        ])->values();

        $totalOut = (float) FoodDistribution::query()->where('direction', 'out')->sum('volume');
        $totalIn = (float) FoodDistribution::query()->where('direction', 'in')->sum('volume');
        $uniqueDestinations = FoodDistribution::query()
            ->where('direction', 'out')
            ->distinct('destination_region_id')
            ->count('destination_region_id');

        return Inertia::render('food-distributions/index', [
            'commodities' => $commodities,
            'regions' => $regions,
            'defaultOriginId' => $defaultOrigin?->id,
            'distributions' => $distributions,
            'filters' => [
                'commodity_id' => $commodityId,
                'direction' => $direction,
                'search' => $search,
            ],
            'statistics' => [
                'total_records' => FoodDistribution::count(),
                'total_out_volume' => $totalOut,
                'total_in_volume' => $totalIn,
                'unique_destinations' => $uniqueDestinations,
                'total_regions' => $regions->count(),
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validatePayload($request);
        $validated['created_by'] = $request->user()?->id;

        FoodDistribution::create($validated);

        return back()->with('success', 'Data distribusi pangan berhasil ditambahkan.');
    }

    public function update(Request $request, FoodDistribution $foodDistribution): RedirectResponse
    {
        $validated = $this->validatePayload($request);
        $foodDistribution->update($validated);

        return back()->with('success', 'Data distribusi pangan berhasil diperbarui.');
    }

    public function destroy(FoodDistribution $foodDistribution): RedirectResponse
    {
        $foodDistribution->delete();

        return back()->with('success', 'Data distribusi pangan berhasil dihapus.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validatePayload(Request $request): array
    {
        $validated = $request->validate([
            'commodity_id' => ['required', 'integer', 'exists:commodities,id'],
            'direction' => ['required', Rule::in(['out', 'in'])],
            'origin_region_id' => ['required', 'integer', 'exists:distribution_regions,id'],
            'destination_region_id' => ['required', 'integer', 'exists:distribution_regions,id', 'different:origin_region_id'],
            'distribution_date' => ['required', 'date'],
            'volume' => ['nullable', 'numeric', 'min:0'],
            'unit' => ['required', 'string', 'max:30'],
            'transport_mode' => ['nullable', 'string', 'max:80'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ], [
            'destination_region_id.different' => 'Wilayah asal dan tujuan tidak boleh sama.',
        ]);

        $validated['volume'] = isset($validated['volume']) && $validated['volume'] !== ''
            ? (float) $validated['volume']
            : 0.0;

        return $validated;
    }
}
