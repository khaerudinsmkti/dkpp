import { Head, router } from '@inertiajs/react';
import {
    Calendar,
    CheckCircle2,
    Clock,
    Database,
    Download,
    ExternalLink,
    FileText,
    Loader2,
    MapPin,
    RefreshCw,
    Scale,
    Search,
    Trash2,
    TrendingDown,
    TrendingUp,
} from 'lucide-react';
import React, { useMemo, useState } from 'react';
import { toast } from 'sonner';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { dashboard } from '@/routes';
import type { BreadcrumbItem } from '@/types';

interface CityItem {
    id: number;
    province_id: string;
    city_id: number;
    city_name: string;
    short_name: string;
    is_reference: boolean;
    is_active: boolean;
}

interface ActiveCity {
    city_id: number;
    city_name: string;
    short_name: string;
    is_reference: boolean;
}

interface CityPriceCell {
    price: number | null;
    yesterday_price: number | null;
    diff_vs_ref: number | null;
    diff_pct_vs_ref: number | null;
    synced_at: string | null;
}

interface MatrixRow {
    bapanas_commodity_id: number;
    commodity_id: number | null;
    commodity_name: string;
    unit: string;
    prices: Record<string, CityPriceCell>;
    avg_price: number | null;
    min_city: { city: string; price: number } | null;
    max_city: { city: string; price: number } | null;
}

interface ScheduleSetting {
    auto_sync_enabled: boolean;
    sync_time: string;
    last_auto_sync_date: string | null;
    last_auto_sync_at: string | null;
    last_auto_sync_summary: string | null;
}

interface Props {
    selectedDate: string;
    availableDates: string[];
    cities: CityItem[];
    activeCities: ActiveCity[];
    rows: MatrixRow[];
    scheduleSetting: ScheduleSetting;
    statistics: {
        total_records: number;
        selected_commodities: number;
        active_cities_count: number;
        last_synced_at: string | null;
    };
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dashboard', href: dashboard() },
    { title: 'Panel Harga', href: '/panel-harga' },
    { title: 'Banding Ciayumajakuning', href: '/panel-harga/ciayumajakuning' },
];

function formatRupiah(value: number | null | undefined): string {
    if (value === null || value === undefined || value <= 0) {
        return '-';
    }

    return 'Rp ' + Math.round(value).toLocaleString('id-ID');
}

