import L from 'leaflet';
import 'leaflet/dist/leaflet.css';
import {
    Eye,
    EyeOff,
    Globe,
    Layers,
    Map as MapIcon,
    MapPin,
    Maximize2,
    Minimize2,
    RotateCcw,
    Tag,
} from 'lucide-react';
import React, { useEffect, useMemo, useRef, useState } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';

export interface GpmPhotoItem {
    path: string;
    url: string;
}

export interface GpmActivityItem {
    id: number;
    nama_kegiatan: string;
    tanggal_pelaksanaan: string;
    tanggal_formatted: string;
    bulan: number;
    kecamatan: string;
    desa: string;
    latitude: number | null;
    longitude: number | null;
    has_exact_coords: boolean;
    sumber_dana: string;
    keterangan: string | null;
    dokumentasi: GpmPhotoItem[];
}

interface GpmMapProps {
    activities: GpmActivityItem[];
    selectedActivityId?: number | null;
    onSelectActivity?: (activity: GpmActivityItem | null) => void;
    onOpenGallery?: (activity: GpmActivityItem) => void;
    year?: number;
    selectedKecamatanFilter?: string | null;
}

const INDRAMAYU_CENTER: [number, number] = [-6.42, 108.25];
const DEFAULT_ZOOM = 10.25;

function normalizeKey(str: string): string {
    return (str || '').toUpperCase().replace(/[^A-Z0-9]/g, '');
}

function escapeHtml(str: string): string {
    return String(str || '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;');
}

