import { Head, router } from '@inertiajs/react';
import {
    BarChart3,
    Calendar,
    ChevronLeft,
    ChevronRight,
    Download,
    ExternalLink,
    Image as ImageIcon,
    MapPin,
    Search,
    ShoppingBag,
    Wallet,
} from 'lucide-react';
import React, { useEffect, useMemo, useState } from 'react';
import {
    Bar,
    CartesianGrid,
    ComposedChart,
    Legend,
    Line,
    ResponsiveContainer,
    Tooltip,
    XAxis,
    YAxis,
} from 'recharts';
import GpmMap, { type GpmActivityItem } from '@/components/gpm-map';
import PortalFooter from '@/components/portal-footer';
import PortalNavbar from '@/components/portal-navbar';
import ShimmerImage from '@/components/shimmer-image';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';

interface MonthlyGpmItem {
    month: number;
    month_name: string;
    month_short: string;
    total_kegiatan: number;
    desa_count: number;
    kecamatan_count: number;
}

interface GpmPublicPageProps {
    selectedYear: number;
    availableYears: number[];
    summary: {
        total_kegiatan: number;
        total_kecamatan: number;
        total_desa: number;
        total_foto: number;
        sumber_dana_breakdown: Array<{ name: string; count: number }>;
    };
    activities: GpmActivityItem[];
    monthlyByYear: Record<number, MonthlyGpmItem[]>;
    territory: {
        kecamatanList: string[];
        desaByKecamatan: Record<string, string[]>;
    };
}

const MONTH_OPTIONS = [
    { value: '1', label: 'Januari' },
    { value: '2', label: 'Februari' },
    { value: '3', label: 'Maret' },
    { value: '4', label: 'April' },
    { value: '5', label: 'Mei' },
    { value: '6', label: 'Juni' },
    { value: '7', label: 'Juli' },
    { value: '8', label: 'Agustus' },
    { value: '9', label: 'September' },
    { value: '10', label: 'Oktober' },
    { value: '11', label: 'November' },
    { value: '12', label: 'Desember' },
];

const PERIOD_OPTIONS = [
    { value: 'ALL', label: 'Semua Periode', start: 1, end: 12 },
    { value: 'TW1', label: 'Triwulan 1', sub: 'Jan–Mar', start: 1, end: 3 },
    { value: 'TW2', label: 'Triwulan 2', sub: 'Apr–Jun', start: 4, end: 6 },
    { value: 'TW3', label: 'Triwulan 3', sub: 'Jul–Sep', start: 7, end: 9 },
    { value: 'TW4', label: 'Triwulan 4', sub: 'Okt–Des', start: 10, end: 12 },
    { value: 'S1', label: 'Semester 1', sub: 'Jan–Jun', start: 1, end: 6 },
    { value: 'S2', label: 'Semester 2', sub: 'Jul–Des', start: 7, end: 12 },
] as const;

type PeriodFilterValue = (typeof PERIOD_OPTIONS)[number]['value'];

