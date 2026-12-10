import { Head, router } from '@inertiajs/react';
import L from 'leaflet';
import 'leaflet/dist/leaflet.css';
import {
    ArrowDownLeft,
    ArrowUpRight,
    Globe2,
    Layers,
    MapPin,
    Maximize2,
    Minimize2,
    Navigation,
    Package,
    Route,
    Truck,
} from 'lucide-react';
import React, { useEffect, useMemo, useRef, useState } from 'react';

import PortalFooter from '@/components/portal-footer';
import PortalNavbar from '@/components/portal-navbar';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';

interface CommodityOption {
    id: number;
    name: string;
    unit: string;
    image_url: string | null;
}

interface RegionPoint {
    id?: number;
    code: string;
    name: string;
    province_name: string;
    lat: number;
    lng: number;
    is_origin_default?: boolean;
}

interface DistributionFlow {
    key: string;
    commodity_id: number;
    commodity_name: string;
    direction: 'out' | 'in';
    unit: string;
    total_volume: number;
    trip_count: number;
    latest_date: string | null;
    origin: RegionPoint;
    destination: RegionPoint;
}

interface RecentLog {
    id: number;
    commodity_name: string;
    direction: 'out' | 'in';
    origin_name: string;
    origin_province: string;
    destination_name: string;
    destination_province: string;
    distribution_date: string | null;
    volume: number;
    unit: string;
    transport_mode: string | null;
}

interface Props {
    commodities: CommodityOption[];
    filters: {
        commodity_id: number | null;
        direction: 'all' | 'out' | 'in';
    };
    defaultHub: RegionPoint;
    flows: DistributionFlow[];
    recentLogs: RecentLog[];
    statistics: {
        total_routes: number;
        total_trips: number;
        total_out_volume: number;
        total_in_volume: number;
        unique_regions: number;
    };
}

/**
 * Buat titik-titik kurva Bezier kuadratik antara 2 koordinat agar garis distribusi melengkung rapi.
 */
function buildBezierCurve(
    start: [number, number],
    end: [number, number],
    steps = 48,
): [number, number][] {
    const [lat1, lng1] = start;
    const [lat2, lng2] = end;
    const midLat = (lat1 + lat2) / 2;
    const midLng = (lng1 + lng2) / 2;
    const dLat = lat2 - lat1;
    const dLng = lng2 - lng1;
    const dist = Math.sqrt(dLat * dLat + dLng * dLng);

    // Offset tegak lurus proporsional terhadap jarak
    const curvature = Math.min(0.25, Math.max(0.12, dist * 0.03));
    const ctrlLat = midLat + -dLng * curvature;
    const ctrlLng = midLng + dLat * curvature;

    const points: [number, number][] = [];
    for (let i = 0; i <= steps; i++) {
        const t = i / steps;
        const inv = 1 - t;
        const lat = inv * inv * lat1 + 2 * inv * t * ctrlLat + t * t * lat2;
        const lng = inv * inv * lng1 + 2 * inv * t * ctrlLng + t * t * lng2;
        points.push([lat, lng]);
    }

    return points;
}

