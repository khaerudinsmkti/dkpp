import { Head, router } from '@inertiajs/react';
import {
    Calendar,
    ChevronLeft,
    ChevronRight,
    Clock,
    Database,
    KeyRound,
    Loader2,
    RefreshCw,
    Wheat,
} from 'lucide-react';
import React, { useState } from 'react';
import { toast } from 'sonner';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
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

interface ProducerRecordRow {
    id: number;
    recorded_date: string;
    gkp_petani: number | null;
    gkp_penggilingan: number | null;
    gkg_penggilingan: number | null;
    beras_medium_penggilingan: number | null;
    beras_premium_penggilingan: number | null;
    sapi_hidup: number | null;
    notes: string | null;
    updated_at: string | null;
}

interface PaginatedProducerRecords {
    data: ProducerRecordRow[];
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    from: number | null;
    to: number | null;
}

interface Props {
    todayDate: string;
    recentRecords: PaginatedProducerRecords;
    perPage: number;
    statistics: {
        total_records: number;
        latest_date: string | null;
    };
    bapanasSync: {
        has_token: boolean;
        token_masked: string | null;
        token_expires_at: string | null;
        token_subject: string | null;
        auto_sync_enabled: boolean;
        sync_time: string;
        last_auto_sync_at: string | null;
        last_auto_sync_summary: string | null;
    };
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dashboard', href: dashboard() },
    { title: 'Panel Harga', href: '/panel-harga' },
    { title: 'Sync Harga Produsen', href: '/panel-harga/produsen' },
];

function formatPrice(val: number | null | undefined): string {
    if (val === null || val === undefined || val <= 0) {
        return '-';
    }

    return 'Rp ' + Math.round(val).toLocaleString('id-ID');
}