export default function GpmPublicPage({
    selectedYear,
    availableYears = [],
    summary,
    activities = [],
    monthlyByYear = {},
    territory,
}: GpmPublicPageProps) {
    const [selectedActivityId, setSelectedActivityId] = useState<number | null>(
        null
    );
    const [kecamatanFilter, setKecamatanFilter] = useState<string>('ALL');
    const [periodFilter, setPeriodFilter] = useState<PeriodFilterValue>('ALL');
    const [monthFilter, setMonthFilter] = useState<string>('ALL');
    const [sumberDanaFilter, setSumberDanaFilter] = useState<string>('ALL');
    const [searchQuery, setSearchQuery] = useState('');
    const [page, setPage] = useState(1);
    const [perPage, setPerPage] = useState(10);

    // Modal galeri foto dokumentasi
    const [galleryActivity, setGalleryActivity] =
        useState<GpmActivityItem | null>(null);
    const [galleryIndex, setGalleryIndex] = useState(0);

    const sumberDanaList = useMemo(() => {
        const set = new Set<string>();
        activities.forEach((a) => {
            if (a.sumber_dana && a.sumber_dana !== '-') {
                set.add(a.sumber_dana);
            }
        });
        return Array.from(set).sort();
    }, [activities]);

    const periodCounts = useMemo(() => {
        const counts: Record<PeriodFilterValue, number> = {
            ALL: activities.length,
            TW1: 0,
            TW2: 0,
            TW3: 0,
            TW4: 0,
            S1: 0,
            S2: 0,
        };
        for (const a of activities) {
            const m = Number(a.bulan);
            if (m >= 1 && m <= 3) counts.TW1++;
            if (m >= 4 && m <= 6) counts.TW2++;
            if (m >= 7 && m <= 9) counts.TW3++;
            if (m >= 10 && m <= 12) counts.TW4++;
            if (m >= 1 && m <= 6) counts.S1++;
            if (m >= 7 && m <= 12) counts.S2++;
        }
        return counts;
    }, [activities]);

    const filteredActivities = useMemo(() => {
        const q = searchQuery.trim().toLowerCase();
        const activePeriod = PERIOD_OPTIONS.find(
            (p) => p.value === periodFilter
        );
        return activities.filter((a) => {
            if (
                kecamatanFilter !== 'ALL' &&
                a.kecamatan.toUpperCase() !== kecamatanFilter.toUpperCase()
            ) {
                return false;
            }
            if (periodFilter !== 'ALL' && activePeriod) {
                const m = Number(a.bulan);
                if (m < activePeriod.start || m > activePeriod.end) {
                    return false;
                }
            }
            if (monthFilter !== 'ALL' && String(a.bulan) !== monthFilter) {
                return false;
            }
            if (
                sumberDanaFilter !== 'ALL' &&
                a.sumber_dana !== sumberDanaFilter
            ) {
                return false;
            }
            if (!q) return true;
            return (
                a.nama_kegiatan.toLowerCase().includes(q) ||
                a.desa.toLowerCase().includes(q) ||
                a.kecamatan.toLowerCase().includes(q) ||
                a.sumber_dana.toLowerCase().includes(q) ||
                (a.keterangan || '').toLowerCase().includes(q)
            );
        });
    }, [
        activities,
        kecamatanFilter,
        periodFilter,
        monthFilter,
        sumberDanaFilter,
        searchQuery,
    ]);

    useEffect(() => {
        setPage(1);
    }, [
        kecamatanFilter,
        periodFilter,
        monthFilter,
        sumberDanaFilter,
        searchQuery,
        selectedYear,
    ]);

    const totalPages = Math.max(
        1,
        Math.ceil(filteredActivities.length / perPage)
    );
    const safePage = Math.min(page, totalPages);
    const paginatedActivities = useMemo(() => {
        const start = (safePage - 1) * perPage;
        return filteredActivities.slice(start, start + perPage);
    }, [filteredActivities, safePage, perPage]);

    const chartData = useMemo(() => {
        const list = monthlyByYear[selectedYear] || [];
        return list.map((m) => ({
            bulan: m.month_short,
            bulan_full: m.month_name,
            total_kegiatan: m.total_kegiatan,
            desa_count: m.desa_count,
            kecamatan_count: m.kecamatan_count,
        }));
    }, [monthlyByYear, selectedYear]);

    const handleYearChange = (yr: string) => {
        router.get('/gpm', { year: yr }, { preserveScroll: true });
    };

    const openGallery = (act: GpmActivityItem, startIdx = 0) => {
        setGalleryActivity(act);
        setGalleryIndex(startIdx);
    };

    const pdfDownloadUrl = useMemo(() => {
        const params = new URLSearchParams();
        params.set('year', String(selectedYear));
        if (kecamatanFilter !== 'ALL') params.set('kecamatan', kecamatanFilter);
        if (periodFilter !== 'ALL') params.set('period', periodFilter);
        if (monthFilter !== 'ALL') params.set('month', monthFilter);
        if (sumberDanaFilter !== 'ALL')
            params.set('sumber_dana', sumberDanaFilter);
        if (searchQuery.trim()) params.set('search', searchQuery.trim());
        return `/gpm/pdf?${params.toString()}`;
    }, [
        selectedYear,
        kecamatanFilter,
        periodFilter,
        monthFilter,
        sumberDanaFilter,
        searchQuery,
    ]);

    return (
        <div className="flex min-h-screen flex-col bg-[#eef3f6] text-slate-900 dark:bg-slate-950 dark:text-slate-100">
            <Head title="Gerakan Pangan Murah (GPM) - DKPP Kabupaten Indramayu" />

            <PortalNavbar activePage="gpm" />

            <main className="mx-auto flex w-full max-w-7xl flex-1 flex-col gap-6 px-4 py-6 sm:px-6 lg:px-8">
                {/* HERO BANNER */}
                <section className="relative overflow-hidden rounded-3xl bg-gradient-to-br from-[#004f4f] via-[#006565] to-emerald-700 p-6 text-white shadow-lg sm:p-8">
                    <div className="relative z-10 flex flex-col gap-4 md:flex-row md:items-center md:justify-between">
                        <div className="max-w-2xl space-y-2">
                            <div className="inline-flex items-center gap-2 rounded-full bg-white/15 px-3 py-1 text-[11px] font-bold tracking-wider uppercase backdrop-blur-xs">
                                <ShoppingBag className="size-3.5 text-emerald-200" />
                                Stabilisasi Pasokan &amp; Harga Pangan
                            </div>
                            <h1 className="text-2xl font-black tracking-tight sm:text-3xl">
                                Gerakan Pangan Murah (GPM) Kabupaten Indramayu
                            </h1>
                            <p className="text-sm text-emerald-50/90">
                                Pemantauan sebaran lokasi, grafik pelaksanaan bulanan, sumber pendanaan, serta dokumentasi kegiatan Gerakan Pangan Murah yang dilaksanakan oleh DKPP Kabupaten Indramayu.
                            </p>
                        </div>

                        <div className="flex items-center gap-2 rounded-2xl bg-white/15 p-2.5 backdrop-blur-md">
                            <Calendar className="size-4 text-emerald-200" />
                            <span className="text-xs font-bold">Tahun:</span>
                            <Select
                                value={String(selectedYear)}
                                onValueChange={handleYearChange}
                            >
                                <SelectTrigger className="h-8 w-28 border-white/25 bg-white text-xs font-extrabold text-[#006565]">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    {availableYears.map((yr) => (
                                        <SelectItem key={yr} value={String(yr)}>
                                            {yr}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>
                    </div>
                </section>

                {/* KPI SUMMARY CARDS */}
                <section className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <Card className="border-emerald-200/70 bg-white shadow-xs dark:border-slate-800 dark:bg-slate-900">
                        <CardContent className="flex items-center gap-3.5 p-4">
                            <div className="flex size-11 shrink-0 items-center justify-center rounded-2xl bg-[#006565] text-white">
                                <ShoppingBag className="size-5" />
                            </div>
                            <div>
                                <div className="text-[11px] font-bold tracking-wider text-slate-500 uppercase">
                                    Total Pelaksanaan GPM
                                </div>
                                <div className="text-2xl font-black text-[#006565] dark:text-emerald-400">
                                    {summary.total_kegiatan}{' '}
                                    <span className="text-xs font-bold text-slate-500">
                                        Kegiatan
                                    </span>
                                </div>
                                <div className="text-[11px] text-slate-500">
                                    Tahun {selectedYear}
                                </div>
                            </div>
                        </CardContent>
                    </Card>

                    <Card className="border-sky-200/70 bg-white shadow-xs dark:border-slate-800 dark:bg-slate-900">
                        <CardContent className="flex items-center gap-3.5 p-4">
                            <div className="flex size-11 shrink-0 items-center justify-center rounded-2xl bg-sky-600 text-white">
                                <MapPin className="size-5" />
                            </div>
                            <div>
                                <div className="text-[11px] font-bold tracking-wider text-slate-500 uppercase">
                                    Kecamatan Terjangkau
                                </div>
                                <div className="text-2xl font-black text-sky-700 dark:text-sky-400">
                                    {summary.total_kecamatan}{' '}
                                    <span className="text-xs font-bold text-slate-500">
                                        / 31 Kec.
                                    </span>
                                </div>
                                <div className="text-[11px] text-slate-500">
                                    Wilayah Kabupaten Indramayu
                                </div>
                            </div>
                        </CardContent>
                    </Card>

                    <Card className="border-amber-200/70 bg-white shadow-xs dark:border-slate-800 dark:bg-slate-900">
                        <CardContent className="flex items-center gap-3.5 p-4">
                            <div className="flex size-11 shrink-0 items-center justify-center rounded-2xl bg-amber-600 text-white">
                                <Wallet className="size-5" />
                            </div>
                            <div>
                                <div className="text-[11px] font-bold tracking-wider text-slate-500 uppercase">
                                    Desa / Kel. Terjangkau
                                </div>
                                <div className="text-2xl font-black text-amber-700 dark:text-amber-400">
                                    {summary.total_desa}{' '}
                                    <span className="text-xs font-bold text-slate-500">
                                        Lokasi
                                    </span>
                                </div>
                                <div className="text-[11px] text-slate-500">
                                    {summary.sumber_dana_breakdown.length} sumber dana
                                </div>
                            </div>
                        </CardContent>
                    </Card>

                    <Card className="border-teal-200/70 bg-white shadow-xs dark:border-slate-800 dark:bg-slate-900">
                        <CardContent className="flex items-center gap-3.5 p-4">
                            <div className="flex size-11 shrink-0 items-center justify-center rounded-2xl bg-teal-600 text-white">
                                <ImageIcon className="size-5" />
                            </div>
                            <div>
                                <div className="text-[11px] font-bold tracking-wider text-slate-500 uppercase">
                                    Arsip Dokumentasi
                                </div>
                                <div className="text-2xl font-black text-teal-700 dark:text-teal-400">
                                    {summary.total_foto}{' '}
                                    <span className="text-xs font-bold text-slate-500">
                                        Foto
                                    </span>
                                </div>
                                <div className="text-[11px] text-slate-500">
                                    Dokumentasi lapangan GPM
                                </div>
                            </div>
                        </CardContent>
                    </Card>
                </section>

                {/* PETA SEBARAN GPM */}
                <section>
                    <GpmMap
                        activities={activities}
                        selectedActivityId={selectedActivityId}
                        onSelectActivity={(act) =>
                            setSelectedActivityId(act ? act.id : null)
                        }
                        onOpenGallery={(act) => openGallery(act, 0)}
                        year={selectedYear}
                        selectedKecamatanFilter={
                            kecamatanFilter === 'ALL' ? null : kecamatanFilter
                        }
                    />
                </section>

                {/* GRAFIK BULANAN TOTAL PELAKSANAAN GPM */}
                <section>
                    <Card className="border-slate-200/90 bg-white shadow-xs dark:border-slate-800 dark:bg-slate-900">
                        <CardHeader className="border-b border-slate-100 pb-3 dark:border-slate-800">
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <div className="flex items-center gap-2.5">
                                    <div className="flex size-8 items-center justify-center rounded-xl bg-[#006565] text-white">
                                        <BarChart3 className="size-4" />
                                    </div>
                                    <div>
                                        <CardTitle className="text-base font-extrabold">
                                            Grafik Bulanan Total Pelaksanaan GPM Tahun {selectedYear}
                                        </CardTitle>
                                        <p className="text-xs text-slate-500">
                                            Perbandingan jumlah pelaksanaan kegiatan GPM dan jumlah desa/kelurahan yang dijangkau tiap bulan.
                                        </p>
                                    </div>
                                </div>
                                <Badge className="bg-teal-100 text-xs font-bold text-[#006565]">
                                    Total: {summary.total_kegiatan} Pelaksanaan
                                </Badge>
                            </div>
                        </CardHeader>
                        <CardContent className="p-4">
                            <div className="h-[320px] w-full">
                                <ResponsiveContainer width="100%" height="100%">
                                    <ComposedChart
                                        data={chartData}
                                        margin={{
                                            top: 12,
                                            right: 16,
                                            left: 0,
                                            bottom: 4,
                                        }}
                                    >
                                        <CartesianGrid
                                            strokeDasharray="3 3"
                                            stroke="#e2e8f0"
                                        />
                                        <XAxis
                                            dataKey="bulan"
                                            tick={{ fontSize: 12 }}
                                        />
                                        <YAxis
                                            allowDecimals={false}
                                            tick={{ fontSize: 12 }}
                                        />
                                        <Tooltip
                                            formatter={(value, name) => [
                                                `${value} ${name === 'total_kegiatan' ? 'Kegiatan' : 'Desa'}`,
                                                name === 'total_kegiatan'
                                                    ? 'Total Pelaksanaan GPM'
                                                    : 'Desa Terjangkau',
                                            ]}
                                            labelFormatter={(label, payload) =>
                                                payload?.[0]?.payload
                                                    ?.bulan_full || label
                                            }
                                        />
                                        <Legend
                                            formatter={(v) =>
                                                v === 'total_kegiatan'
                                                    ? 'Total Pelaksanaan GPM'
                                                    : 'Desa Terjangkau'
                                            }
                                        />
                                        <Bar
                                            dataKey="total_kegiatan"
                                            fill="#006565"
                                            radius={[6, 6, 0, 0]}
                                            maxBarSize={42}
                                        />
                                        <Line
                                            type="monotone"
                                            dataKey="desa_count"
                                            stroke="#d97706"
                                            strokeWidth={2.5}
                                            dot={{ r: 4 }}
                                        />
                                    </ComposedChart>
                                </ResponsiveContainer>
                            </div>
                        </CardContent>
                    </Card>
                </section>

                {/* TABEL LIST GPM */}
                <section>
                    <Card className="border-slate-200/90 bg-white shadow-xs dark:border-slate-800 dark:bg-slate-900">
                        <CardHeader className="border-b border-slate-100 pb-4 dark:border-slate-800">
                            <div className="flex flex-col gap-3">
                                <div className="flex flex-wrap items-center justify-between gap-2">
                                    <div>
                                        <CardTitle className="text-base font-extrabold">
                                            Daftar Pelaksanaan Gerakan Pangan Murah (GPM) Tahun {selectedYear} (
                                            {filteredActivities.length} Kegiatan)
                                        </CardTitle>
                                        <p className="text-xs text-slate-500">
                                            Klik baris untuk menyorot lokasi di peta, atau klik tombol <strong>Foto</strong> untuk melihat dokumentasi kegiatan.
                                        </p>
                                    </div>
                                    <Button
                                        type="button"
                                        size="sm"
                                        asChild
                                        className="h-9 gap-1.5 bg-[#006565] text-xs font-bold text-white hover:bg-[#005252]"
                                    >
                                        <a
                                            href={pdfDownloadUrl}
                                            target="_blank"
                                            rel="noreferrer"
                                        >
                                            <Download className="size-4" />
                                            Download PDF
                                        </a>
                                    </Button>
                                </div>

                                {/* Filter Cepat Triwulanan & Semester */}
                                <div className="flex flex-wrap items-center gap-1.5 rounded-xl border border-slate-200/80 bg-slate-50/80 p-2 dark:border-slate-800 dark:bg-slate-900/60">
                                    <span className="px-1 text-[11px] font-extrabold text-slate-500 uppercase">
                                        Periode:
                                    </span>
                                    {PERIOD_OPTIONS.map((p) => {
                                        const isActive =
                                            periodFilter === p.value;
                                        const count = periodCounts[p.value];
                                        return (
                                            <button
                                                key={p.value}
                                                type="button"
                                                onClick={() => {
                                                    setPeriodFilter(p.value);
                                                    if (p.value !== 'ALL') {
                                                        setMonthFilter('ALL');
                                                    }
                                                }}
                                                className={`inline-flex items-center gap-1.5 rounded-lg px-2.5 py-1 text-[11px] font-bold transition ${
                                                    isActive
                                                        ? 'bg-[#006565] text-white shadow-xs'
                                                        : 'border border-slate-200 bg-white text-slate-700 hover:border-teal-300 hover:bg-teal-50/60 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200'
                                                }`}
                                            >
                                                <span>{p.label}</span>
                                                {'sub' in p && (
                                                    <span
                                                        className={`text-[10px] font-medium ${
                                                            isActive
                                                                ? 'text-teal-100'
                                                                : 'text-slate-400'
                                                        }`}
                                                    >
                                                        ({p.sub})
                                                    </span>
                                                )}
                                                <span
                                                    className={`rounded-full px-1.5 py-0.5 text-[10px] font-extrabold ${
                                                        isActive
                                                            ? 'bg-white/20 text-white'
                                                            : 'bg-teal-50 text-[#006565] dark:bg-teal-950/60 dark:text-teal-300'
                                                    }`}
                                                >
                                                    {count}
                                                </span>
                                            </button>
                                        );
                                    })}
                                </div>

                                <div className="flex flex-wrap items-center gap-2">
                                    <div className="w-full sm:w-44">
                                        <Select
                                            value={kecamatanFilter}
                                            onValueChange={setKecamatanFilter}
                                        >
                                            <SelectTrigger className="h-9 bg-white text-xs dark:bg-slate-900">
                                                <SelectValue placeholder="Filter Kecamatan" />
                                            </SelectTrigger>
                                            <SelectContent>
                                                <SelectItem value="ALL">
                                                    Semua Kecamatan
                                                </SelectItem>
                                                {territory.kecamatanList.map(
                                                    (kec) => (
                                                        <SelectItem
                                                            key={kec}
                                                            value={kec}
                                                        >
                                                            Kec. {kec}
                                                        </SelectItem>
                                                    )
                                                )}
                                            </SelectContent>
                                        </Select>
                                    </div>

                                    <div className="w-full sm:w-36">
                                        <Select
                                            value={monthFilter}
                                            onValueChange={(val) => {
                                                setMonthFilter(val);
                                                if (val !== 'ALL') {
                                                    setPeriodFilter('ALL');
                                                }
                                            }}
                                        >
                                            <SelectTrigger className="h-9 bg-white text-xs dark:bg-slate-900">
                                                <SelectValue placeholder="Filter Bulan" />
                                            </SelectTrigger>
                                            <SelectContent>
                                                <SelectItem value="ALL">
                                                    Semua Bulan
                                                </SelectItem>
                                                {MONTH_OPTIONS.map((m) => (
                                                    <SelectItem
                                                        key={m.value}
                                                        value={m.value}
                                                    >
                                                        {m.label}
                                                    </SelectItem>
                                                ))}
                                            </SelectContent>
                                        </Select>
                                    </div>

                                    {sumberDanaList.length > 0 && (
                                        <div className="w-full sm:w-48">
                                            <Select
                                                value={sumberDanaFilter}
                                                onValueChange={
                                                    setSumberDanaFilter
                                                }
                                            >
                                                <SelectTrigger className="h-9 bg-white text-xs dark:bg-slate-900">
                                                    <SelectValue placeholder="Sumber Dana" />
                                                </SelectTrigger>
                                                <SelectContent>
                                                    <SelectItem value="ALL">
                                                        Semua Sumber Dana
                                                    </SelectItem>
                                                    {sumberDanaList.map(
                                                        (sd) => (
                                                            <SelectItem
                                                                key={sd}
                                                                value={sd}
                                                            >
                                                                {sd}
                                                            </SelectItem>
                                                        )
                                                    )}
                                                </SelectContent>
                                            </Select>
                                        </div>
                                    )}

                                    <div className="relative w-full sm:w-64">
                                        <Search className="pointer-events-none absolute top-2.5 left-3 size-4 text-slate-400" />
                                        <Input
                                            placeholder="Cari kegiatan, desa, keterangan..."
                                            value={searchQuery}
                                            onChange={(e) =>
                                                setSearchQuery(e.target.value)
                                            }
                                            className="h-9 pl-9 text-xs"
                                        />
                                    </div>
                                </div>
                            </div>
                        </CardHeader>

                        <CardContent className="p-0">
                            <div className="overflow-x-auto">
                                <table className="w-full border-collapse text-left text-xs">
                                    <thead>
                                        <tr className="border-b border-teal-200/80 bg-gradient-to-r from-teal-50/95 via-emerald-50/70 to-teal-50/95 text-[11px] font-extrabold tracking-wider text-[#005757] uppercase">
                                            <th className="w-10 px-3 py-3 text-center">
                                                #
                                            </th>
                                            <th className="px-4 py-3">
                                                Tanggal
                                            </th>
                                            <th className="px-4 py-3">
                                                Nama Kegiatan
                                            </th>
                                            <th className="px-4 py-3">
                                                Desa &amp; Kecamatan
                                            </th>
                                            <th className="px-4 py-3">
                                                Sumber Dana
                                            </th>
                                            <th className="px-4 py-3">
                                                Keterangan
                                            </th>
                                            <th className="px-4 py-3 text-right">
                                                Dokumentasi
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-slate-200 dark:divide-slate-800">
                                        {filteredActivities.length === 0 ? (
                                            <tr>
                                                <td
                                                    colSpan={7}
                                                    className="px-4 py-10 text-center text-slate-400"
                                                >
                                                    Belum ada data pelaksanaan Gerakan Pangan Murah (GPM) untuk filter ini.
                                                </td>
                                            </tr>
                                        ) : (
                                            paginatedActivities.map(
                                                (act, idx) => {
                                                    const isSelected =
                                                        selectedActivityId ===
                                                        act.id;
                                                    return (
                                                        <tr
                                                            key={act.id}
                                                            onClick={() =>
                                                                setSelectedActivityId(
                                                                    act.id
                                                                )
                                                            }
                                                            className={`cursor-pointer transition-colors ${
                                                                isSelected
                                                                    ? 'bg-teal-50/80 dark:bg-teal-950/40'
                                                                    : 'hover:bg-slate-50/90 dark:hover:bg-slate-900/60'
                                                            }`}
                                                        >
                                                            <td className="px-3 py-3 text-center font-bold text-slate-500">
                                                                {(safePage - 1) *
                                                                    perPage +
                                                                    idx +
                                                                    1}
                                                            </td>
                                                            <td className="px-4 py-3 whitespace-nowrap font-semibold text-slate-700 dark:text-slate-300">
                                                                {
                                                                    act.tanggal_formatted
                                                                }
                                                            </td>
                                                            <td className="px-4 py-3 font-bold text-slate-900 dark:text-white">
                                                                {
                                                                    act.nama_kegiatan
                                                                }
                                                            </td>
                                                            <td className="px-4 py-3">
                                                                <div className="font-semibold text-slate-800 dark:text-slate-200">
                                                                    Desa{' '}
                                                                    {act.desa}
                                                                </div>
                                                                <div className="text-[11px] text-slate-500">
                                                                    Kec.{' '}
                                                                    {
                                                                        act.kecamatan
                                                                    }
                                                                </div>
                                                            </td>
                                                            <td className="px-4 py-3">
                                                                <Badge
                                                                    variant="outline"
                                                                    className="border-teal-300 bg-teal-50/60 text-[10.5px] font-bold text-[#006565]"
                                                                >
                                                                    {
                                                                        act.sumber_dana
                                                                    }
                                                                </Badge>
                                                            </td>
                                                            <td className="max-w-xs px-4 py-3 text-slate-600 dark:text-slate-400">
                                                                <div className="line-clamp-2">
                                                                    {act.keterangan ||
                                                                        '-'}
                                                                </div>
                                                            </td>
                                                            <td
                                                                className="px-4 py-3 text-right whitespace-nowrap"
                                                                onClick={(e) =>
                                                                    e.stopPropagation()
                                                                }
                                                            >
                                                                {act.dokumentasi
                                                                    .length >
                                                                0 ? (
                                                                    <Button
                                                                        type="button"
                                                                        size="sm"
                                                                        variant="outline"
                                                                        onClick={() =>
                                                                            openGallery(
                                                                                act,
                                                                                0
                                                                            )
                                                                        }
                                                                        className="h-7 gap-1 border-teal-300 text-[11px] font-bold text-[#006565] hover:bg-teal-50"
                                                                    >
                                                                        <ImageIcon className="size-3.5" />
                                                                        {
                                                                            act
                                                                                .dokumentasi
                                                                                .length
                                                                        }{' '}
                                                                        Foto
                                                                    </Button>
                                                                ) : (
                                                                    <span className="text-[11px] text-slate-400">
                                                                        -
                                                                    </span>
                                                                )}
                                                            </td>
                                                        </tr>
                                                    );
                                                }
                                            )
                                        )}
                                    </tbody>
                                </table>
                            </div>

                            {/* Pagination Footer */}
                            {filteredActivities.length > 0 && (
                                <div className="flex flex-wrap items-center justify-between gap-3 border-t border-slate-200/80 bg-slate-50/60 px-4 py-3 text-xs dark:border-slate-800 dark:bg-slate-900/60">
                                    <div className="flex flex-wrap items-center gap-2 text-slate-600 dark:text-slate-400">
                                        <span>
                                            Menampilkan{' '}
                                            <strong className="text-slate-900 dark:text-white">
                                                {(safePage - 1) * perPage + 1}–
                                                {Math.min(
                                                    safePage * perPage,
                                                    filteredActivities.length
                                                )}
                                            </strong>{' '}
                                            dari{' '}
                                            <strong className="text-slate-900 dark:text-white">
                                                {filteredActivities.length}
                                            </strong>{' '}
                                            kegiatan
                                        </span>
                                        <span className="text-slate-300">
                                            |
                                        </span>
                                        <div className="flex items-center gap-1.5">
                                            <span>Tampilkan:</span>
                                            <Select
                                                value={String(perPage)}
                                                onValueChange={(v) => {
                                                    setPerPage(Number(v));
                                                    setPage(1);
                                                }}
                                            >
                                                <SelectTrigger className="h-7 w-18 bg-white text-xs dark:bg-slate-900">
                                                    <SelectValue />
                                                </SelectTrigger>
                                                <SelectContent>
                                                    {[10, 25, 50, 100].map(
                                                        (n) => (
                                                            <SelectItem
                                                                key={n}
                                                                value={String(
                                                                    n
                                                                )}
                                                            >
                                                                {n}
                                                            </SelectItem>
                                                        )
                                                    )}
                                                </SelectContent>
                                            </Select>
                                        </div>
                                    </div>

                                    <div className="flex items-center gap-1.5">
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="outline"
                                            disabled={safePage <= 1}
                                            onClick={() =>
                                                setPage((p) =>
                                                    Math.max(1, p - 1)
                                                )
                                            }
                                            className="h-7 gap-1 px-2.5 text-xs font-bold"
                                        >
                                            <ChevronLeft className="size-3.5" />
                                            Sebelumnya
                                        </Button>
                                        <span className="px-2 text-xs font-bold text-slate-700 dark:text-slate-300">
                                            Hal {safePage} / {totalPages}
                                        </span>
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="outline"
                                            disabled={safePage >= totalPages}
                                            onClick={() =>
                                                setPage((p) =>
                                                    Math.min(totalPages, p + 1)
                                                )
                                            }
                                            className="h-7 gap-1 px-2.5 text-xs font-bold"
                                        >
                                            Berikutnya
                                            <ChevronRight className="size-3.5" />
                                        </Button>
                                    </div>
                                </div>
                            )}
                        </CardContent>
                    </Card>
                </section>
            </main>

            <PortalFooter />

            {/* MODAL GALERI DOKUMENTASI FOTO */}
            <Dialog
                open={Boolean(galleryActivity)}
                onOpenChange={(open) => {
                    if (!open) setGalleryActivity(null);
                }}
            >
                <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
                    <DialogHeader>
                        <DialogTitle className="text-base font-extrabold text-[#006565]">
                            {galleryActivity?.nama_kegiatan}
                        </DialogTitle>
                        <DialogDescription>
                            {galleryActivity?.tanggal_formatted} &bull; Desa{' '}
                            {galleryActivity?.desa}, Kec.{' '}
                            {galleryActivity?.kecamatan} &bull;{' '}
                            {galleryActivity?.sumber_dana}
                        </DialogDescription>
                    </DialogHeader>

                    {galleryActivity &&
                        galleryActivity.dokumentasi.length > 0 && (
                            <div className="space-y-3">
                                <div className="relative overflow-hidden rounded-xl border bg-slate-950">
                                    <ShimmerImage
                                        src={
                                            galleryActivity.dokumentasi[
                                                galleryIndex
                                            ]?.url
                                        }
                                        alt={`Dokumentasi ${galleryIndex + 1}`}
                                        shimmerDark
                                        containerClassName="flex min-h-[260px] items-center justify-center bg-slate-950 sm:min-h-[340px]"
                                        className="mx-auto max-h-[420px] w-full object-contain"
                                    />
                                    {galleryActivity.dokumentasi.length > 1 && (
                                        <>
                                            <button
                                                type="button"
                                                onClick={() =>
                                                    setGalleryIndex((i) =>
                                                        i === 0
                                                            ? galleryActivity
                                                                  .dokumentasi
                                                                  .length - 1
                                                            : i - 1
                                                    )
                                                }
                                                className="absolute top-1/2 left-2 -translate-y-1/2 rounded-full bg-black/60 p-2 text-white hover:bg-black/80"
                                            >
                                                <ChevronLeft className="size-4" />
                                            </button>
                                            <button
                                                type="button"
                                                onClick={() =>
                                                    setGalleryIndex((i) =>
                                                        i ===
                                                        galleryActivity
                                                            .dokumentasi
                                                            .length -
                                                            1
                                                            ? 0
                                                            : i + 1
                                                    )
                                                }
                                                className="absolute top-1/2 right-2 -translate-y-1/2 rounded-full bg-black/60 p-2 text-white hover:bg-black/80"
                                            >
                                                <ChevronRight className="size-4" />
                                            </button>
                                        </>
                                    )}
                                </div>

                                {galleryActivity.dokumentasi.length > 1 && (
                                    <div className="flex gap-2 overflow-x-auto pb-1">
                                        {galleryActivity.dokumentasi.map(
                                            (photo, i) => (
                                                <button
                                                    key={photo.path}
                                                    type="button"
                                                    onClick={() =>
                                                        setGalleryIndex(i)
                                                    }
                                                    className={`h-14 w-20 shrink-0 overflow-hidden rounded-lg border-2 transition ${
                                                        i === galleryIndex
                                                            ? 'border-[#006565]'
                                                            : 'border-transparent opacity-65 hover:opacity-100'
                                                    }`}
                                                >
                                                    <ShimmerImage
                                                        src={photo.url}
                                                        alt={`Thumb ${i + 1}`}
                                                        containerClassName="h-full w-full"
                                                        className="h-full w-full object-cover"
                                                    />
                                                </button>
                                            )
                                        )}
                                    </div>
                                )}

                                {galleryActivity.keterangan && (
                                    <p className="rounded-lg bg-slate-50 p-3 text-xs text-slate-700 dark:bg-slate-900 dark:text-slate-300">
                                        {galleryActivity.keterangan}
                                    </p>
                                )}

                                {galleryActivity.latitude !== null &&
                                    galleryActivity.longitude !== null && (
                                        <div className="flex justify-end">
                                            <Button
                                                type="button"
                                                size="sm"
                                                variant="outline"
                                                asChild
                                                className="h-8 gap-1.5 text-xs font-bold"
                                            >
                                                <a
                                                    href={`https://www.google.com/maps?q=${galleryActivity.latitude},${galleryActivity.longitude}`}
                                                    target="_blank"
                                                    rel="noreferrer"
                                                >
                                                    <ExternalLink className="size-3.5" />
                                                    Buka di Google Maps
                                                </a>
                                            </Button>
                                        </div>
                                    )}
                            </div>
                        )}
                </DialogContent>
            </Dialog>
        </div>
    );
}