export default function DistribusiPanganPublic({
    commodities,
    filters,
    defaultHub,
    flows,
    recentLogs,
    statistics,
}: Props) {
    const mapCardRef = useRef<HTMLDivElement>(null);
    const mapContainerRef = useRef<HTMLDivElement>(null);
    const mapRef = useRef<L.Map | null>(null);
    const geoJsonLayerRef = useRef<L.GeoJSON | null>(null);
    const flowLayerRef = useRef<L.LayerGroup | null>(null);
    const geoJsonDataRef = useRef<GeoJSON.GeoJsonObject | null>(null);
    const baseLayerRef = useRef<L.TileLayer | null>(null);
    const labelLayerRef = useRef<L.TileLayer | null>(null);

    const [mapMode, setMapMode] = useState<'standard' | 'satellite'>('satellite');
    const [geoJsonReady, setGeoJsonReady] = useState(false);
    const [legendOpen, setLegendOpen] = useState(true);
    const [isFullscreen, setIsFullscreen] = useState(false);
    const [selectedCommodity, setSelectedCommodity] = useState<string>(
        filters.commodity_id
            ? String(filters.commodity_id)
            : (commodities[0] ? String(commodities[0].id) : ''),
    );
    const [selectedDirection, setSelectedDirection] = useState<
        'all' | 'out' | 'in'
    >(filters.direction ?? 'all');

    const activeRegionCodes = useMemo(() => {
        const originCodes = new Set<string>();
        const destCodes = new Set<string>();
        for (const f of flows) {
            originCodes.add(f.origin.code);
            destCodes.add(f.destination.code);
        }
        return { originCodes, destCodes };
    }, [flows]);

    const legendSummary = useMemo(() => {
        const originMap = new Map<
            string,
            {
                code: string;
                name: string;
                province_name: string;
                lat: number;
                lng: number;
                totalVolume: number;
                unit: string;
                tripCount: number;
            }
        >();
        const destMap = new Map<
            string,
            {
                code: string;
                name: string;
                province_name: string;
                lat: number;
                lng: number;
                totalVolume: number;
                unit: string;
                tripCount: number;
            }
        >();

        for (const f of flows) {
            const oKey = f.origin.code;
            const existingO = originMap.get(oKey);
            if (existingO) {
                existingO.totalVolume += f.total_volume;
                existingO.tripCount += f.trip_count;
            } else {
                originMap.set(oKey, {
                    code: f.origin.code,
                    name: f.origin.name,
                    province_name: f.origin.province_name,
                    lat: f.origin.lat,
                    lng: f.origin.lng,
                    totalVolume: f.total_volume,
                    unit: f.unit,
                    tripCount: f.trip_count,
                });
            }

            const dKey = f.destination.code;
            const existingD = destMap.get(dKey);
            if (existingD) {
                existingD.totalVolume += f.total_volume;
                existingD.tripCount += f.trip_count;
            } else {
                destMap.set(dKey, {
                    code: f.destination.code,
                    name: f.destination.name,
                    province_name: f.destination.province_name,
                    lat: f.destination.lat,
                    lng: f.destination.lng,
                    totalVolume: f.total_volume,
                    unit: f.unit,
                    tripCount: f.trip_count,
                });
            }
        }

        return {
            origins: Array.from(originMap.values()),
            destinations: Array.from(destMap.values()),
        };
    }, [flows]);

    const applyFilter = (
        nextCommodity = selectedCommodity,
        nextDirection = selectedDirection,
    ) => {
        router.get(
            '/distribusi-pangan',
            {
                commodity_id: nextCommodity || undefined,
                direction: nextDirection !== 'all' ? nextDirection : undefined,
            },
            { preserveState: true, preserveScroll: true },
        );
    };

    const focusIndonesia = () => {
        mapRef.current?.flyTo([-2.2, 117.5], 5, { duration: 1.0 });
    };

    const focusJava = () => {
        mapRef.current?.flyTo([-6.6, 107.6], 7, { duration: 1.0 });
    };

    const toggleFullscreen = () => {
        setIsFullscreen((prev) => !prev);
    };

    useEffect(() => {
        const handleKeyDown = (e: KeyboardEvent) => {
            if (e.key === 'Escape') {
                setIsFullscreen(false);
            }
        };
        window.addEventListener('keydown', handleKeyDown);
        return () => {
            window.removeEventListener('keydown', handleKeyDown);
        };
    }, []);

    useEffect(() => {
        const t1 = setTimeout(() => {
            mapRef.current?.invalidateSize({ animate: false });
        }, 60);
        const t2 = setTimeout(() => {
            mapRef.current?.invalidateSize({ animate: false });
        }, 250);
        return () => {
            clearTimeout(t1);
            clearTimeout(t2);
        };
    }, [isFullscreen]);

    // Inisialisasi peta Leaflet & muat GeoJSON 518 kab/kota Indonesia
    useEffect(() => {
        if (!mapContainerRef.current || mapRef.current) {
            return;
        }

        const map = L.map(mapContainerRef.current, {
            center: [-2.4, 117.5],
            zoom: 5,
            minZoom: 4,
            maxZoom: 12,
            zoomControl: true,
        });

        const flowGroup = L.layerGroup().addTo(map);
        mapRef.current = map;
        flowLayerRef.current = flowGroup;

        fetch('/geojson/indonesia-kabupaten.geojson')
            .then((res) => res.json())
            .then((geojson: GeoJSON.GeoJsonObject) => {
                geoJsonDataRef.current = geojson;
                if (!mapRef.current) {
                    return;
                }

                const layer = L.geoJSON(geojson, {
                    style: (feature) => {
                        const code = String(feature?.properties?.KDPKAB ?? '');
                        if (code === defaultHub.code) {
                            return {
                                color: '#065f46',
                                weight: 1.8,
                                fillColor: '#10b981',
                                fillOpacity: 0.65,
                            };
                        }
                        return {
                            color: '#94a3b8',
                            weight: 0.6,
                            fillColor: '#e2e8f0',
                            fillOpacity: 0.35,
                        };
                    },
                    onEachFeature: (feature, lyr) => {
                        const props = feature.properties ?? {};
                        const label = `${props.WADMKK ?? '-'}, ${props.WADMPR ?? '-'}`;
                        lyr.bindTooltip(label, {
                            sticky: true,
                            direction: 'top',
                        });
                    },
                }).addTo(mapRef.current);

                geoJsonLayerRef.current = layer;
                setGeoJsonReady(true);
            })
            .catch((err) => {
                console.error('Gagal memuat GeoJSON Indonesia:', err);
            });

        return () => {
            map.remove();
            mapRef.current = null;
            geoJsonLayerRef.current = null;
            flowLayerRef.current = null;
            baseLayerRef.current = null;
            labelLayerRef.current = null;
        };
    }, [defaultHub.code]);

    // Ganti basemap antara Peta Standar dan Peta Satelit
    useEffect(() => {
        const map = mapRef.current;
        if (!map) {
            return;
        }

        if (baseLayerRef.current) {
            map.removeLayer(baseLayerRef.current);
            baseLayerRef.current = null;
        }
        if (labelLayerRef.current) {
            map.removeLayer(labelLayerRef.current);
            labelLayerRef.current = null;
        }

        if (mapMode === 'satellite') {
            const satTiles = L.tileLayer(
                'https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}',
                {
                    attribution:
                        'Tiles &copy; Esri &mdash; Source: Esri, Maxar, Earthstar Geographics',
                    maxZoom: 18,
                },
            );
            satTiles.addTo(map);
            satTiles.bringToBack();
            baseLayerRef.current = satTiles;

            const labelTiles = L.tileLayer(
                'https://services.arcgisonline.com/ArcGIS/rest/services/Reference/World_Boundaries_and_Places/MapServer/tile/{z}/{y}/{x}',
                {
                    maxZoom: 18,
                    opacity: 0.85,
                },
            );
            labelTiles.addTo(map);
            labelLayerRef.current = labelTiles;
        } else {
            const cartoTiles = L.tileLayer(
                'https://{s}.basemaps.cartocdn.com/light_all/{z}/{x}/{y}{r}.png',
                {
                    attribution: '&copy; OpenStreetMap &copy; CARTO',
                    subdomains: 'abcd',
                    maxZoom: 19,
                },
            );
            cartoTiles.addTo(map);
            cartoTiles.bringToBack();
            baseLayerRef.current = cartoTiles;
        }

        if (geoJsonLayerRef.current) {
            geoJsonLayerRef.current.bringToFront();
        }
    }, [mapMode]);

    // Update styling polygon & animasi pergerakan distribusi saat `flows` atau `geoJsonReady` berubah
    useEffect(() => {
        if (geoJsonLayerRef.current) {
            geoJsonLayerRef.current.setStyle((feature) => {
                const code = String(feature?.properties?.KDPKAB ?? '');
                const isOrigin = activeRegionCodes.originCodes.has(code);
                const isDest = activeRegionCodes.destCodes.has(code);

                if (isOrigin && isDest) {
                    return {
                        color: '#facc15',
                        weight: 3,
                        fillColor: '#10b981',
                        fillOpacity: 0.65,
                    };
                }
                if (isOrigin) {
                    return {
                        color: '#34d399',
                        weight: 2.5,
                        fillColor: '#10b981',
                        fillOpacity: 0.55,
                    };
                }
                if (isDest) {
                    return {
                        color: '#fef08a',
                        weight: 2.5,
                        fillColor: '#facc15',
                        fillOpacity: 0.5,
                    };
                }
                if (code === defaultHub.code) {
                    return {
                        color: '#34d399',
                        weight: 2.2,
                        fillColor: '#10b981',
                        fillOpacity: 0.55,
                    };
                }
                return {
                    color: '#94a3b8',
                    weight: 0.5,
                    fillColor: '#e2e8f0',
                    fillOpacity: 0.18,
                };
            });

            // Pastikan batas wilayah asal & tujuan tampil di atas poligon lain, namun di bawah garis aliran
            geoJsonLayerRef.current.eachLayer((lyr) => {
                const f = (lyr as L.Path & { feature?: GeoJSON.Feature }).feature;
                const code = String(f?.properties?.KDPKAB ?? '');
                if (
                    code === defaultHub.code ||
                    activeRegionCodes.originCodes.has(code) ||
                    activeRegionCodes.destCodes.has(code)
                ) {
                    if ('bringToFront' in lyr && typeof lyr.bringToFront === 'function') {
                        lyr.bringToFront();
                    }
                }
            });
        }

        const layerGroup = flowLayerRef.current;
        if (!layerGroup) {
            return;
        }
        layerGroup.clearLayers();

        // Marker pusat Indramayu
        const hubMarker = L.circleMarker([defaultHub.lat, defaultHub.lng], {
            radius: 8,
            color: '#064e3b',
            weight: 2.5,
            fillColor: '#10b981',
            fillOpacity: 1,
        }).bindPopup(
            `<div style="font-size:12px"><strong>${defaultHub.name}</strong><br/>Pusat / Hub Distribusi (${defaultHub.province_name})</div>`,
        );
        layerGroup.addLayer(hubMarker);

        if (flows.length === 0) {
            return;
        }

        interface AnimatedParticle {
            curve: [number, number][];
            markers: L.CircleMarker[];
            speed: number;
            offset: number;
        }

        const particles: AnimatedParticle[] = [];

        for (const flow of flows) {
            const isOut = flow.direction === 'out';
            const strokeColor = isOut ? '#facc15' : '#22d3ee';
            const glowColor = isOut ? '#fef08a' : '#a5f3fc';
            const popupTitleColor = isOut ? '#b45309' : '#0e7490';

            const curve = buildBezierCurve(
                [flow.origin.lat, flow.origin.lng],
                [flow.destination.lat, flow.destination.lng],
                48,
            );

            // Casing gelap di bawah garis agar sangat kontras di atas peta satelit maupun standar
            const casingLine = L.polyline(curve, {
                color: '#0f172a',
                weight: 6,
                opacity: 0.65,
                interactive: false,
            });
            layerGroup.addLayer(casingLine);

            // Garis utama cerah + putus-putus
            const baseLine = L.polyline(curve, {
                color: strokeColor,
                weight: 3,
                opacity: 0.95,
                dashArray: '8, 6',
            });

            const popupHtml = `
                <div style="font-size:12px;min-width:190px;">
                    <div style="font-weight:700;color:${popupTitleColor};margin-bottom:4px;">
                        ${flow.commodity_name} (${isOut ? 'Distribusi Keluar' : 'Distribusi Masuk'})
                    </div>
                    <div><strong>Asal:</strong> ${flow.origin.name}</div>
                    <div><strong>Tujuan:</strong> ${flow.destination.name}</div>
                    <div><strong>Total Volume:</strong> ${flow.total_volume.toLocaleString('id-ID')} ${flow.unit}</div>
                    <div><strong>Frekuensi:</strong> ${flow.trip_count} pengiriman</div>
                    ${flow.latest_date ? `<div><strong>Terakhir:</strong> ${flow.latest_date}</div>` : ''}
                </div>
            `;

            baseLine.bindPopup(popupHtml);
            baseLine.bindTooltip(
                `${flow.commodity_name}: ${flow.origin.name} → ${flow.destination.name} (${flow.total_volume.toLocaleString('id-ID')} ${flow.unit})`,
                { sticky: true },
            );
            layerGroup.addLayer(baseLine);

            // Marker titik tujuan / asal non-hub
            const targetPoint = isOut ? flow.destination : flow.origin;
            const targetMarker = L.circleMarker(
                [targetPoint.lat, targetPoint.lng],
                {
                    radius: 6.5,
                    color: '#0f172a',
                    weight: 2,
                    fillColor: strokeColor,
                    fillOpacity: 1,
                },
            ).bindPopup(popupHtml);
            layerGroup.addLayer(targetMarker);

            // 2 partikel bergerak sepanjang kurva dari origin -> destination
            const dot1 = L.circleMarker(curve[0], {
                radius: 5,
                color: '#0f172a',
                weight: 1.5,
                fillColor: strokeColor,
                fillOpacity: 1,
                interactive: false,
            });
            const dot2 = L.circleMarker(curve[Math.floor(curve.length / 2)], {
                radius: 4,
                color: '#0f172a',
                weight: 1.2,
                fillColor: glowColor,
                fillOpacity: 0.95,
                interactive: false,
            });

            layerGroup.addLayer(dot1);
            layerGroup.addLayer(dot2);

            particles.push({
                curve,
                markers: [dot1, dot2],
                speed: 0.0045,
                offset: Math.random(),
            });
        }

        let animFrameId = 0;
        let progress = 0;

        const animate = () => {
            progress = (progress + 1) % 100000;
            for (const p of particles) {
                const len = p.curve.length - 1;
                p.markers.forEach((m, idx) => {
                    const phase = (progress * p.speed + p.offset + idx * 0.5) % 1;
                    const exactIdx = phase * len;
                    const i0 = Math.floor(exactIdx);
                    const i1 = Math.min(len, i0 + 1);
                    const frac = exactIdx - i0;
                    const lat =
                        p.curve[i0][0] +
                        (p.curve[i1][0] - p.curve[i0][0]) * frac;
                    const lng =
                        p.curve[i0][1] +
                        (p.curve[i1][1] - p.curve[i0][1]) * frac;
                    m.setLatLng([lat, lng]);
                });
            }
            animFrameId = requestAnimationFrame(animate);
        };

        animFrameId = requestAnimationFrame(animate);

        // Otomatis sesuaikan zoom jika semua rute di sekitar Jawa atau seluruh Indonesia
        if (flows.length > 0 && mapRef.current) {
            const latLngs: [number, number][] = [
                [defaultHub.lat, defaultHub.lng],
            ];
            for (const f of flows) {
                latLngs.push([f.origin.lat, f.origin.lng]);
                latLngs.push([f.destination.lat, f.destination.lng]);
            }
            const bounds = L.latLngBounds(latLngs);
            mapRef.current.fitBounds(bounds, {
                padding: [45, 45],
                maxZoom: 8,
            });
        }

        return () => {
            if (animFrameId) {
                cancelAnimationFrame(animFrameId);
            }
        };
    }, [flows, defaultHub, activeRegionCodes, geoJsonReady]);

    const activeCommodityName =
        commodities.find((c) => String(c.id) === selectedCommodity)?.name ??
        'Komoditas Terpilih';

    return (
        <div className="flex min-h-screen flex-col bg-[#eef3f6] dark:bg-slate-950">
            <Head title="Peta Distribusi Pangan Nasional" />
            <PortalNavbar activePage="distribusi-pangan" />

            <main className="mx-auto max-w-7xl space-y-6 px-4 py-6 sm:px-6 lg:px-8">
                {/* Header & Filter */}
                <div className="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-xs dark:border-slate-800 dark:bg-slate-900">
                    <div className="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
                        <div>
                            <div className="inline-flex items-center gap-2 rounded-full bg-emerald-50 px-3 py-1 text-xs font-bold text-[#006565] dark:bg-emerald-950/60 dark:text-emerald-400">
                                <Navigation className="h-3.5 w-3.5" />
                                Peta Pergerakan Distribusi Pangan Se-Indonesia
                            </div>
                            <h1 className="mt-2 text-xl font-extrabold tracking-tight text-slate-900 sm:text-2xl dark:text-white">
                                Distribusi Komoditas Pangan Kabupaten Indramayu
                            </h1>
                            <p className="mt-1 text-sm text-slate-600 dark:text-slate-400">
                                Visualisasi animasi arus keluar &amp; masuk
                                komoditas pangan antar kabupaten/kota di
                                Indonesia sesuai filter aktif.
                            </p>
                        </div>

                        <div className="flex flex-wrap items-center gap-2.5">
                            <Select
                                value={selectedCommodity}
                                onValueChange={(v) => {
                                    setSelectedCommodity(v);
                                    applyFilter(v, selectedDirection);
                                }}
                            >
                                <SelectTrigger className="w-[220px]">
                                    <SelectValue placeholder="Pilih Komoditas" />
                                </SelectTrigger>
                                <SelectContent className="max-h-72">
                                    {commodities.map((c) => (
                                        <SelectItem
                                            key={c.id}
                                            value={String(c.id)}
                                        >
                                            {c.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>

                            <Select
                                value={selectedDirection}
                                onValueChange={(v) => {
                                    const dir = v as 'all' | 'out' | 'in';
                                    setSelectedDirection(dir);
                                    applyFilter(selectedCommodity, dir);
                                }}
                            >
                                <SelectTrigger className="w-[190px]">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">
                                        Semua Arus (Keluar &amp; Masuk)
                                    </SelectItem>
                                    <SelectItem value="out">
                                        Keluar dari Indramayu
                                    </SelectItem>
                                    <SelectItem value="in">
                                        Masuk ke Indramayu
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                        </div>
                    </div>
                </div>

                {/* Summary Cards */}
                <div className="grid grid-cols-2 gap-4 lg:grid-cols-4">
                    <Card>
                        <CardContent className="flex items-center justify-between pt-5">
                            <div>
                                <p className="text-xs text-muted-foreground">
                                    Komoditas Aktif
                                </p>
                                <p className="mt-1 text-base font-bold">
                                    {activeCommodityName}
                                </p>
                                <p className="text-xs text-muted-foreground">
                                    {statistics.total_routes} rute aktif
                                </p>
                            </div>
                            <Package className="h-7 w-7 text-emerald-600" />
                        </CardContent>
                    </Card>

                    <Card>
                        <CardContent className="flex items-center justify-between pt-5">
                            <div>
                                <p className="text-xs text-muted-foreground">
                                    Distribusi Keluar
                                </p>
                                <p className="mt-1 text-xl font-bold text-emerald-600">
                                    {statistics.total_out_volume.toLocaleString(
                                        'id-ID',
                                    )}
                                </p>
                                <p className="text-xs text-muted-foreground">
                                    Dari Indramayu ke luar daerah
                                </p>
                            </div>
                            <ArrowUpRight className="h-7 w-7 text-emerald-600" />
                        </CardContent>
                    </Card>

                    <Card>
                        <CardContent className="flex items-center justify-between pt-5">
                            <div>
                                <p className="text-xs text-muted-foreground">
                                    Distribusi Masuk
                                </p>
                                <p className="mt-1 text-xl font-bold text-amber-600">
                                    {statistics.total_in_volume.toLocaleString(
                                        'id-ID',
                                    )}
                                </p>
                                <p className="text-xs text-muted-foreground">
                                    Pasokan masuk ke Indramayu
                                </p>
                            </div>
                            <ArrowDownLeft className="h-7 w-7 text-amber-600" />
                        </CardContent>
                    </Card>

                    <Card>
                        <CardContent className="flex items-center justify-between pt-5">
                            <div>
                                <p className="text-xs text-muted-foreground">
                                    Kab/Kota Terhubung
                                </p>
                                <p className="mt-1 text-xl font-bold">
                                    {statistics.unique_regions} Wilayah
                                </p>
                                <p className="text-xs text-muted-foreground">
                                    {statistics.total_trips} total pengiriman
                                </p>
                            </div>
                            <Globe2 className="h-7 w-7 text-blue-600" />
                        </CardContent>
                    </Card>
                </div>

                {/* Peta Interaktif Indonesia */}
                <Card
                    ref={mapCardRef}
                    className={`overflow-hidden ${isFullscreen ? 'fixed inset-0 z-[9999] flex h-screen w-screen flex-col gap-0 rounded-none border-0 bg-background' : ''}`}
                >
                    <CardHeader className="flex flex-col gap-3 border-b pb-3 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <CardTitle className="flex items-center gap-2 text-base">
                                <Route className="h-4 w-4 text-emerald-600" />
                                Peta Aliran Distribusi ({activeCommodityName})
                            </CardTitle>
                            <div className="mt-1 flex flex-wrap items-center gap-3 text-xs text-muted-foreground">
                                <span className="inline-flex items-center gap-1.5">
                                    <span className="h-2.5 w-2.5 rounded-sm border border-emerald-300 bg-emerald-500" />
                                    Wilayah Asal
                                </span>
                                <span className="inline-flex items-center gap-1.5">
                                    <span className="h-2.5 w-2.5 rounded-sm border border-yellow-200 bg-yellow-400" />
                                    Wilayah Tujuan
                                </span>
                                <span className="inline-flex items-center gap-1.5">
                                    <span className="h-2.5 w-2.5 rounded-full border border-slate-900 bg-yellow-400" />
                                    Arus Keluar
                                </span>
                                <span className="inline-flex items-center gap-1.5">
                                    <span className="h-2.5 w-2.5 rounded-full border border-slate-900 bg-cyan-400" />
                                    Arus Masuk
                                </span>
                            </div>
                        </div>

                        <div className="flex flex-wrap items-center gap-2">
                            <div className="inline-flex rounded-md border bg-muted/40 p-0.5">
                                <Button
                                    type="button"
                                    variant={
                                        mapMode === 'standard'
                                            ? 'default'
                                            : 'ghost'
                                    }
                                    size="sm"
                                    className="h-7 px-2.5 text-xs"
                                    onClick={() => setMapMode('standard')}
                                >
                                    <Layers className="mr-1.5 h-3.5 w-3.5" />
                                    Peta Standar
                                </Button>
                                <Button
                                    type="button"
                                    variant={
                                        mapMode === 'satellite'
                                            ? 'default'
                                            : 'ghost'
                                    }
                                    size="sm"
                                    className="h-7 px-2.5 text-xs"
                                    onClick={() => setMapMode('satellite')}
                                >
                                    <Globe2 className="mr-1.5 h-3.5 w-3.5" />
                                    Satelit
                                </Button>
                            </div>
                            <Button
                                variant="outline"
                                size="sm"
                                onClick={focusJava}
                            >
                                <MapPin className="mr-1.5 h-3.5 w-3.5" />
                                Fokus Jawa
                            </Button>
                            <Button
                                variant="outline"
                                size="sm"
                                onClick={focusIndonesia}
                            >
                                <Globe2 className="mr-1.5 h-3.5 w-3.5" />
                                Seluruh Indonesia
                            </Button>
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                onClick={toggleFullscreen}
                            >
                                {isFullscreen ? (
                                    <>
                                        <Minimize2 className="mr-1.5 h-3.5 w-3.5" />
                                        Keluar Fullscreen
                                    </>
                                ) : (
                                    <>
                                        <Maximize2 className="mr-1.5 h-3.5 w-3.5" />
                                        Fullscreen
                                    </>
                                )}
                            </Button>
                        </div>
                    </CardHeader>

                    <CardContent
                        className={`relative p-0 ${isFullscreen ? 'min-h-0 flex-1' : ''}`}
                    >
                        <div
                            ref={mapContainerRef}
                            className={`z-10 w-full ${mapMode === 'satellite' ? 'bg-slate-900' : 'bg-slate-100'} ${isFullscreen ? 'h-[calc(100vh-88px)]' : 'h-[500px] md:h-[580px]'}`}
                        />

                        {flows.length > 0 && (
                            <div className="absolute bottom-3 left-3 z-20 w-72 max-w-[calc(100%-1.5rem)] rounded-xl border border-slate-200/90 bg-white/95 shadow-xl backdrop-blur-md dark:border-slate-700 dark:bg-slate-900/95">
                                <button
                                    type="button"
                                    onClick={() => setLegendOpen((v) => !v)}
                                    className="flex w-full items-center justify-between border-b border-slate-200/70 px-3 py-2 text-left dark:border-slate-800"
                                >
                                    <div className="min-w-0">
                                        <p className="truncate text-xs font-bold text-slate-900 dark:text-white">
                                            Legenda: {activeCommodityName}
                                        </p>
                                        <p className="text-[10px] text-muted-foreground">
                                            {legendSummary.origins.length} Asal •{' '}
                                            {legendSummary.destinations.length}{' '}
                                            Tujuan
                                        </p>
                                    </div>
                                    <span className="ml-2 rounded bg-muted px-1.5 py-0.5 text-[10px] font-semibold">
                                        {legendOpen ? 'Tutup' : 'Buka'}
                                    </span>
                                </button>

                                {legendOpen && (
                                    <div className="max-h-60 space-y-2.5 overflow-y-auto p-3 text-xs">
                                        <div>
                                            <div className="mb-1 flex items-center gap-1.5 text-[11px] font-bold text-emerald-700 dark:text-emerald-400">
                                                <span className="h-2.5 w-2.5 rounded-sm border border-emerald-300 bg-emerald-500" />
                                                Kota / Kab. Asal (
                                                {legendSummary.origins.length})
                                            </div>
                                            <ul className="space-y-1">
                                                {legendSummary.origins.map(
                                                    (item) => (
                                                        <li key={item.code}>
                                                            <button
                                                                type="button"
                                                                onClick={() =>
                                                                    mapRef.current?.flyTo(
                                                                        [
                                                                            item.lat,
                                                                            item.lng,
                                                                        ],
                                                                        8,
                                                                        {
                                                                            duration: 0.8,
                                                                        },
                                                                    )
                                                                }
                                                                className="flex w-full items-center justify-between rounded px-1.5 py-1 text-left transition hover:bg-emerald-50 dark:hover:bg-emerald-950/40"
                                                            >
                                                                <span className="truncate font-medium text-slate-800 dark:text-slate-200">
                                                                    {item.name}
                                                                </span>
                                                                <span className="ml-2 shrink-0 text-[10px] text-muted-foreground">
                                                                    {item.totalVolume >
                                                                    0
                                                                        ? `${item.totalVolume.toLocaleString('id-ID')} ${item.unit}`
                                                                        : `${item.tripCount}x`}
                                                                </span>
                                                            </button>
                                                        </li>
                                                    ),
                                                )}
                                            </ul>
                                        </div>

                                        <div className="border-t border-slate-200/70 pt-2 dark:border-slate-800">
                                            <div className="mb-1 flex items-center gap-1.5 text-[11px] font-bold text-amber-700 dark:text-yellow-400">
                                                <span className="h-2.5 w-2.5 rounded-sm border border-yellow-200 bg-yellow-400" />
                                                Kota / Kab. Tujuan (
                                                {
                                                    legendSummary.destinations
                                                        .length
                                                }
                                                )
                                            </div>
                                            <ul className="space-y-1">
                                                {legendSummary.destinations.map(
                                                    (item) => (
                                                        <li key={item.code}>
                                                            <button
                                                                type="button"
                                                                onClick={() =>
                                                                    mapRef.current?.flyTo(
                                                                        [
                                                                            item.lat,
                                                                            item.lng,
                                                                        ],
                                                                        8,
                                                                        {
                                                                            duration: 0.8,
                                                                        },
                                                                    )
                                                                }
                                                                className="flex w-full items-center justify-between rounded px-1.5 py-1 text-left transition hover:bg-yellow-50 dark:hover:bg-yellow-950/30"
                                                            >
                                                                <span className="truncate font-medium text-slate-800 dark:text-slate-200">
                                                                    {item.name}
                                                                </span>
                                                                <span className="ml-2 shrink-0 text-[10px] text-muted-foreground">
                                                                    {item.totalVolume >
                                                                    0
                                                                        ? `${item.totalVolume.toLocaleString('id-ID')} ${item.unit}`
                                                                        : `${item.tripCount}x`}
                                                                </span>
                                                            </button>
                                                        </li>
                                                    ),
                                                )}
                                            </ul>
                                        </div>
                                    </div>
                                )}
                            </div>
                        )}

                        {flows.length === 0 && (
                            <div className="pointer-events-none absolute inset-x-0 bottom-4 z-20 mx-auto max-w-md rounded-xl border bg-white/95 px-4 py-3 text-center shadow-lg backdrop-blur dark:bg-slate-900/95">
                                <p className="text-xs font-semibold text-slate-800 dark:text-slate-200">
                                    Belum ada catatan pergerakan distribusi
                                    untuk filter ini.
                                </p>
                                <p className="mt-0.5 text-[11px] text-muted-foreground">
                                    Tambahkan data keluar/masuk komoditas dari
                                    panel admin agar animasi rute tampil di peta.
                                </p>
                            </div>
                        )}
                    </CardContent>
                </Card>

                {/* Tabel Rincian Rute & Riwayat */}
                <Card>
                    <CardHeader className="pb-3">
                        <CardTitle className="flex items-center gap-2 text-base">
                            <Truck className="h-4 w-4 text-emerald-600" />
                            Rincian Pergerakan Distribusi Pangan Terbaru
                        </CardTitle>
                    </CardHeader>
                    <CardContent>
                        {recentLogs.length === 0 ? (
                            <p className="py-8 text-center text-sm text-muted-foreground">
                                Belum ada riwayat distribusi pangan untuk
                                komoditas ini.
                            </p>
                        ) : (
                            <div className="overflow-x-auto">
                                <table className="w-full border-collapse text-sm">
                                    <thead>
                                        <tr className="border-b bg-muted/50 text-left text-xs font-semibold uppercase">
                                            <th className="px-3 py-2.5">
                                                Komoditas
                                            </th>
                                            <th className="px-3 py-2.5">
                                                Arah
                                            </th>
                                            <th className="px-3 py-2.5">
                                                Asal
                                            </th>
                                            <th className="px-3 py-2.5">
                                                Tujuan
                                            </th>
                                            <th className="px-3 py-2.5 text-right">
                                                Volume
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y">
                                        {recentLogs.map((log) => (
                                            <tr
                                                key={log.id}
                                                className="hover:bg-muted/30"
                                            >
                                                <td className="px-3 py-2 font-medium">
                                                    {log.commodity_name}
                                                </td>
                                                <td className="px-3 py-2">
                                                    {log.direction === 'out' ? (
                                                        <Badge className="bg-emerald-100 text-emerald-800 hover:bg-emerald-100">
                                                            Keluar
                                                        </Badge>
                                                    ) : (
                                                        <Badge className="bg-amber-100 text-amber-800 hover:bg-amber-100">
                                                            Masuk
                                                        </Badge>
                                                    )}
                                                </td>
                                                <td className="px-3 py-2">
                                                    <div>{log.origin_name}</div>
                                                    <div className="text-[11px] text-muted-foreground">
                                                        {log.origin_province}
                                                    </div>
                                                </td>
                                                <td className="px-3 py-2">
                                                    <div>
                                                        {log.destination_name}
                                                    </div>
                                                    <div className="text-[11px] text-muted-foreground">
                                                        {
                                                            log.destination_province
                                                        }
                                                    </div>
                                                </td>
                                                <td className="px-3 py-2 text-right font-semibold tabular-nums">
                                                    {log.volume > 0
                                                        ? `${log.volume.toLocaleString('id-ID')} ${log.unit}`
                                                        : '-'}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        )}
                    </CardContent>
                </Card>
            </main>

            <PortalFooter />
        </div>
    );
}