export default function PanelHargaProdusenIndex({
    todayDate,
    recentRecords,
    perPage,
    statistics,
    bapanasSync,
}: Props) {
    const [startDate, setStartDate] = useState(todayDate);
    const [endDate, setEndDate] = useState(todayDate);
    const [syncing, setSyncing] = useState(false);

    const [autoEnabled, setAutoEnabled] = useState(
        bapanasSync.auto_sync_enabled,
    );
    const [syncTime, setSyncTime] = useState(
        (bapanasSync.sync_time || '16:30').slice(0, 5),
    );
    const [savingSchedule, setSavingSchedule] = useState(false);

    const [tokenInput, setTokenInput] = useState('');
    const [savingToken, setSavingToken] = useState(false);

    const handleSync = () => {
        setSyncing(true);
        router.post(
            '/panel-harga/produsen/sync',
            {
                start_date: startDate,
                end_date: endDate,
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    toast.success('Penarikan harga produsen selesai.');
                },
                onError: (err) => {
                    toast.error(
                        String(
                            Object.values(err)[0] ||
                                'Gagal menarik data produsen Bapanas.',
                        ),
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
            '/panel-harga/produsen/schedule',
            {
                auto_sync_enabled: autoEnabled,
                sync_time: syncTime.slice(0, 5),
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    toast.success('Jadwal sinkronisasi produsen disimpan.');
                },
                onError: (err) => {
                    toast.error(
                        String(
                            Object.values(err)[0] || 'Gagal menyimpan jadwal.',
                        ),
                    );
                },
                onFinish: () => setSavingSchedule(false),
            },
        );
    };

    const handlePageChange = (page: number, nextPerPage = perPage) => {
        router.get(
            '/panel-harga/produsen',
            { page, per_page: nextPerPage },
            { preserveState: true, preserveScroll: true },
        );
    };

    const handleSaveToken = (e: React.FormEvent) => {
        e.preventDefault();
        setSavingToken(true);
        router.post(
            '/panel-harga/produsen/token',
            { token: tokenInput.trim() },
            {
                preserveScroll: true,
                onSuccess: () => {
                    toast.success('Token Bearer produsen diperbarui.');
                    setTokenInput('');
                },
                onError: (err) => {
                    toast.error(
                        String(
                            Object.values(err)[0] || 'Gagal menyimpan token.',
                        ),
                    );
                },
                onFinish: () => setSavingToken(false),
            },
        );
    };

    return (
        <>
            <Head title="Sync Harga Produsen Bapanas" />

            <div className="space-y-6 p-4 md:p-6">
                {/* Header */}
                <div className="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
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
                            <Wheat className="h-6 w-6 text-emerald-600" />
                            Sinkronisasi Harga Produsen Bapanas
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            Tarik otomatis harian dan tarik manual rentang
                            tanggal dari API Bapanas ke tabel{' '}
                            <code className="rounded bg-muted px-1 py-0.5 text-xs">
                                producer_prices
                            </code>
                            .
                        </p>
                    </div>

                    <div className="flex flex-wrap items-center gap-1.5 rounded-lg border bg-card px-2.5 py-1.5">
                        <span className="text-xs font-medium text-muted-foreground">
                            Rentang:
                        </span>
                        <Input
                            type="date"
                            value={startDate}
                            onChange={(e) => setStartDate(e.target.value)}
                            className="h-8 w-[140px] text-xs"
                        />
                        <span className="text-xs text-muted-foreground">
                            s.d.
                        </span>
                        <Input
                            type="date"
                            value={endDate}
                            onChange={(e) => setEndDate(e.target.value)}
                            className="h-8 w-[140px] text-xs"
                        />
                        <Button
                            size="sm"
                            onClick={handleSync}
                            disabled={syncing || !bapanasSync.has_token}
                            className="h-8 bg-emerald-600 text-white hover:bg-emerald-700"
                        >
                            {syncing ? (
                                <Loader2 className="mr-1.5 h-3.5 w-3.5 animate-spin" />
                            ) : (
                                <RefreshCw className="mr-1.5 h-3.5 w-3.5" />
                            )}
                            {syncing ? 'Menarik Data...' : 'Tarik Data Sekarang'}
                        </Button>
                    </div>
                </div>

                {/* Summary Cards */}
                <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
                    <Card>
                        <CardContent className="flex items-center justify-between pt-6">
                            <div>
                                <p className="text-xs font-medium text-muted-foreground">
                                    Total Catatan Harga Produsen
                                </p>
                                <p className="mt-1 text-2xl font-bold">
                                    {statistics.total_records.toLocaleString(
                                        'id-ID',
                                    )}{' '}
                                    Hari
                                </p>
                            </div>
                            <Database className="h-8 w-8 text-emerald-600/80" />
                        </CardContent>
                    </Card>

                    <Card>
                        <CardContent className="flex items-center justify-between pt-6">
                            <div>
                                <p className="text-xs font-medium text-muted-foreground">
                                    Tanggal Data Terbaru
                                </p>
                                <p className="mt-1 text-2xl font-bold">
                                    {statistics.latest_date ?? '-'}
                                </p>
                            </div>
                            <Calendar className="h-8 w-8 text-blue-600/80" />
                        </CardContent>
                    </Card>

                    <Card>
                        <CardContent className="flex items-center justify-between pt-6">
                            <div>
                                <p className="text-xs font-medium text-muted-foreground">
                                    Sinkronisasi Terakhir
                                </p>
                                <p className="mt-1 text-sm font-semibold">
                                    {bapanasSync.last_auto_sync_at ??
                                        'Belum pernah'}
                                </p>
                                <p className="mt-0.5 text-xs text-muted-foreground">
                                    Auto: {bapanasSync.sync_time} WIB
                                </p>
                            </div>
                            <Clock className="h-8 w-8 text-amber-600/80" />
                        </CardContent>
                    </Card>
                </div>

                {/* Pengaturan Jadwal & Token */}
                <div className="grid grid-cols-1 gap-4 lg:grid-cols-2">
                    <Card>
                        <CardHeader className="pb-3">
                            <CardTitle className="flex items-center gap-2 text-base">
                                <Clock className="h-4 w-4 text-blue-600" />
                                Jadwal Tarik Otomatis Harian
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <form
                                onSubmit={handleSaveSchedule}
                                className="space-y-3"
                            >
                                <div className="flex items-center justify-between">
                                    <Label htmlFor="prod-auto-toggle">
                                        Aktifkan Sinkronisasi Harian Otomatis
                                    </Label>
                                    <input
                                        id="prod-auto-toggle"
                                        type="checkbox"
                                        checked={autoEnabled}
                                        onChange={(e) =>
                                            setAutoEnabled(e.target.checked)
                                        }
                                        className="h-4 w-4 accent-emerald-600"
                                    />
                                </div>
                                <div className="flex items-end gap-2">
                                    <div className="flex-1">
                                        <Label
                                            htmlFor="prod-sync-time"
                                            className="text-xs"
                                        >
                                            Jam Eksekusi (WIB)
                                        </Label>
                                        <Input
                                            id="prod-sync-time"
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
                                {bapanasSync.last_auto_sync_summary && (
                                    <p className="rounded-md bg-muted/60 px-3 py-2 text-xs text-muted-foreground">
                                        <strong>Log Terakhir:</strong>{' '}
                                        {bapanasSync.last_auto_sync_summary}
                                    </p>
                                )}
                            </form>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader className="pb-3">
                            <CardTitle className="flex items-center justify-between text-base">
                                <span className="flex items-center gap-2">
                                    <KeyRound className="h-4 w-4 text-amber-600" />
                                    Token Bearer API Produsen
                                </span>
                                <Badge
                                    variant={
                                        bapanasSync.has_token
                                            ? 'default'
                                            : 'destructive'
                                    }
                                >
                                    {bapanasSync.has_token
                                        ? 'Terpasang'
                                        : 'Belum Ada'}
                                </Badge>
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <form
                                onSubmit={handleSaveToken}
                                className="space-y-3"
                            >
                                {bapanasSync.has_token && (
                                    <p className="text-xs text-muted-foreground">
                                        Token aktif:{' '}
                                        <code className="rounded bg-muted px-1">
                                            {bapanasSync.token_masked}
                                        </code>
                                        {bapanasSync.token_subject &&
                                            ` • Sub: ${bapanasSync.token_subject}`}
                                        {bapanasSync.token_expires_at &&
                                            ` • Exp: ${bapanasSync.token_expires_at}`}
                                    </p>
                                )}
                                <div className="flex gap-2">
                                    <Input
                                        type="password"
                                        placeholder="Tempel token Bearer baru jika ingin mengganti..."
                                        value={tokenInput}
                                        onChange={(e) =>
                                            setTokenInput(e.target.value)
                                        }
                                    />
                                    <Button
                                        type="submit"
                                        variant="outline"
                                        disabled={
                                            savingToken ||
                                            tokenInput.trim().length < 20
                                        }
                                    >
                                        {savingToken
                                            ? 'Menyimpan...'
                                            : 'Simpan Token'}
                                    </Button>
                                </div>
                            </form>
                        </CardContent>
                    </Card>
                </div>

                {/* Tabel Harga Produsen Tersimpan */}
                <Card>
                    <CardHeader className="flex flex-col gap-3 pb-3 sm:flex-row sm:items-center sm:justify-between">
                        <CardTitle className="text-base">
                            Data Harga Produsen Terbaru (Tabel{' '}
                            <code className="rounded bg-muted px-1 text-xs">
                                producer_prices
                            </code>
                            )
                        </CardTitle>
                        <div className="flex items-center gap-2 text-xs">
                            <span className="text-muted-foreground">
                                Tampilkan:
                            </span>
                            <Select
                                value={String(perPage)}
                                onValueChange={(v) =>
                                    handlePageChange(1, Number(v))
                                }
                            >
                                <SelectTrigger className="h-8 w-[84px] text-xs">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="10">10</SelectItem>
                                    <SelectItem value="25">25</SelectItem>
                                    <SelectItem value="50">50</SelectItem>
                                    <SelectItem value="100">100</SelectItem>
                                </SelectContent>
                            </Select>
                        </div>
                    </CardHeader>
                    <CardContent>
                        {recentRecords.data.length === 0 ? (
                            <p className="py-8 text-center text-sm text-muted-foreground">
                                Belum ada data harga produsen tersimpan.
                            </p>
                        ) : (
                            <>
                                <div className="overflow-x-auto">
                                    <table className="w-full border-collapse text-sm">
                                        <thead>
                                            <tr className="border-b bg-muted/50 text-left text-xs font-semibold uppercase">
                                                <th className="px-3 py-2.5">
                                                    Tanggal
                                                </th>
                                                <th className="px-3 py-2.5 text-right">
                                                    GKP Petani
                                                </th>
                                                <th className="px-3 py-2.5 text-right">
                                                    GKP Penggilingan
                                                </th>
                                                <th className="px-3 py-2.5 text-right">
                                                    GKG Penggilingan
                                                </th>
                                                <th className="px-3 py-2.5 text-right">
                                                    Beras Medium
                                                </th>
                                                <th className="px-3 py-2.5 text-right">
                                                    Beras Premium
                                                </th>
                                                <th className="px-3 py-2.5 text-right">
                                                    Sapi Hidup
                                                </th>
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y">
                                            {recentRecords.data.map((row) => (
                                                <tr
                                                    key={row.id}
                                                    className="hover:bg-muted/30"
                                                >
                                                    <td className="px-3 py-2 font-medium whitespace-nowrap">
                                                        {row.recorded_date}
                                                    </td>
                                                    <td className="px-3 py-2 text-right tabular-nums">
                                                        {formatPrice(
                                                            row.gkp_petani,
                                                        )}
                                                    </td>
                                                    <td className="px-3 py-2 text-right tabular-nums">
                                                        {formatPrice(
                                                            row.gkp_penggilingan,
                                                        )}
                                                    </td>
                                                    <td className="px-3 py-2 text-right tabular-nums">
                                                        {formatPrice(
                                                            row.gkg_penggilingan,
                                                        )}
                                                    </td>
                                                    <td className="px-3 py-2 text-right tabular-nums">
                                                        {formatPrice(
                                                            row.beras_medium_penggilingan,
                                                        )}
                                                    </td>
                                                    <td className="px-3 py-2 text-right tabular-nums">
                                                        {formatPrice(
                                                            row.beras_premium_penggilingan,
                                                        )}
                                                    </td>
                                                    <td className="px-3 py-2 text-right tabular-nums">
                                                        {formatPrice(
                                                            row.sapi_hidup,
                                                        )}
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>

                                <div className="mt-4 flex flex-col gap-3 border-t pt-3 sm:flex-row sm:items-center sm:justify-between">
                                    <p className="text-xs text-muted-foreground">
                                        Menampilkan{' '}
                                        <strong>
                                            {recentRecords.from ?? 0}
                                        </strong>
                                        –
                                        <strong>{recentRecords.to ?? 0}</strong>{' '}
                                        dari{' '}
                                        <strong>
                                            {recentRecords.total.toLocaleString(
                                                'id-ID',
                                            )}
                                        </strong>{' '}
                                        data (Halaman{' '}
                                        {recentRecords.current_page} dari{' '}
                                        {recentRecords.last_page})
                                    </p>

                                    <div className="flex items-center gap-1.5">
                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="sm"
                                            disabled={
                                                recentRecords.current_page <= 1
                                            }
                                            onClick={() =>
                                                handlePageChange(
                                                    recentRecords.current_page -
                                                        1,
                                                )
                                            }
                                            className="h-8 text-xs"
                                        >
                                            <ChevronLeft className="mr-1 h-3.5 w-3.5" />
                                            Sebelumnya
                                        </Button>
                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="sm"
                                            disabled={
                                                recentRecords.current_page >=
                                                recentRecords.last_page
                                            }
                                            onClick={() =>
                                                handlePageChange(
                                                    recentRecords.current_page +
                                                        1,
                                                )
                                            }
                                            className="h-8 text-xs"
                                        >
                                            Berikutnya
                                            <ChevronRight className="ml-1 h-3.5 w-3.5" />
                                        </Button>
                                    </div>
                                </div>
                            </>
                        )}
                    </CardContent>
                </Card>
            </div>
        </>
    );
}