export default function CiayumajakuningIndex({
    selectedDate,
    availableDates,
    cities,
    activeCities,
    rows,
    scheduleSetting,
    statistics,
}: Props) {
    const todayStr = new Date().toISOString().slice(0, 10);
    const [search, setSearch] = useState('');
    const [dateInput, setDateInput] = useState(selectedDate);
    const [syncStartDate, setSyncStartDate] = useState(todayStr);
    const [syncEndDate, setSyncEndDate] = useState(todayStr);
    const [syncing, setSyncing] = useState(false);
    const [savingSchedule, setSavingSchedule] = useState(false);
    const [autoSyncEnabled, setAutoSyncEnabled] = useState(
        scheduleSetting.auto_sync_enabled,
    );
    const [syncTime, setSyncTime] = useState(
        (scheduleSetting.sync_time || '16:00').slice(0, 5),
    );
    const [bulkDeleteOpen, setBulkDeleteOpen] = useState(false);
    const [bulkMonth, setBulkMonth] = useState(selectedDate.slice(0, 7));
    const [bulkCityId, setBulkCityId] = useState('ALL');
    const [bulkDeleting, setBulkDeleting] = useState(false);
    const [pdfPreviewOpen, setPdfPreviewOpen] = useState(false);

    const nonIndramayuCities = useMemo(
        () => cities.filter((c) => !c.is_reference && c.city_id !== 170),
        [cities],
    );

    const pdfPreviewUrl = useMemo(() => {
        const params = new URLSearchParams({ date: selectedDate });
        if (search.trim()) {
            params.set('search', search.trim());
        }
        return `/panel-harga/ciayumajakuning/pdf?${params.toString()}`;
    }, [selectedDate, search]);

    const handleBulkDeleteMonthly = (e: React.FormEvent) => {
        e.preventDefault();
        setBulkDeleting(true);
        router.delete('/panel-harga/ciayumajakuning/bulk-monthly', {
            data: {
                month: bulkMonth,
                city_id: bulkCityId,
            },
            preserveScroll: true,
            onSuccess: () => {
                toast.success(
                    'Data harga bulanan (selain Indramayu) berhasil dihapus.',
                );
                setBulkDeleteOpen(false);
            },
            onError: (errs) => {
                toast.error(
                    Object.values(errs)[0] ??
                        'Gagal menghapus data harga bulanan.',
                );
            },
            onFinish: () => setBulkDeleting(false),
        });
    };

    const filteredRows = useMemo(() => {
        const q = search.trim().toLowerCase();
        if (!q) {
            return rows;
        }

        return rows.filter((row) =>
            row.commodity_name.toLowerCase().includes(q),
        );
    }, [rows, search]);

    const handleDateChange = (newDate: string) => {
        setDateInput(newDate);
        router.get(
            '/panel-harga/ciayumajakuning',
            { date: newDate },
            { preserveState: true, preserveScroll: true },
        );
    };

    const handleSyncNow = () => {
        setSyncing(true);
        router.post(
            '/panel-harga/ciayumajakuning/sync',
            {
                start_date: syncStartDate,
                end_date: syncEndDate,
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    toast.success('Penarikan data Ciayumajakuning selesai.');
                },
                onError: (errs) => {
                    toast.error(
                        Object.values(errs)[0] ??
                            'Gagal menarik data dari API Bapanas.',
                    );
                },
                onFinish: () => setSyncing(false),
            },
        );
    };

    const handleSaveSchedule = (e: React.FormEvent) => {
        e.preventDefault();
        setSavingSchedule(true);
        router.post(
            '/panel-harga/ciayumajakuning/schedule',
            {
                auto_sync_enabled: autoSyncEnabled,
                sync_time: syncTime.slice(0, 5),
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    toast.success('Jadwal sinkronisasi otomatis disimpan.');
                },
                onError: (errs) => {
                    toast.error(
                        Object.values(errs)[0] ??
                            'Gagal menyimpan jadwal sinkronisasi.',
                    );
                },
                onFinish: () => setSavingSchedule(false),
            },
        );
    };

    const handleToggleCity = (city: CityItem) => {
        router.post(
            `/panel-harga/ciayumajakuning/cities/${city.id}/toggle`,
            {},
            {
                preserveScroll: true,
                onSuccess: () => {
                    toast.success(
                        `${city.city_name} ${city.is_active ? 'dinonaktifkan' : 'diaktifkan'}.`,
                    );
                },
            },
        );
    };

    const handleExportCsv = () => {
        if (filteredRows.length === 0) {
            toast.error('Tidak ada data untuk diunduh.');
            return;
        }

        const headers = [
            'No',
            'Komoditas',
            'Satuan',
            ...activeCities.map((c) => c.city_name),
            'Rata-rata Ciayumajakuning',
            'Termurah',
            'Termahal',
        ];

        const csvRows = [
            headers.join(';'),
            ...filteredRows.map((row, idx) => {
                const cityCols = activeCities.map((c) => {
                    const cell = row.prices[String(c.city_id)];
                    return cell?.price && cell.price > 0
                        ? Math.round(cell.price)
                        : '';
                });

                return [
                    idx + 1,
                    `"${row.commodity_name.replace(/"/g, '""')}"`,
                    `"${row.unit}"`,
                    ...cityCols,
                    row.avg_price ? Math.round(row.avg_price) : '',
                    row.min_city
                        ? `"${row.min_city.city} (${Math.round(row.min_city.price)})"`
                        : '',
                    row.max_city
                        ? `"${row.max_city.city} (${Math.round(row.max_city.price)})"`
                        : '',
                ].join(';');
            }),
        ];

        const blob = new Blob(['\uFEFF' + csvRows.join('\n')], {
            type: 'text/csv;charset=utf-8;',
        });
        const url = URL.createObjectURL(blob);
        const link = document.createElement('a');
        link.href = url;
        link.setAttribute(
            'download',
            `perbandingan-harga-ciayumajakuning-${selectedDate}.csv`,
        );
        document.body.appendChild(link);
        link.click();
        document.body.removeChild(link);
        URL.revokeObjectURL(url);
    };

    return (
        <>
            <Head title="Perbandingan Harga Konsumen Ciayumajakuning" />

            <div className="space-y-6 p-4 md:p-6">
                {/* Header */}
                <div className="flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
                    <div>
                        <div className="flex items-center gap-2 text-xs text-muted-foreground">
                            {breadcrumbs.map((b, i) => (
                                <React.Fragment key={b.title}>
                                    {i > 0 && <span>/</span>}
                                    <span>{b.title}</span>
                                </React.Fragment>
                            ))}
                        </div>
                        <h1 className="mt-1 flex items-center gap-2 text-xl font-bold tracking-tight md:text-2xl">
                            <Scale className="h-6 w-6 text-emerald-600" />
                            Perbandingan Harga Konsumen Ciayumajakuning
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            Data tarikan khusus wilayah Ciayumajakuning dari API
                            Panel Harga Bapanas (tersimpan di tabel terpisah{' '}
                            <code className="rounded bg-muted px-1 py-0.5 text-xs">
                                harga_ciayumajakuning
                            </code>
                            ).
                        </p>
                    </div>

                    <div className="flex flex-wrap items-center gap-2">
                        <div className="flex flex-wrap items-center gap-1.5 rounded-lg border bg-card px-2.5 py-1.5">
                            <span className="text-xs font-medium text-muted-foreground">
                                Rentang:
                            </span>
                            <Input
                                type="date"
                                value={syncStartDate}
                                onChange={(e) =>
                                    setSyncStartDate(e.target.value)
                                }
                                className="h-8 w-[140px] text-xs"
                                title="Tanggal Mulai"
                            />
                            <span className="text-xs text-muted-foreground">
                                s.d.
                            </span>
                            <Input
                                type="date"
                                value={syncEndDate}
                                onChange={(e) => setSyncEndDate(e.target.value)}
                                className="h-8 w-[140px] text-xs"
                                title="Tanggal Selesai"
                            />
                            <Button
                                size="sm"
                                onClick={handleSyncNow}
                                disabled={syncing}
                                className="h-8 bg-emerald-600 text-white hover:bg-emerald-700"
                            >
                                {syncing ? (
                                    <Loader2 className="mr-1.5 h-3.5 w-3.5 animate-spin" />
                                ) : (
                                    <RefreshCw className="mr-1.5 h-3.5 w-3.5" />
                                )}
                                {syncing
                                    ? 'Menarik Data...'
                                    : 'Tarik Data Sekarang'}
                            </Button>
                        </div>
                        <Button
                            variant="outline"
                            onClick={() => setPdfPreviewOpen(true)}
                            disabled={filteredRows.length === 0}
                        >
                            <FileText className="mr-2 h-4 w-4" />
                            Preview PDF
                        </Button>
                        <Button
                            variant="outline"
                            onClick={handleExportCsv}
                            disabled={filteredRows.length === 0}
                        >
                            <Download className="mr-2 h-4 w-4" />
                            Export CSV
                        </Button>
                        <Button
                            variant="outline"
                            onClick={() => setBulkDeleteOpen(true)}
                            className="border-rose-300 text-rose-700 hover:bg-rose-50 hover:text-rose-800 dark:border-rose-800 dark:text-rose-400 dark:hover:bg-rose-950/40"
                        >
                            <Trash2 className="mr-2 h-4 w-4" />
                            Hapus Masal Bulanan
                        </Button>
                    </div>
                </div>

                {/* Summary Cards */}
                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <Card>
                        <CardContent className="flex items-center justify-between pt-6">
                            <div>
                                <p className="text-xs font-medium text-muted-foreground">
                                    Kab/Kota Aktif
                                </p>
                                <p className="mt-1 text-2xl font-bold">
                                    {statistics.active_cities_count} Daerah
                                </p>
                                <p className="mt-0.5 text-xs text-muted-foreground">
                                    Wilayah Ciayumajakuning
                                </p>
                            </div>
                            <MapPin className="h-8 w-8 text-emerald-600/80" />
                        </CardContent>
                    </Card>

                    <Card>
                        <CardContent className="flex items-center justify-between pt-6">
                            <div>
                                <p className="text-xs font-medium text-muted-foreground">
                                    Komoditas Terbanding
                                </p>
                                <p className="mt-1 text-2xl font-bold">
                                    {statistics.selected_commodities} Item
                                </p>
                                <p className="mt-0.5 text-xs text-muted-foreground">
                                    Tanggal {selectedDate}
                                </p>
                            </div>
                            <Scale className="h-8 w-8 text-blue-600/80" />
                        </CardContent>
                    </Card>

                    <Card>
                        <CardContent className="flex items-center justify-between pt-6">
                            <div>
                                <p className="text-xs font-medium text-muted-foreground">
                                    Total Arsip Tabel Khusus
                                </p>
                                <p className="mt-1 text-2xl font-bold">
                                    {statistics.total_records.toLocaleString(
                                        'id-ID',
                                    )}
                                </p>
                                <p className="mt-0.5 text-xs text-muted-foreground">
                                    Baris di harga_ciayumajakuning
                                </p>
                            </div>
                            <Database className="h-8 w-8 text-violet-600/80" />
                        </CardContent>
                    </Card>

                    <Card>
                        <CardContent className="flex items-center justify-between pt-6">
                            <div>
                                <p className="text-xs font-medium text-muted-foreground">
                                    Sinkronisasi Terakhir
                                </p>
                                <p className="mt-1 text-sm font-semibold">
                                    {statistics.last_synced_at ?? 'Belum pernah'}
                                </p>
                                <p className="mt-0.5 text-xs text-muted-foreground">
                                    Auto: {scheduleSetting.sync_time} WIB
                                </p>
                            </div>
                            <Clock className="h-8 w-8 text-amber-600/80" />
                        </CardContent>
                    </Card>
                </div>

                {/* Wilayah & Jadwal Sinkronisasi */}
                <div className="grid grid-cols-1 gap-4 lg:grid-cols-3">
                    <Card className="lg:col-span-2">
                        <CardHeader className="pb-3">
                            <CardTitle className="text-base">
                                Daftar Wilayah Ciayumajakuning (Klik untuk
                                Aktif/Nonaktif)
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div className="flex flex-wrap gap-2">
                                {cities.map((city) => (
                                    <button
                                        key={city.id}
                                        type="button"
                                        onClick={() => handleToggleCity(city)}
                                        className={`inline-flex items-center gap-2 rounded-lg border px-3 py-2 text-xs font-medium transition ${
                                            city.is_active
                                                ? 'border-emerald-300 bg-emerald-50 text-emerald-900 hover:bg-emerald-100 dark:border-emerald-800 dark:bg-emerald-950/50 dark:text-emerald-200'
                                                : 'border-border bg-muted/50 text-muted-foreground hover:bg-muted'
                                        }`}
                                    >
                                        <CheckCircle2
                                            className={`h-3.5 w-3.5 ${
                                                city.is_active
                                                    ? 'text-emerald-600'
                                                    : 'text-muted-foreground/40'
                                            }`}
                                        />
                                        <span>{city.city_name}</span>
                                        <span className="text-[10px] opacity-70">
                                            (ID: {city.city_id})
                                        </span>
                                        {city.is_reference && (
                                            <Badge
                                                variant="secondary"
                                                className="ml-1 bg-emerald-600 px-1.5 py-0 text-[10px] text-white"
                                            >
                                                Acuan
                                            </Badge>
                                        )}
                                    </button>
                                ))}
                            </div>
                            {scheduleSetting.last_auto_sync_summary && (
                                <p className="mt-3 rounded-md bg-muted/60 px-3 py-2 text-xs text-muted-foreground">
                                    <strong>Log Terakhir:</strong>{' '}
                                    {scheduleSetting.last_auto_sync_summary}
                                </p>
                            )}
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader className="pb-3">
                            <CardTitle className="text-base">
                                Jadwal Tarik Otomatis Harian
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <form
                                onSubmit={handleSaveSchedule}
                                className="space-y-3"
                            >
                                <div className="flex items-center justify-between">
                                    <Label htmlFor="auto-sync-toggle">
                                        Aktifkan Sinkronisasi Harian
                                    </Label>
                                    <input
                                        id="auto-sync-toggle"
                                        type="checkbox"
                                        checked={autoSyncEnabled}
                                        onChange={(e) =>
                                            setAutoSyncEnabled(e.target.checked)
                                        }
                                        className="h-4 w-4 accent-emerald-600"
                                    />
                                </div>
                                <div className="flex items-end gap-2">
                                    <div className="flex-1">
                                        <Label
                                            htmlFor="sync-time"
                                            className="text-xs"
                                        >
                                            Jam Eksekusi (WIB)
                                        </Label>
                                        <Input
                                            id="sync-time"
                                            type="time"
                                            value={syncTime}
                                            onChange={(e) =>
                                                setSyncTime(e.target.value)
                                            }
                                            className="mt-1"
                                        />
                                    </div>
                                    <Button
                                        type="submit"
                                        variant="secondary"
                                        disabled={savingSchedule}
                                    >
                                        {savingSchedule
                                            ? 'Menyimpan...'
                                            : 'Simpan Jadwal'}
                                    </Button>
                                </div>
                            </form>
                        </CardContent>
                    </Card>
                </div>

                {/* Filter Bar & Matriks Perbandingan */}
                <Card>
                    <CardHeader className="pb-3">
                        <div className="flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
                            <CardTitle className="text-base">
                                Tabel Perbandingan Harga Konsumen ({selectedDate}
                                )
                            </CardTitle>

                            <div className="flex flex-wrap items-center gap-2">
                                {availableDates.length > 0 && (
                                    <Select
                                        value={selectedDate}
                                        onValueChange={handleDateChange}
                                    >
                                        <SelectTrigger className="w-[170px]">
                                            <Calendar className="mr-2 h-4 w-4 text-muted-foreground" />
                                            <SelectValue placeholder="Pilih tanggal" />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {availableDates.map((d) => (
                                                <SelectItem key={d} value={d}>
                                                    {d}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                )}

                                <Input
                                    type="date"
                                    value={dateInput}
                                    onChange={(e) => {
                                        if (e.target.value) {
                                            handleDateChange(e.target.value);
                                        }
                                    }}
                                    className="w-[155px]"
                                />

                                <div className="relative w-full sm:w-[230px]">
                                    <Search className="absolute top-2.5 left-2.5 h-4 w-4 text-muted-foreground" />
                                    <Input
                                        placeholder="Cari komoditas..."
                                        value={search}
                                        onChange={(e) =>
                                            setSearch(e.target.value)
                                        }
                                        className="pl-8"
                                    />
                                </div>
                            </div>
                        </div>
                    </CardHeader>

                    <CardContent>
                        {filteredRows.length === 0 ? (
                            <div className="rounded-lg border border-dashed py-12 text-center">
                                <p className="text-sm font-medium text-muted-foreground">
                                    Belum ada data harga Ciayumajakuning untuk
                                    tanggal {selectedDate}.
                                </p>
                                <p className="mt-1 text-xs text-muted-foreground">
                                    Klik tombol{' '}
                                    <strong>Tarik Data Sekarang</strong> di atas
                                    untuk mengambil data dari API Bapanas.
                                </p>
                            </div>
                        ) : (
                            <div className="overflow-x-auto">
                                <table className="w-full border-collapse text-sm">
                                    <thead>
                                        <tr className="border-b bg-muted/50 text-left text-xs font-semibold uppercase">
                                            <th className="px-3 py-3 text-center">
                                                #
                                            </th>
                                            <th className="min-w-[190px] px-3 py-3">
                                                Komoditas
                                            </th>
                                            <th className="px-3 py-3">
                                                Satuan
                                            </th>
                                            {activeCities.map((city) => (
                                                <th
                                                    key={city.city_id}
                                                    className={`min-w-[135px] px-3 py-3 text-right ${
                                                        city.is_reference
                                                            ? 'bg-emerald-50/80 text-emerald-900 dark:bg-emerald-950/30 dark:text-emerald-200'
                                                            : ''
                                                    }`}
                                                >
                                                    <div>{city.short_name}</div>
                                                    {city.is_reference && (
                                                        <span className="text-[10px] font-normal text-emerald-700 dark:text-emerald-300">
                                                            (Acuan)
                                                        </span>
                                                    )}
                                                </th>
                                            ))}
                                            <th className="min-w-[120px] px-3 py-3 text-right">
                                                Rata-rata
                                            </th>
                                            <th className="min-w-[165px] px-3 py-3">
                                                Termurah / Termahal
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y">
                                        {filteredRows.map((row, idx) => (
                                            <tr
                                                key={row.bapanas_commodity_id}
                                                className="hover:bg-muted/30"
                                            >
                                                <td className="px-3 py-2.5 text-center text-xs text-muted-foreground">
                                                    {idx + 1}
                                                </td>
                                                <td className="px-3 py-2.5 font-medium">
                                                    {row.commodity_name}
                                                </td>
                                                <td className="px-3 py-2.5 text-xs text-muted-foreground">
                                                    {row.unit}
                                                </td>
                                                {activeCities.map((city) => {
                                                    const cell =
                                                        row.prices[
                                                            String(city.city_id)
                                                        ];
                                                    const diff =
                                                        cell?.diff_vs_ref;
                                                    return (
                                                        <td
                                                            key={city.city_id}
                                                            className={`px-3 py-2.5 text-right tabular-nums ${
                                                                city.is_reference
                                                                    ? 'bg-emerald-50/40 font-semibold dark:bg-emerald-950/15'
                                                                    : ''
                                                            }`}
                                                        >
                                                            <div>
                                                                {formatRupiah(
                                                                    cell?.price,
                                                                )}
                                                            </div>
                                                            {!city.is_reference &&
                                                                diff !== null &&
                                                                diff !==
                                                                    undefined && (
                                                                    <div
                                                                        className={`mt-0.5 inline-flex items-center gap-0.5 text-[11px] ${
                                                                            diff >
                                                                            0
                                                                                ? 'text-rose-600 dark:text-rose-400'
                                                                                : diff <
                                                                                    0
                                                                                  ? 'text-emerald-600 dark:text-emerald-400'
                                                                                  : 'text-muted-foreground'
                                                                        }`}
                                                                    >
                                                                        {diff >
                                                                        0 ? (
                                                                            <>
                                                                                <TrendingUp className="h-3 w-3" />
                                                                                +
                                                                                {Math.round(
                                                                                    diff,
                                                                                ).toLocaleString(
                                                                                    'id-ID',
                                                                                )}
                                                                            </>
                                                                        ) : diff <
                                                                          0 ? (
                                                                            <>
                                                                                <TrendingDown className="h-3 w-3" />
                                                                                {Math.round(
                                                                                    diff,
                                                                                ).toLocaleString(
                                                                                    'id-ID',
                                                                                )}
                                                                            </>
                                                                        ) : (
                                                                            <span>
                                                                                Sama
                                                                            </span>
                                                                        )}
                                                                    </div>
                                                                )}
                                                        </td>
                                                    );
                                                })}
                                                <td className="px-3 py-2.5 text-right font-medium tabular-nums">
                                                    {formatRupiah(
                                                        row.avg_price,
                                                    )}
                                                </td>
                                                <td className="px-3 py-2.5 text-xs">
                                                    {row.min_city &&
                                                    row.max_city ? (
                                                        <div className="space-y-0.5">
                                                            <div className="text-emerald-700 dark:text-emerald-400">
                                                                Min:{' '}
                                                                {
                                                                    row.min_city
                                                                        .city
                                                                }{' '}
                                                                (
                                                                {formatRupiah(
                                                                    row.min_city
                                                                        .price,
                                                                )}
                                                                )
                                                            </div>
                                                            <div className="text-rose-700 dark:text-rose-400">
                                                                Max:{' '}
                                                                {
                                                                    row.max_city
                                                                        .city
                                                                }{' '}
                                                                (
                                                                {formatRupiah(
                                                                    row.max_city
                                                                        .price,
                                                                )}
                                                                )
                                                            </div>
                                                        </div>
                                                    ) : (
                                                        '-'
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
            </div>

            {/* Modal Preview PDF */}
            <Dialog open={pdfPreviewOpen} onOpenChange={setPdfPreviewOpen}>
                <DialogContent className="max-w-5xl">
                    <DialogHeader>
                        <DialogTitle className="flex items-center justify-between pr-6">
                            <span>
                                Preview PDF Perbandingan Harga ({selectedDate})
                            </span>
                            <Button variant="outline" size="sm" asChild>
                                <a
                                    href={pdfPreviewUrl}
                                    target="_blank"
                                    rel="noopener noreferrer"
                                >
                                    <ExternalLink className="mr-1.5 h-3.5 w-3.5" />
                                    Buka di Tab Baru
                                </a>
                            </Button>
                        </DialogTitle>
                        <DialogDescription>
                            Laporan perbandingan harga konsumen wilayah
                            Ciayumajakuning format A4 Landscape.
                        </DialogDescription>
                    </DialogHeader>
                    <div className="overflow-hidden rounded-md border bg-muted/20">
                        {pdfPreviewOpen && (
                            <iframe
                                src={pdfPreviewUrl}
                                title="Preview PDF Ciayumajakuning"
                                className="h-[72vh] w-full"
                            />
                        )}
                    </div>
                </DialogContent>
            </Dialog>

            {/* Modal Hapus Masal Bulanan (Selain Kab. Indramayu) */}
            <Dialog open={bulkDeleteOpen} onOpenChange={setBulkDeleteOpen}>
                <DialogContent className="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle className="text-rose-700 dark:text-rose-400">
                            Hapus Masal Harga Bulanan (Selain Indramayu)
                        </DialogTitle>
                        <DialogDescription>
                            Menghapus data tarikan pada tabel{' '}
                            <code className="rounded bg-muted px-1 py-0.5 text-xs">
                                harga_ciayumajakuning
                            </code>{' '}
                            untuk bulan tertentu.
                        </DialogDescription>
                    </DialogHeader>

                    <form
                        onSubmit={handleBulkDeleteMonthly}
                        className="space-y-4"
                    >
                        <div className="rounded-md border border-amber-300 bg-amber-50 p-3 text-xs text-amber-900 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-200">
                            <strong>Perlindungan Data:</strong> Data{' '}
                            <strong>Kab. Indramayu</strong> dan data pada tabel{' '}
                            <strong>Harga Konsumen</strong> utama{' '}
                            <strong>tidak akan dihapus</strong>.
                        </div>

                        <div className="space-y-1.5">
                            <Label htmlFor="bulk-month">Pilih Bulan</Label>
                            <Input
                                id="bulk-month"
                                type="month"
                                value={bulkMonth}
                                onChange={(e) => setBulkMonth(e.target.value)}
                                required
                            />
                        </div>

                        <div className="space-y-1.5">
                            <Label>Wilayah yang Dihapus</Label>
                            <Select
                                value={bulkCityId}
                                onValueChange={setBulkCityId}
                            >
                                <SelectTrigger>
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="ALL">
                                        Semua Wilayah Selain Kab. Indramayu
                                    </SelectItem>
                                    {nonIndramayuCities.map((c) => (
                                        <SelectItem
                                            key={c.city_id}
                                            value={String(c.city_id)}
                                        >
                                            {c.city_name} (ID: {c.city_id})
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>

                        <DialogFooter>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setBulkDeleteOpen(false)}
                            >
                                Batal
                            </Button>
                            <Button
                                type="submit"
                                variant="destructive"
                                disabled={bulkDeleting}
                            >
                                {bulkDeleting ? 'Menghapus...' : 'Hapus Data'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </>
    );
}