export default function GpmMap({
    activities,
    selectedActivityId = null,
    onSelectActivity,
    onOpenGallery,
    year,
    selectedKecamatanFilter = null,
}: GpmMapProps) {
    const mapCardRef = useRef<HTMLDivElement>(null);
    const mapContainerRef = useRef<HTMLDivElement>(null);
    const mapInstanceRef = useRef<L.Map | null>(null);
    const onOpenGalleryRef = useRef(onOpenGallery);
    onOpenGalleryRef.current = onOpenGallery;
    const baseTileLayerRef = useRef<L.TileLayer | null>(null);
    const labelTileLayerRef = useRef<L.TileLayer | null>(null);
    const geoJsonLayerRef = useRef<L.GeoJSON | null>(null);
    const kecamatanGeoJsonLayerRef = useRef<L.GeoJSON | null>(null);
    const markersLayerRef = useRef<L.LayerGroup | null>(null);

    const [baseMapMode, setBaseMapMode] = useState<'street' | 'satellite' | 'osm'>('satellite');
    const [showBoundaries, setShowBoundaries] = useState<boolean>(true);
    const [showKecamatanBoundaries, setShowKecamatanBoundaries] = useState<boolean>(true);
    const [showLabels, setShowLabels] = useState<boolean>(false);
    const [isFullscreen, setIsFullscreen] = useState<boolean>(false);
    const [geoJsonData, setGeoJsonData] = useState<any>(null);
    const [kecamatanGeoJsonData, setKecamatanGeoJsonData] = useState<any>(null);

    const filteredActivities = useMemo(() => {
        if (!selectedKecamatanFilter) return activities;
        return activities.filter(
            (a) =>
                a.kecamatan.toUpperCase() ===
                selectedKecamatanFilter.toUpperCase()
        );
    }, [activities, selectedKecamatanFilter]);

    const mappedActivities = useMemo(
        () =>
            filteredActivities.filter(
                (a) =>
                    typeof a.latitude === 'number' &&
                    typeof a.longitude === 'number' &&
                    Number.isFinite(a.latitude) &&
                    Number.isFinite(a.longitude)
            ),
        [filteredActivities]
    );

    // Map activities by normalized "KECAMATAN_DESA" key for village polygon highlighting
    const activitiesByVillageKey = useMemo(() => {
        const map = new Map<string, GpmActivityItem[]>();
        for (const a of filteredActivities) {
            const key = `${normalizeKey(a.kecamatan)}_${normalizeKey(a.desa)}`;
            if (!map.has(key)) {
                map.set(key, []);
            }
            map.get(key)!.push(a);
        }
        return map;
    }, [filteredActivities]);

    // Load Indramayu GeoJSON boundaries (317 villages & 31 kecamatan)
    useEffect(() => {
        let mounted = true;
        fetch('/api/fsva/geojson')
            .then((r) => (r.ok ? r.json() : null))
            .then((data) => {
                if (mounted && data) setGeoJsonData(data);
            })
            .catch(() => {});

        fetch('/api/gpm/kecamatan-geojson')
            .then((r) => (r.ok ? r.json() : null))
            .then((data) => {
                if (mounted && data) setKecamatanGeoJsonData(data);
            })
            .catch(() => {});

        return () => {
            mounted = false;
        };
    }, []);

    // Initialize Leaflet map
    useEffect(() => {
        if (!mapContainerRef.current || mapInstanceRef.current) return;

        const map = L.map(mapContainerRef.current, {
            center: INDRAMAYU_CENTER,
            zoom: DEFAULT_ZOOM,
            zoomSnap: 0.25,
            zoomDelta: 0.5,
            minZoom: 9,
            maxZoom: 18,
            scrollWheelZoom: true,
        });

        const kecPane = map.createPane('kecamatanBoundaryPane');
        kecPane.style.zIndex = '420';
        kecPane.style.pointerEvents = 'none';

        markersLayerRef.current = L.layerGroup().addTo(map);
        mapInstanceRef.current = map;

        return () => {
            map.remove();
            mapInstanceRef.current = null;
            baseTileLayerRef.current = null;
            labelTileLayerRef.current = null;
            geoJsonLayerRef.current = null;
            kecamatanGeoJsonLayerRef.current = null;
            markersLayerRef.current = null;
        };
    }, []);

    // Update base tile layer + reference labels overlay on satellite
    useEffect(() => {
        const map = mapInstanceRef.current;
        if (!map) return;

        if (baseTileLayerRef.current) {
            map.removeLayer(baseTileLayerRef.current);
            baseTileLayerRef.current = null;
        }
        if (labelTileLayerRef.current) {
            map.removeLayer(labelTileLayerRef.current);
            labelTileLayerRef.current = null;
        }

        if (baseMapMode === 'satellite') {
            const satTiles = L.tileLayer(
                'https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}',
                {
                    attribution:
                        'Tiles &copy; Esri &mdash; Maxar, Earthstar Geographics',
                    maxZoom: 18,
                }
            );
            satTiles.addTo(map);
            satTiles.bringToBack();
            baseTileLayerRef.current = satTiles;

            if (showLabels) {
                const refLabels = L.tileLayer(
                    'https://services.arcgisonline.com/ArcGIS/rest/services/Reference/World_Boundaries_and_Places/MapServer/tile/{z}/{y}/{x}',
                    {
                        maxZoom: 18,
                        opacity: 0.9,
                    }
                );
                refLabels.addTo(map);
                labelTileLayerRef.current = refLabels;
            }
        } else if (baseMapMode === 'osm') {
            const osmTiles = L.tileLayer(
                'https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png',
                {
                    attribution: '&copy; OpenStreetMap contributors',
                    maxZoom: 19,
                }
            );
            osmTiles.addTo(map);
            osmTiles.bringToBack();
            baseTileLayerRef.current = osmTiles;
        } else {
            const cartoTiles = L.tileLayer(
                'https://{s}.basemaps.cartocdn.com/rastertiles/voyager/{z}/{x}/{y}{r}.png',
                {
                    attribution: '&copy; OpenStreetMap &copy; CARTO',
                    maxZoom: 19,
                }
            );
            cartoTiles.addTo(map);
            cartoTiles.bringToBack();
            baseTileLayerRef.current = cartoTiles;
        }
    }, [baseMapMode, showLabels]);

    // Render GeoJSON Village Boundaries with colored highlight for GPM villages
    useEffect(() => {
        const map = mapInstanceRef.current;
        if (!map) return;

        if (geoJsonLayerRef.current) {
            map.removeLayer(geoJsonLayerRef.current);
            geoJsonLayerRef.current = null;
        }

        if (!showBoundaries || !geoJsonData) return;

        const isSatellite = baseMapMode === 'satellite';

        geoJsonLayerRef.current = L.geoJSON(geoJsonData, {
            style: (feature) => {
                const props = feature?.properties || {};
                const kec = String(props.KECAMATAN || '').toUpperCase();
                const desa = String(props.DESA || '').toUpperCase();
                const normKey = `${normalizeKey(kec)}_${normalizeKey(desa)}`;
                const villageActs = activitiesByVillageKey.get(normKey);
                const hasGpm = Boolean(villageActs && villageActs.length > 0);
                const isSelectedVillage = Boolean(
                    villageActs?.some((a) => a.id === selectedActivityId)
                );

                if (hasGpm) {
                    return {
                        fillColor: isSelectedVillage ? '#f59e0b' : '#10b981',
                        fillOpacity: isSatellite ? 0.45 : 0.38,
                        color: isSelectedVillage
                            ? '#fbbf24'
                            : isSatellite
                              ? '#6ee7b7'
                              : '#047857',
                        weight: isSelectedVillage ? 2.5 : 1.8,
                        opacity: 0.95,
                    };
                }

                return {
                    fillColor: isSatellite ? '#0f172a' : '#64748b',
                    fillOpacity: isSatellite ? 0.08 : 0.05,
                    color: isSatellite ? 'rgba(255,255,255,0.38)' : '#94a3b8',
                    weight: 0.7,
                    opacity: isSatellite ? 0.7 : 0.45,
                };
            },
            onEachFeature: (feature, featLayer) => {
                const props = feature?.properties || {};
                const kec = String(props.KECAMATAN || '').toUpperCase();
                const desa = String(props.DESA || '').toUpperCase();
                const normKey = `${normalizeKey(kec)}_${normalizeKey(desa)}`;
                const villageActs = activitiesByVillageKey.get(normKey);

                if (villageActs && villageActs.length > 0) {
                    featLayer.on({
                        click: () => {
                            onSelectActivity?.(villageActs[0]);
                        },
                    });
                }
            },
        }).addTo(map);
    }, [
        geoJsonData,
        showBoundaries,
        baseMapMode,
        activitiesByVillageKey,
        selectedActivityId,
        onSelectActivity,
    ]);

    // Render Kecamatan Boundary Lines (always above village polygons, below markers)
    useEffect(() => {
        const map = mapInstanceRef.current;
        if (!map) return;

        if (kecamatanGeoJsonLayerRef.current) {
            map.removeLayer(kecamatanGeoJsonLayerRef.current);
            kecamatanGeoJsonLayerRef.current = null;
        }

        if (!showKecamatanBoundaries || !kecamatanGeoJsonData) return;

        const isSatellite = baseMapMode === 'satellite';

        kecamatanGeoJsonLayerRef.current = L.geoJSON(kecamatanGeoJsonData, {
            pane: 'kecamatanBoundaryPane',
            interactive: false,
            style: () => ({
                fill: false,
                color: isSatellite ? '#fde047' : '#0f172a',
                weight: 2.2,
                opacity: 0.92,
                dashArray: '6 4',
            }),
        }).addTo(map);
    }, [kecamatanGeoJsonData, showKecamatanBoundaries, baseMapMode]);

    // Render GPM markers + permanent village/location labels
    useEffect(() => {
        const map = mapInstanceRef.current;
        const layer = markersLayerRef.current;
        if (!map || !layer) return;

        layer.clearLayers();

        mappedActivities.forEach((act) => {
            const isSelected = selectedActivityId === act.id;
            const icon = L.divIcon({
                className: 'gpm-custom-marker',
                html: `<div style="
                    width:${isSelected ? 34 : 26}px;
                    height:${isSelected ? 34 : 26}px;
                    border-radius:9999px;
                    background:${isSelected ? '#d97706' : '#006565'};
                    border:3px solid #ffffff;
                    box-shadow:0 4px 10px rgba(0,0,0,0.4);
                    display:flex;
                    align-items:center;
                    justify-content:center;
                    color:#ffffff;
                    font-weight:800;
                    font-size:${isSelected ? 11 : 9.5}px;
                ">GPM</div>`,
                iconSize: [isSelected ? 34 : 26, isSelected ? 34 : 26],
                iconAnchor: [isSelected ? 17 : 13, isSelected ? 17 : 13],
            });

            const firstPhoto = act.dokumentasi[0]?.url;
            const photoCount = act.dokumentasi.length;
            const popupHtml = `
                <div style="min-width:220px;max-width:270px;font-family:system-ui,sans-serif;">
                    ${
                        firstPhoto
                            ? `<div class="gpm-shimmer" data-gpm-img-wrap="${act.id}" style="width:100%;height:110px;border-radius:8px;margin-bottom:8px;overflow:hidden;position:relative;">
                                <img src="${escapeHtml(firstPhoto)}" alt="${escapeHtml(act.nama_kegiatan)}" data-gpm-open-gallery="${act.id}" data-gpm-popup-img="${act.id}" title="Klik untuk melihat semua foto dokumentasi" style="width:100%;height:110px;object-fit:cover;display:block;cursor:pointer;opacity:0;transition:opacity 0.25s ease;" />
                               </div>`
                            : ''
                    }
                    <div style="font-size:12px;font-weight:800;color:#006565;margin-bottom:4px;line-height:1.3;">
                        ${escapeHtml(act.nama_kegiatan)}
                    </div>
                    <div style="font-size:11px;color:#334155;margin-bottom:2px;">
                        <strong>Tanggal:</strong> ${escapeHtml(act.tanggal_formatted)}
                    </div>
                    <div style="font-size:11px;color:#334155;margin-bottom:2px;">
                        <strong>Lokasi:</strong> Desa ${escapeHtml(act.desa)}, Kec. ${escapeHtml(act.kecamatan)}
                    </div>
                    <div style="font-size:11px;color:#334155;margin-bottom:2px;">
                        <strong>Sumber Dana:</strong> ${escapeHtml(act.sumber_dana)}
                    </div>
                    ${
                        act.keterangan
                            ? `<div style="font-size:10.5px;color:#64748b;margin-top:4px;border-top:1px solid #e2e8f0;padding-top:4px;">${escapeHtml(act.keterangan)}</div>`
                            : ''
                    }
                    ${
                        photoCount > 0
                            ? `<button type="button" data-gpm-open-gallery="${act.id}" style="display:inline-flex;align-items:center;gap:4px;margin-top:7px;padding:4px 8px;border-radius:6px;border:1px solid #99f6e4;background:#f0fdfa;color:#006565;font-size:10.5px;font-weight:700;cursor:pointer;width:100%;justify-content:center;">
                                📷 Lihat ${photoCount} foto dokumentasi
                              </button>`
                            : `<div style="font-size:10px;color:#94a3b8;margin-top:6px;font-weight:600;">
                                📷 0 foto dokumentasi
                              </div>`
                    }
                </div>
            `;

            const marker = L.marker([act.latitude!, act.longitude!], { icon })
                .bindPopup(popupHtml)
                .on('click', () => {
                    onSelectActivity?.(act);
                })
                .on('popupopen', (e) => {
                    const popupEl = e.popup.getElement();
                    if (!popupEl) return;

                    const imgEl = popupEl.querySelector<HTMLImageElement>(
                        `[data-gpm-popup-img="${act.id}"]`
                    );
                    const wrapEl = popupEl.querySelector<HTMLElement>(
                        `[data-gpm-img-wrap="${act.id}"]`
                    );
                    if (imgEl) {
                        const reveal = () => {
                            imgEl.style.opacity = '1';
                            wrapEl?.classList.remove('gpm-shimmer');
                        };
                        if (imgEl.complete && imgEl.naturalWidth > 0) {
                            reveal();
                        } else {
                            imgEl.addEventListener('load', reveal, {
                                once: true,
                            });
                            imgEl.addEventListener('error', reveal, {
                                once: true,
                            });
                        }
                    }

                    const triggers = popupEl.querySelectorAll(
                        `[data-gpm-open-gallery="${act.id}"]`
                    );
                    triggers.forEach((el) => {
                        el.addEventListener('click', (evt) => {
                            evt.preventDefault();
                            evt.stopPropagation();
                            if (document.fullscreenElement) {
                                document.exitFullscreen?.();
                                setIsFullscreen(false);
                            }
                            onOpenGalleryRef.current?.(act);
                        });
                    });
                });

            if (showLabels) {
                marker.bindTooltip(
                    `<span style="font-weight:800;font-size:10.5px;color:#0f172a;">Desa ${escapeHtml(act.desa)}</span>`,
                    {
                        permanent: true,
                        direction: 'top',
                        offset: [0, isSelected ? -18 : -14],
                        className: 'gpm-map-label',
                    }
                );
            }

            marker.addTo(layer);

            if (isSelected) {
                map.setView(
                    [act.latitude!, act.longitude!],
                    Math.max(map.getZoom(), 13),
                    { animate: true }
                );
                marker.openPopup();
            }
        });
    }, [mappedActivities, selectedActivityId, showLabels, onSelectActivity]);

    const handleResetView = () => {
        mapInstanceRef.current?.setView(INDRAMAYU_CENTER, DEFAULT_ZOOM, {
            animate: true,
        });
        onSelectActivity?.(null);
    };

    useEffect(() => {
        const handleFullscreenChange = () => {
            const active = document.fullscreenElement === mapCardRef.current;
            setIsFullscreen(active);
            setTimeout(() => {
                mapInstanceRef.current?.invalidateSize();
            }, 150);
        };
        document.addEventListener('fullscreenchange', handleFullscreenChange);
        return () => {
            document.removeEventListener(
                'fullscreenchange',
                handleFullscreenChange
            );
        };
    }, []);

    const toggleFullscreen = () => {
        if (!document.fullscreenElement && mapCardRef.current) {
            mapCardRef.current.requestFullscreen?.();
        } else if (document.fullscreenElement) {
            document.exitFullscreen?.();
        }
    };

    return (
        <div
            ref={mapCardRef}
            className={`flex flex-col overflow-hidden bg-white shadow-sm dark:bg-slate-900 ${
                isFullscreen
                    ? 'h-screen w-screen rounded-none border-0'
                    : 'rounded-2xl border border-slate-200/90 dark:border-slate-800'
            }`}
        >
            {/* Map Toolbar */}
            <div className="flex shrink-0 flex-wrap items-center justify-between gap-2 border-b border-slate-200/80 bg-slate-50/80 px-4 py-3 dark:border-slate-800 dark:bg-slate-900/80">
                <div className="flex items-center gap-2.5">
                    <div className="flex size-8 items-center justify-center rounded-xl bg-[#006565] text-white">
                        <MapPin className="size-4" />
                    </div>
                    <div>
                        <h3 className="text-sm font-extrabold text-slate-900 dark:text-white">
                            Peta Sebaran Gerakan Pangan Murah (GPM){' '}
                            {year ? `Tahun ${year}` : ''}
                        </h3>
                        <p className="text-[11px] text-slate-500">
                            Menampilkan {mappedActivities.length} titik lokasi &amp;{' '}
                            {activitiesByVillageKey.size} desa pelaksanaan GPM di Kabupaten Indramayu
                        </p>
                    </div>
                </div>

                <div className="flex flex-wrap items-center gap-1.5">
                    <div className="flex rounded-lg border border-slate-200 bg-white p-0.5 text-[11px] dark:border-slate-700 dark:bg-slate-800">
                        <button
                            type="button"
                            onClick={() => setBaseMapMode('satellite')}
                            className={`flex items-center gap-1 rounded-md px-2 py-1 font-bold transition ${
                                baseMapMode === 'satellite'
                                    ? 'bg-[#006565] text-white'
                                    : 'text-slate-600 hover:bg-slate-100 dark:text-slate-300'
                            }`}
                        >
                            <Globe className="size-3" />
                            Satelit
                        </button>
                        <button
                            type="button"
                            onClick={() => setBaseMapMode('street')}
                            className={`flex items-center gap-1 rounded-md px-2 py-1 font-bold transition ${
                                baseMapMode === 'street'
                                    ? 'bg-[#006565] text-white'
                                    : 'text-slate-600 hover:bg-slate-100 dark:text-slate-300'
                            }`}
                        >
                            <MapIcon className="size-3" />
                            Peta
                        </button>
                        <button
                            type="button"
                            onClick={() => setBaseMapMode('osm')}
                            className={`flex items-center gap-1 rounded-md px-2 py-1 font-bold transition ${
                                baseMapMode === 'osm'
                                    ? 'bg-[#006565] text-white'
                                    : 'text-slate-600 hover:bg-slate-100 dark:text-slate-300'
                            }`}
                        >
                            <Layers className="size-3" />
                            OSM
                        </button>
                    </div>

                    <Button
                        type="button"
                        size="sm"
                        variant={showLabels ? 'default' : 'outline'}
                        onClick={() => setShowLabels((v) => !v)}
                        className={`h-7 gap-1 px-2 text-[11px] font-bold ${
                            showLabels
                                ? 'bg-[#006565] text-white hover:bg-[#005252]'
                                : ''
                        }`}
                    >
                        <Tag className="size-3.5" />
                        Label
                    </Button>

                    <Button
                        type="button"
                        size="sm"
                        variant={showKecamatanBoundaries ? 'default' : 'outline'}
                        onClick={() => setShowKecamatanBoundaries((v) => !v)}
                        className={`h-7 gap-1 px-2 text-[11px] font-bold ${
                            showKecamatanBoundaries
                                ? 'bg-[#006565] text-white hover:bg-[#005252]'
                                : ''
                        }`}
                    >
                        {showKecamatanBoundaries ? (
                            <Eye className="size-3.5" />
                        ) : (
                            <EyeOff className="size-3.5" />
                        )}
                        Batas Kec.
                    </Button>

                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        onClick={() => setShowBoundaries((v) => !v)}
                        className="h-7 gap-1 px-2 text-[11px] font-bold"
                    >
                        {showBoundaries ? (
                            <Eye className="size-3.5" />
                        ) : (
                            <EyeOff className="size-3.5" />
                        )}
                        Batas Desa
                    </Button>

                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        onClick={handleResetView}
                        className="h-7 gap-1 px-2 text-[11px] font-bold"
                    >
                        <RotateCcw className="size-3.5" />
                        Reset
                    </Button>

                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        onClick={toggleFullscreen}
                        className="h-7 px-2"
                        title="Layar Penuh"
                    >
                        {isFullscreen ? (
                            <Minimize2 className="size-3.5" />
                        ) : (
                            <Maximize2 className="size-3.5" />
                        )}
                    </Button>
                </div>
            </div>

            {/* Map Canvas */}
            <div
                className={`relative isolate z-0 ${
                    isFullscreen ? 'min-h-0 flex-1' : ''
                }`}
            >
                <div
                    ref={mapContainerRef}
                    className={`z-0 w-full ${
                        isFullscreen ? 'h-full' : 'h-[460px]'
                    }`}
                />

                {/* Legend */}
                <div className="pointer-events-none absolute bottom-3 left-3 z-[400] flex flex-wrap items-center gap-2 rounded-xl border border-slate-200/90 bg-white/95 px-3 py-1.5 text-[11px] shadow-sm backdrop-blur-sm dark:border-slate-700 dark:bg-slate-900/90">
                    <span className="flex items-center gap-1.5 font-bold text-slate-700 dark:text-slate-200">
                        <span className="inline-block size-3 rounded-full border-2 border-white bg-[#006565] shadow-xs" />
                        Titik Pelaksanaan GPM
                    </span>
                    <span className="text-slate-300">|</span>
                    <span className="flex items-center gap-1.5 font-medium text-slate-600 dark:text-slate-300">
                        <span className="inline-block size-3 rounded-xs border border-emerald-600 bg-emerald-500/45" />
                        Desa Terlaksana GPM
                    </span>
                    <span className="text-slate-300">|</span>
                    <span className="flex items-center gap-1.5 font-medium text-slate-600 dark:text-slate-300">
                        <span
                            className={`inline-block w-4 border-t-2 border-dashed ${
                                baseMapMode === 'satellite'
                                    ? 'border-yellow-400'
                                    : 'border-slate-900 dark:border-slate-200'
                            }`}
                        />
                        Batas Kecamatan
                    </span>
                    <Badge className="bg-teal-100 text-[10px] font-bold text-[#006565]">
                        {activitiesByVillageKey.size} Desa
                    </Badge>
                </div>
            </div>
        </div>
    );
}
