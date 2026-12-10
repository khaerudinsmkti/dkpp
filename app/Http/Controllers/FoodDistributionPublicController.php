<?php

namespace App\Http\Controllers;

use App\Models\Commodity;
use App\Models\DistributionRegion;
use App\Models\FoodDistribution;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class FoodDistributionPublicController extends Controller
{
    public function index(Request $request): Response
    {
        $commodities = Commodity::query()
            ->where('is_active', true)
            ->orderBy('order')
            ->orderBy('name')
            ->get(['id', 'name', 'unit', 'image', 'category']);

        $requestedCommodityId = $request->integer('commodity_id') ?: null;
        $defaultCommodity = $commodities->first(
            fn (Commodity $c) => stripos($c->name, 'Beras Premium') !== false
        ) ?? $commodities->first();
        $commodityId = $requestedCommodityId ?: $defaultCommodity?->id;

        $direction = in_array($request->query('direction'), ['out', 'in'], true)
            ? (string) $request->query('direction')
            : 'all';

        $baseQuery = FoodDistribution::query()
            ->with([
                'commodity:id,name,unit',
                'originRegion:id,code,name,province_name,latitude,longitude,is_origin_default',
                'destinationRegion:id,code,name,province_name,latitude,longitude,is_origin_default',
            ])
            ->orderByDesc('distribution_date')
            ->orderByDesc('id');

        if ($commodityId) {
            $baseQuery->where('commodity_id', $commodityId);
        }
        if ($direction !== 'all') {
            $baseQuery->where('direction', $direction);
        }

        $records = $baseQuery->get();

        // Agregasi rute per (commodity_id + direction + origin + destination) untuk animasi garis peta
        $groupedFlows = [];
        foreach ($records as $rec) {
            if (! $rec->originRegion || ! $rec->destinationRegion) {
                continue;
            }

            $key = "{$rec->commodity_id}-{$rec->direction}-{$rec->origin_region_id}-{$rec->destination_region_id}";
            if (! isset($groupedFlows[$key])) {
                $groupedFlows[$key] = [
                    'key' => $key,
                    'commodity_id' => $rec->commodity_id,
                    'commodity_name' => $rec->commodity?->name ?? '-',
                    'direction' => $rec->direction,
                    'unit' => $rec->unit,
                    'total_volume' => 0.0,
                    'trip_count' => 0,
                    'latest_date' => $rec->distribution_date?->format('Y-m-d'),
                    'origin' => [
                        'id' => $rec->originRegion->id,
                        'code' => $rec->originRegion->code,
                        'name' => $rec->originRegion->name,
                        'province_name' => $rec->originRegion->province_name,
                        'lat' => (float) $rec->originRegion->latitude,
                        'lng' => (float) $rec->originRegion->longitude,
                        'is_origin_default' => (bool) $rec->originRegion->is_origin_default,
                    ],
                    'destination' => [
                        'id' => $rec->destinationRegion->id,
                        'code' => $rec->destinationRegion->code,
                        'name' => $rec->destinationRegion->name,
                        'province_name' => $rec->destinationRegion->province_name,
                        'lat' => (float) $rec->destinationRegion->latitude,
                        'lng' => (float) $rec->destinationRegion->longitude,
                        'is_origin_default' => (bool) $rec->destinationRegion->is_origin_default,
                    ],
                ];
            }

            $groupedFlows[$key]['total_volume'] += (float) $rec->volume;
            $groupedFlows[$key]['trip_count'] += 1;
        }

        $flows = array_values($groupedFlows);

        $defaultHub = DistributionRegion::query()
            ->where('is_origin_default', true)
            ->first(['id', 'code', 'name', 'province_name', 'latitude', 'longitude']);

        $recentLogs = $records->take(50)->map(fn (FoodDistribution $r): array => [
            'id' => $r->id,
            'commodity_name' => $r->commodity?->name ?? '-',
            'direction' => $r->direction,
            'origin_name' => $r->originRegion?->name ?? '-',
            'origin_province' => $r->originRegion?->province_name ?? '-',
            'destination_name' => $r->destinationRegion?->name ?? '-',
            'destination_province' => $r->destinationRegion?->province_name ?? '-',
            'distribution_date' => $r->distribution_date?->format('Y-m-d'),
            'volume' => (float) $r->volume,
            'unit' => $r->unit,
            'transport_mode' => $r->transport_mode,
        ])->values();

        $totalOut = $records->where('direction', 'out')->sum('volume');
        $totalIn = $records->where('direction', 'in')->sum('volume');
        $uniqueRegions = $records->where('direction', 'out')
            ->pluck('destination_region_id')
            ->merge($records->where('direction', 'in')->pluck('origin_region_id'))
            ->unique()
            ->count();

        return Inertia::render('distribusi-pangan', [
            'commodities' => $commodities->map(fn (Commodity $c): array => [
                'id' => $c->id,
                'name' => $c->name,
                'unit' => $c->unit,
                'image_url' => $c->image_url,
            ])->values(),
            'filters' => [
                'commodity_id' => $commodityId,
                'direction' => $direction,
            ],
            'defaultHub' => $defaultHub ? [
                'code' => $defaultHub->code,
                'name' => $defaultHub->name,
                'province_name' => $defaultHub->province_name,
                'lat' => (float) $defaultHub->latitude,
                'lng' => (float) $defaultHub->longitude,
            ] : [
                'code' => '32.12',
                'name' => 'Kab. Indramayu',
                'province_name' => 'Jawa Barat',
                'lat' => -6.415,
                'lng' => 108.165,
            ],
            'flows' => $flows,
            'recentLogs' => $recentLogs,
            'statistics' => [
                'total_routes' => count($flows),
                'total_trips' => $records->count(),
                'total_out_volume' => (float) $totalOut,
                'total_in_volume' => (float) $totalIn,
                'unique_regions' => $uniqueRegions,
            ],
        ]);
    }
}
