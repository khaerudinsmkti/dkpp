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
    Search,
    Truck,
} from 'lucide-react';
import React, { useEffect, useMemo, useRef, useState } from 'react';

import PortalFooter from '@/components/portal-footer';
import PortalNavbar from '@/components/portal-navbar';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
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

    const [tableSearch, setTableSearch] = useState('');

    const activeCommodity = useMemo(
        () => commodities.find((c) => String(c.id) === selectedCommodity),
        [commodities, selectedCommodity],
    );
    const activeCommodityName = activeCommodity?.name ?? 'Komoditas Terpilih';
    const activeCommodityUnit = activeCommodity?.unit ?? '';

    const filteredRecentLogs = useMemo(() => {
        const q = tableSearch.trim().toLowerCase();
        if (!q) return recentLogs;
        return recentLogs.filter(
            (log) =>
                log.commodity_name.toLowerCase().includes(q) ||
                log.origin_name.toLowerCase().includes(q) ||
                log.origin_province.toLowerCase().includes(q) ||
                log.destination_name.toLowerCase().includes(q) ||
                log.destination_province.toLowerCase().includes(q),
        );
    }, [recentLogs, tableSearch]);

    return (
        <div className="flex min-h-screen flex-col bg-[#eef3f6] text-slate-900 dark:bg-slate-950 dark:text-slate-100">
            <Head title="Peta Distribusi Pangan Nasional - DKPP Kabupaten Indramayu" />
            <PortalNavbar activePage="distribusi-pangan" />

            <main className="mx-auto flex w-full max-w-7xl flex-1 flex-col gap-6 px-4 py-6 sm:px-6 lg:px-8">
                {/* HERO BANNER */}
                <section className="relative overflow-hidden rounded-3xl bg-gradient-to-br from-[#004f4f] via-[#006565] to-emerald-700 p-6 text-white shadow-lg sm:p-8">
                    <div
                        aria-hidden="true"
                        className="pointer-events-none absolute -top-24 -right-24 h-64 w-64 rounded-full bg-emerald-400/15 blur-3xl"
                    />
                    <div
                        aria-hidden="true"
                        className="pointer-events-none absolute -bottom-24 -left-16 h-56 w-56 rounded-full bg-teal-300/15 blur-3xl"
                    />

                    <div className="relative z-10 flex flex-col gap-5 lg:flex-row lg:items-center lg:justify-between">
                        <div className="max-w-2xl space-y-2">
                            <div className="inline-flex items-center gap-2 rounded-full bg-white/15 px-3 py-1 text-[11px] font-bold tracking-wider uppercase backdrop-blur-xs">
                                <Navigation className="size-3.5 text-emerald-200" />
                                Pemantauan Arus &amp; Logistik Pangan Nasional
                            </div>
                            <h1 className="text-2xl font-black tracking-tight sm:text-3xl">
                                Distribusi Komoditas Pangan Kabupaten Indramayu
                            </h1>
                            <p className="text-sm text-emerald-50/90">
                                Visualisasi interaktif pergerakan pasokan keluar
                                dan masuk komoditas pangan antar kabupaten/kota
                                se-Indonesia secara real-time.
                            </p>
                        </div>

                        <div className="flex flex-col gap-2 rounded-2xl border border-white/15 bg-white/12 p-3 backdrop-blur-md sm:flex-row sm:items-center">
                            <div className="space-y-1">
                                <span className="block text-[10px] font-bold tracking-wider text-emerald-100 uppercase">
                                    Komoditas
                                </span>
                                <Select
                                    value={selectedCommodity}
                                    onValueChange={(v) => {
                                        setSelectedCommodity(v);
                                        applyFilter(v, selectedDirection);
                                    }}
                                >
                                    <SelectTrigger className="h-9 w-full border-white/25 bg-white text-xs font-extrabold text-[#006565] sm:w-[210px]">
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
                            </div>

                            <div className="space-y-1">
                                <span className="block text-[10px] font-bold tracking-wider text-emerald-100 uppercase">
                                    Arah Distribusi
                                </span>
                                <Select
                                    value={selectedDirection}
                                    onValueChange={(v) => {
                                        const dir = v as 'all' | 'out' | 'in';
                                        setSelectedDirection(dir);
                                        applyFilter(selectedCommodity, dir);
                                    }}
                                >
                                    <SelectTrigger className="h-9 w-full border-white/25 bg-white text-xs font-extrabold text-[#006565] sm:w-[195px]">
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
                </section>

                {/* KPI SUMMARY CARDS */}
                <section className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <Card className="border-teal-200/80 bg-white shadow-xs transition hover:shadow-sm dark:border-slate-800 dark:bg-slate-900">
                        <CardContent className="flex items-center gap-3.5 p-4">
                            <div className="flex size-12 shrink-0 items-center justify-center overflow-hidden rounded-2xl bg-[#006565] text-white shadow-xs">
                                {activeCommodity?.image_url ? (
                                    <img
                                        src={activeCommodity.image_url}
                                        alt={activeCommodityName}
                                        className="h-full w-full bg-white object-contain p-1"
                                    />
                                ) : (
                                    <Package className="size-5" />
                                )}
                            </div>
                            <div className="min-w-0">
                                <div className="text-[11px] font-bold tracking-wider text-slate-500 uppercase">
                                    Komoditas Aktif
                                </div>
                                <div className="truncate text-lg font-black text-[#006565] dark:text-emerald-400">
                                    {activeCommodityName}
                                </div>
                                <div className="text-[11px] text-slate-500">
                                    {statistics.total_routes} rute distribusi
                                    aktif
                                </div>
                            </div>
                        </CardContent>
                    </Card>

                    <Card className="border-emerald-200/80 bg-white shadow-xs transition hover:shadow-sm dark:border-slate-800 dark:bg-slate-900">
                        <CardContent className="flex items-center gap-3.5 p-4">
                            <div className="flex size-12 shrink-0 items-center justify-center rounded-2xl bg-emerald-600 text-white shadow-xs">
                                <ArrowUpRight className="size-6" />
                            </div>
                            <div className="min-w-0">
                                <div className="text-[11px] font-bold tracking-wider text-slate-500 uppercase">
                                    Distribusi Keluar
                                </div>
                                <div className="text-2xl font-black text-emerald-700 tabular-nums dark:text-emerald-400">
                                    {statistics.total_out_volume.toLocaleString(
                                        'id-ID',
                                    )}{' '}
                                    {activeCommodityUnit && (
                                        <span className="text-xs font-bold text-slate-500">
                                            {activeCommodityUnit}
                                        </span>
                                    )}
                                </div>
                                <div className="text-[11px] text-slate-500">
                                    Dari Indramayu ke luar daerah
                                </div>
                            </div>
                        </CardContent>
                    </Card>

                    <Card className="border-amber-200/80 bg-white shadow-xs transition hover:shadow-sm dark:border-slate-800 dark:bg-slate-900">
                        <CardContent className="flex items-center gap-3.5 p-4">
                            <div className="flex size-12 shrink-0 items-center justify-center rounded-2xl bg-amber-500 text-white shadow-xs">
                                <ArrowDownLeft className="size-6" />
                            </div>
                            <div className="min-w-0">
                                <div className="text-[11px] font-bold tracking-wider text-slate-500 uppercase">
                                    Distribusi Masuk
                                </div>
                                <div className="text-2xl font-black text-amber-700 tabular-nums dark:text-amber-400">
                                    {statistics.total_in_volume.toLocaleString(
                                        'id-ID',
                                    )}{' '}
                                    {activeCommodityUnit && (
                                        <span className="text-xs font-bold text-slate-500">
                                            {activeCommodityUnit}
                                        </span>
                                    )}
                                </div>
                                <div className="text-[11px] text-slate-500">
                                    Pasokan masuk ke Indramayu
                                </div>
                            </div>
                        </CardContent>
                    </Card>

                    <Card className="border-sky-200/80 bg-white shadow-xs transition hover:shadow-sm dark:border-slate-800 dark:bg-slate-900">
                        <CardContent className="flex items-center gap-3.5 p-4">
                            <div className="flex size-12 shrink-0 items-center justify-center rounded-2xl bg-sky-600 text-white shadow-xs">
                                <Globe2 className="size-5" />
                            </div>
                            <div className="min-w-0">
                                <div className="text-[11px] font-bold tracking-wider text-slate-500 uppercase">
                                    Kab/Kota Terhubung
                                </div>
                                <div className="text-2xl font-black text-sky-700 tabular-nums dark:text-sky-400">
                                    {statistics.unique_regions}{' '}
                                    <span className="text-xs font-bold text-slate-500">
                                        Wilayah
                                    </span>
                                </div>
                                <div className="text-[11px] text-slate-500">
                                    {statistics.total_trips} total pengiriman
                                    tercatat
                                </div>
                            </div>
                        </CardContent>
                    </Card>
                </section>

                {/* PETA INTERAKTIF INDONESIA */}
                <Card
                    ref={mapCardRef}
                    className={`overflow-hidden border-slate-200/90 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900 ${
                        isFullscreen
                            ? 'fixed inset-0 z-[9999] flex h-screen w-screen flex-col gap-0 rounded-none border-0'
                            : 'rounded-2xl'
                    }`}
                >
                    <CardHeader className="flex flex-col gap-3 border-b border-slate-200/80 bg-slate-50/80 px-4 py-3.5 sm:flex-row sm:items-center sm:justify-between dark:border-slate-800 dark:bg-slate-900/80">
                        <div className="flex items-start gap-2.5">
                            <div className="mt-0.5 flex size-9 shrink-0 items-center justify-center rounded-xl bg-[#006565] text-white shadow-xs">
                                <Route className="size-4" />
                            </div>
                            <div>
                                <CardTitle className="text-sm font-extrabold text-slate-900 sm:text-base dark:text-white">
                                    Peta Aliran Distribusi —{' '}
                                    <span className="text-[#006565] dark:text-emerald-400">
                                        {activeCommodityName}
                                    </span>
                                </CardTitle>
                                <div className="mt-1.5 flex flex-wrap items-center gap-2 text-[11px] font-medium text-slate-600 dark:text-slate-400">
                                    <span className="inline-flex items-center gap-1.5 rounded-full border border-emerald-200 bg-emerald-50/80 px-2 py-0.5 text-emerald-800 dark:border-emerald-800 dark:bg-emerald-950/50 dark:text-emerald-300">
                                        <span className="size-2 rounded-xs bg-emerald-500" />
                                        Wilayah Asal
                                    </span>
                                    <span className="inline-flex items-center gap-1.5 rounded-full border border-amber-200 bg-amber-50/80 px-2 py-0.5 text-amber-800 dark:border-amber-800 dark:bg-amber-950/50 dark:text-amber-300">
                                        <span className="size-2 rounded-xs bg-yellow-400" />
                                        Wilayah Tujuan
                                    </span>
                                    <span className="inline-flex items-center gap-1.5 rounded-full border border-slate-200 bg-white px-2 py-0.5 dark:border-slate-700 dark:bg-slate-800">
                                        <span className="size-2 rounded-full bg-yellow-400 ring-1 ring-slate-700" />
                                        Arus Keluar
                                    </span>
                                    <span className="inline-flex items-center gap-1.5 rounded-full border border-slate-200 bg-white px-2 py-0.5 dark:border-slate-700 dark:bg-slate-800">
                                        <span className="size-2 rounded-full bg-cyan-400 ring-1 ring-slate-700" />
                                        Arus Masuk
                                    </span>
                                </div>
                            </div>
                        </div>

                        <div className="flex flex-wrap items-center gap-1.5">
                            <div className="flex rounded-lg border border-slate-200 bg-white p-0.5 text-[11px] dark:border-slate-700 dark:bg-slate-800">
                                <button
                                    type="button"
                                    onClick={() => setMapMode('standard')}
                                    className={`flex items-center gap-1 rounded-md px-2.5 py-1 font-bold transition ${
                                        mapMode === 'standard'
                                            ? 'bg-[#006565] text-white shadow-2xs'
                                            : 'text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-700'
                                    }`}
                                >
                                    <Layers className="size-3.5" />
                                    Peta
                                </button>
                                <button
                                    type="button"
                                    onClick={() => setMapMode('satellite')}
                                    className={`flex items-center gap-1 rounded-md px-2.5 py-1 font-bold transition ${
                                        mapMode === 'satellite'
                                            ? 'bg-[#006565] text-white shadow-2xs'
                                            : 'text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-700'
                                    }`}
                                >
                                    <Globe2 className="size-3.5" />
                                    Satelit
                                </button>
                            </div>

                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                onClick={focusJava}
                                className="h-7 gap-1 px-2.5 text-[11px] font-bold"
                            >
                                <MapPin className="size-3.5" />
                                Fokus Jawa
                            </Button>
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                onClick={focusIndonesia}
                                className="h-7 gap-1 px-2.5 text-[11px] font-bold"
                            >
                                <Globe2 className="size-3.5" />
                                Indonesia
                            </Button>
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                onClick={toggleFullscreen}
                                className="h-7 gap-1 px-2.5 text-[11px] font-bold"
                                title={
                                    isFullscreen
                                        ? 'Keluar Fullscreen'
                                        : 'Layar Penuh'
                                }
                            >
                                {isFullscreen ? (
                                    <>
                                        <Minimize2 className="size-3.5" />
                                        Keluar
                                    </>
                                ) : (
                                    <Maximize2 className="size-3.5" />
                                )}
                            </Button>
                        </div>
                    </CardHeader>

                    <CardContent
                        className={`relative isolate z-0 p-0 ${
                            isFullscreen ? 'min-h-0 flex-1' : ''
                        }`}
                    >
                        <div
                            ref={mapContainerRef}
                            className={`z-0 w-full ${
                                mapMode === 'satellite'
                                    ? 'bg-slate-900'
                                    : 'bg-slate-100'
                            } ${
                                isFullscreen
                                    ? 'h-full'
                                    : 'h-[480px] md:h-[560px]'
                            }`}
                        />

                        {flows.length > 0 && (
                            <div className="absolute bottom-3 left-3 z-[400] w-72 max-w-[calc(100%-1.5rem)] overflow-hidden rounded-2xl border border-slate-200/90 bg-white/95 shadow-lg backdrop-blur-md dark:border-slate-700 dark:bg-slate-900/95">
                                <button
                                    type="button"
                                    onClick={() => setLegendOpen((v) => !v)}
                                    className="flex w-full items-center justify-between border-b border-slate-200/70 bg-slate-50/80 px-3.5 py-2.5 text-left transition hover:bg-slate-100/70 dark:border-slate-800 dark:bg-slate-800/60"
                                >
                                    <div className="min-w-0">
                                        <p className="truncate text-xs font-extrabold text-slate-900 dark:text-white">
                                            Legenda: {activeCommodityName}
                                        </p>
                                        <p className="text-[10.5px] text-slate-500 dark:text-slate-400">
                                            {legendSummary.origins.length} Asal
                                            &bull;{' '}
                                            {legendSummary.destinations.length}{' '}
                                            Tujuan
                                        </p>
                                    </div>
                                    <span className="ml-2 rounded-md bg-teal-50 px-2 py-0.5 text-[10px] font-extrabold text-[#006565] dark:bg-teal-950/60 dark:text-teal-300">
                                        {legendOpen ? 'Tutup' : 'Buka'}
                                    </span>
                                </button>

                                {legendOpen && (
                                    <div className="max-h-60 space-y-2.5 overflow-y-auto p-3 text-xs">
                                        <div>
                                            <div className="mb-1.5 flex items-center gap-1.5 text-[11px] font-extrabold text-emerald-700 dark:text-emerald-400">
                                                <span className="size-2.5 rounded-xs border border-emerald-300 bg-emerald-500" />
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
                                                                className="flex w-full items-center justify-between rounded-lg px-2 py-1 text-left transition hover:bg-emerald-50 dark:hover:bg-emerald-950/40"
                                                            >
                                                                <span className="truncate font-semibold text-slate-800 dark:text-slate-200">
                                                                    {item.name}
                                                                </span>
                                                                <span className="ml-2 shrink-0 rounded-full bg-emerald-50 px-1.5 py-0.5 text-[10px] font-bold text-emerald-700 tabular-nums dark:bg-emerald-950/60 dark:text-emerald-300">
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

                                        <div className="border-t border-slate-200/70 pt-2.5 dark:border-slate-800">
                                            <div className="mb-1.5 flex items-center gap-1.5 text-[11px] font-extrabold text-amber-700 dark:text-yellow-400">
                                                <span className="size-2.5 rounded-xs border border-yellow-200 bg-yellow-400" />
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
                                                                className="flex w-full items-center justify-between rounded-lg px-2 py-1 text-left transition hover:bg-amber-50 dark:hover:bg-amber-950/30"
                                                            >
                                                                <span className="truncate font-semibold text-slate-800 dark:text-slate-200">
                                                                    {item.name}
                                                                </span>
                                                                <span className="ml-2 shrink-0 rounded-full bg-amber-50 px-1.5 py-0.5 text-[10px] font-bold text-amber-800 tabular-nums dark:bg-amber-950/60 dark:text-amber-300">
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
                            <div className="pointer-events-none absolute inset-x-0 bottom-4 z-[400] mx-auto max-w-md rounded-2xl border border-slate-200/90 bg-white/95 px-5 py-3.5 text-center shadow-lg backdrop-blur dark:border-slate-700 dark:bg-slate-900/95">
                                <p className="text-xs font-extrabold text-slate-800 dark:text-slate-200">
                                    Belum ada catatan pergerakan distribusi
                                    untuk filter ini.
                                </p>
                                <p className="mt-0.5 text-[11px] text-slate-500 dark:text-slate-400">
                                    Tambahkan data keluar/masuk komoditas dari
                                    panel admin agar animasi rute tampil di
                                    peta.
                                </p>
                            </div>
                        )}
                    </CardContent>
                </Card>

                {/* TABEL RINCIAN RUTE & RIWAYAT */}
                <Card className="overflow-hidden rounded-2xl border-slate-200/90 bg-white shadow-xs dark:border-slate-800 dark:bg-slate-900">
                    <CardHeader className="border-b border-slate-100 pb-4 dark:border-slate-800">
                        <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                            <div className="flex items-center gap-2.5">
                                <div className="flex size-9 shrink-0 items-center justify-center rounded-xl bg-[#006565] text-white shadow-xs">
                                    <Truck className="size-4" />
                                </div>
                                <div>
                                    <CardTitle className="text-base font-extrabold text-slate-900 dark:text-white">
                                        Rincian Pergerakan Distribusi Pangan
                                        Terbaru ({filteredRecentLogs.length}{' '}
                                        Catatan)
                                    </CardTitle>
                                    <p className="text-xs text-slate-500">
                                        Daftar riwayat pengiriman keluar &amp;
                                        pasokan masuk komoditas{' '}
                                        <strong>{activeCommodityName}</strong>.
                                    </p>
                                </div>
                            </div>

                            <div className="relative w-full sm:w-64">
                                <Search className="pointer-events-none absolute top-2.5 left-3 size-4 text-slate-400" />
                                <Input
                                    value={tableSearch}
                                    onChange={(e) =>
                                        setTableSearch(e.target.value)
                                    }
                                    placeholder="Cari daerah asal, tujuan, provinsi..."
                                    className="h-9 pl-9 text-xs"
                                />
                            </div>
                        </div>
                    </CardHeader>

                    <CardContent className="p-0">
                        {filteredRecentLogs.length === 0 ? (
                            <div className="flex flex-col items-center justify-center gap-2 px-4 py-12 text-center">
                                <div className="flex size-12 items-center justify-center rounded-2xl bg-slate-100 text-slate-400 dark:bg-slate-800">
                                    <Truck className="size-5" />
                                </div>
                                <p className="text-sm font-bold text-slate-700 dark:text-slate-300">
                                    Belum ada riwayat distribusi pangan
                                </p>
                                <p className="text-xs text-slate-500">
                                    Tidak ditemukan catatan distribusi untuk
                                    komoditas atau kata kunci yang dipilih.
                                </p>
                            </div>
                        ) : (
                            <div className="overflow-x-auto">
                                <table className="w-full border-collapse text-left text-xs">
                                    <thead>
                                        <tr className="border-b border-teal-200/80 bg-gradient-to-r from-teal-50/95 via-emerald-50/70 to-teal-50/95 text-[11px] font-extrabold tracking-wider text-[#005757] uppercase dark:border-slate-800 dark:from-slate-800/90 dark:via-slate-800/70 dark:to-slate-800/90 dark:text-teal-300">
                                            <th className="w-10 px-3 py-3 text-center">
                                                #
                                            </th>
                                            <th className="px-4 py-3">
                                                Komoditas
                                            </th>
                                            <th className="px-4 py-3">Arah</th>
                                            <th className="px-4 py-3">
                                                Wilayah Asal
                                            </th>
                                            <th className="px-4 py-3">
                                                Wilayah Tujuan
                                            </th>
                                            <th className="px-4 py-3 text-right">
                                                Volume
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-slate-200 dark:divide-slate-800">
                                        {filteredRecentLogs.map((log, idx) => (
                                            <tr
                                                key={log.id}
                                                className="transition-colors hover:bg-slate-50/90 dark:hover:bg-slate-900/60"
                                            >
                                                <td className="px-3 py-3 text-center font-bold text-slate-400">
                                                    {idx + 1}
                                                </td>
                                                <td className="px-4 py-3 font-bold text-slate-900 dark:text-white">
                                                    {log.commodity_name}
                                                </td>
                                                <td className="px-4 py-3 whitespace-nowrap">
                                                    {log.direction === 'out' ? (
                                                        <Badge className="gap-1 border border-emerald-200 bg-emerald-50 text-[10.5px] font-bold text-emerald-700 hover:bg-emerald-50 dark:border-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-300">
                                                            <ArrowUpRight className="size-3" />
                                                            Keluar
                                                        </Badge>
                                                    ) : (
                                                        <Badge className="gap-1 border border-amber-200 bg-amber-50 text-[10.5px] font-bold text-amber-800 hover:bg-amber-50 dark:border-amber-800 dark:bg-amber-950/60 dark:text-amber-300">
                                                            <ArrowDownLeft className="size-3" />
                                                            Masuk
                                                        </Badge>
                                                    )}
                                                </td>
                                                <td className="px-4 py-3">
                                                    <div className="font-semibold text-slate-800 dark:text-slate-200">
                                                        {log.origin_name}
                                                    </div>
                                                    <div className="text-[11px] text-slate-500">
                                                        {log.origin_province}
                                                    </div>
                                                </td>
                                                <td className="px-4 py-3">
                                                    <div className="font-semibold text-slate-800 dark:text-slate-200">
                                                        {log.destination_name}
                                                    </div>
                                                    <div className="text-[11px] text-slate-500">
                                                        {
                                                            log.destination_province
                                                        }
                                                    </div>
                                                </td>
                                                <td className="px-4 py-3 text-right whitespace-nowrap">
                                                    {log.volume > 0 ? (
                                                        <span className="inline-flex items-center rounded-lg bg-teal-50/80 px-2.5 py-1 font-extrabold text-[#006565] tabular-nums dark:bg-teal-950/50 dark:text-teal-300">
                                                            {log.volume.toLocaleString(
                                                                'id-ID',
                                                            )}{' '}
                                                            {log.unit}
                                                        </span>
                                                    ) : (
                                                        <span className="text-slate-400">
                                                            -
                                                        </span>
                                                    )}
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
