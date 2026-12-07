import { Head, router } from '@inertiajs/react';
import {
    Calendar,
    CheckCircle2,
    Clock,
    Copy,
    Database,
    Edit3,
    Image as ImageIcon,
    Layers,
    Loader2,
    MapPin,
    Plus,
    RefreshCw,
    Search,
    Trash2,
    TrendingDown,
    TrendingUp,
    Upload,
    X,
    XCircle,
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

interface SilindaRow {
    id: number | null;
    silinda_commodity_id: number;
    commodity_id: number;
    commodity_name: string;
    unit: string;
    image_url: string | null;
    price: number | null;
    prev_price: number | null;
    diff: number | null;
    synced_at: string | null;
}

interface SilindaCommodityItem {
    id: number;
    commodity_id: number;
    name: string;
    unit: string;
    image: string | null;
    image_url: string | null;
    order: number;
    is_active: boolean;
}

interface ScheduleSettingInfo {
    auto_sync_enabled: boolean;
    sync_time: string;
    push_token: string | null;
    last_auto_sync_date: string | null;
    last_auto_sync_status: string | null;
    last_auto_sync_message: string | null;
}

interface PageProps {
    selectedDate: string;
    prevDate: string | null;
    availableDates: string[];
    rows: SilindaRow[];
    commodities: SilindaCommodityItem[];
    scheduleSetting: ScheduleSettingInfo;
    statistics: {
        total_records: number;
        today_count: number;
        selected_count: number;
        total_commodities: number;
        managed_count: number;
        location_label: string;
        schedule_label: string;
        last_synced_at: string | null;
    };
}

function formatRupiah(val: number | null): string {
    if (val === null || val === undefined || val <= 0) return '-';
    return new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        maximumFractionDigits: 0,
    }).format(val);
}

function formatDateIndo(ymd: string): string {
    if (!ymd) return '-';
    const dt = new Date(`${ymd}T00:00:00`);
    if (Number.isNaN(dt.getTime())) return ymd;
    return new Intl.DateTimeFormat('id-ID', {
        day: 'numeric',
        month: 'long',
        year: 'numeric',
    }).format(dt);
}

export default function SilindaIndex({
    selectedDate,
    prevDate,
    availableDates = [],
    rows = [],
    commodities = [],
    scheduleSetting,
    statistics,
}: PageProps) {
    const todayStr = useMemo(() => new Date().toISOString().slice(0, 10), []);
    const [activeTab, setActiveTab] = useState<'prices' | 'commodities'>('prices');
    const [syncBegin, setSyncBegin] = useState(selectedDate || todayStr);
    const [syncEnd, setSyncEnd] = useState(selectedDate || todayStr);
    const [isSyncing, setIsSyncing] = useState(false);
    const [autoSyncEnabled, setAutoSyncEnabled] = useState<boolean>(
        scheduleSetting?.auto_sync_enabled ?? true
    );
    const [syncTime, setSyncTime] = useState<string>(
        scheduleSetting?.sync_time || '12:30'
    );
    const [isSavingSchedule, setIsSavingSchedule] = useState(false);
    const [isRegeneratingToken, setIsRegeneratingToken] = useState(false);
    const [searchQuery, setSearchQuery] = useState('');
    const [commSearchQuery, setCommSearchQuery] = useState('');

    // Create Commodity Modal state
    const [createModalOpen, setCreateModalOpen] = useState(false);
    const [createCommodityId, setCreateCommodityId] = useState('');
    const [createName, setCreateName] = useState('');
    const [createUnit, setCreateUnit] = useState('Kg');
    const [createOrder, setCreateOrder] = useState('');
    const [createIsActive, setCreateIsActive] = useState(true);
    const [createImage, setCreateImage] = useState<File | null>(null);
    const [createImagePreview, setCreateImagePreview] = useState<string | null>(null);
    const [isSubmittingCreate, setIsSubmittingCreate] = useState(false);

    // Edit Commodity Modal state
    const [editModalOpen, setEditModalOpen] = useState(false);
    const [editingItem, setEditingItem] = useState<SilindaCommodityItem | null>(null);
    const [editCommodityId, setEditCommodityId] = useState('');
    const [editName, setEditName] = useState('');
    const [editUnit, setEditUnit] = useState('Kg');
    const [editOrder, setEditOrder] = useState('');
    const [editIsActive, setEditIsActive] = useState(true);
    const [editImage, setEditImage] = useState<File | null>(null);
    const [editImagePreview, setEditImagePreview] = useState<string | null>(null);
    const [removeExistingImage, setRemoveExistingImage] = useState(false);
    const [isSubmittingEdit, setIsSubmittingEdit] = useState(false);

    const filteredRows = useMemo(() => {
        const q = searchQuery.trim().toLowerCase();
        if (!q) return rows;
        return rows.filter(
            (r) =>
                r.commodity_name.toLowerCase().includes(q) ||
                String(r.commodity_id).includes(q)
        );
    }, [rows, searchQuery]);

    const filteredCommodities = useMemo(() => {
        const q = commSearchQuery.trim().toLowerCase();
        if (!q) return commodities;
        return commodities.filter(
            (c) =>
                c.name.toLowerCase().includes(q) ||
                String(c.commodity_id).includes(q)
        );
    }, [commodities, commSearchQuery]);

    const handleDateChange = (nextDate: string) => {
        if (!nextDate) return;
        router.get(
            '/panel-harga/silinda',
            { date: nextDate },
            { preserveState: true, preserveScroll: true }
        );
    };

    const handleSyncNow = (e: React.FormEvent) => {
        e.preventDefault();
        if (!syncBegin) {
            toast.error('Tanggal mulai wajib diisi.');
            return;
        }
        setIsSyncing(true);
        router.post(
            '/panel-harga/silinda/sync',
            {
                begin: syncBegin,
                end: syncEnd || syncBegin,
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    toast.success('Penarikan data harga Silinda Jabar selesai.');
                },
                onError: (errors) => {
                    const first = Object.values(errors)[0];
                    toast.error(
                        first
                            ? String(first)
                            : 'Gagal menarik data dari API Silinda Jabar.'
                    );
                },
                onFinish: () => setIsSyncing(false),
            }
        );
    };

    const handleSaveSchedule = (e: React.FormEvent) => {
        e.preventDefault();
        if (!syncTime) {
            toast.error('Jam sinkronisasi wajib diisi.');
            return;
        }
        setIsSavingSchedule(true);
        router.post(
            '/panel-harga/silinda/schedule',
            {
                auto_sync_enabled: autoSyncEnabled ? 1 : 0,
                sync_time: syncTime,
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    toast.success(
                        autoSyncEnabled
                            ? `Jadwal otomatis disimpan: setiap hari pukul ${syncTime} WIB.`
                            : 'Sinkronisasi otomatis harian dinonaktifkan.'
                    );
                },
                onError: (errors) => {
                    const first = Object.values(errors)[0];
                    toast.error(
                        first ? String(first) : 'Gagal menyimpan jadwal otomatis.'
                    );
                },
                onFinish: () => setIsSavingSchedule(false),
            }
        );
    };

    const handleRegenerateToken = () => {
        if (
            !window.confirm(
                'Buat ulang Token Push Silinda? Token lama di skrip lokal harus diperbarui.'
            )
        ) {
            return;
        }
        setIsRegeneratingToken(true);
        router.post(
            '/panel-harga/silinda/regenerate-token',
            {},
            {
                preserveScroll: true,
                onSuccess: () => {
                    toast.success('Token Push Silinda berhasil diperbarui.');
                },
                onFinish: () => setIsRegeneratingToken(false),
            }
        );
    };

    const handleCopyText = (text: string, label: string) => {
        if (typeof navigator !== 'undefined' && navigator.clipboard) {
            navigator.clipboard.writeText(text);
            toast.success(`${label} berhasil disalin.`);
        }
    };

    const handleCreateImageChange = (e: React.ChangeEvent<HTMLInputElement>) => {
        const file = e.target.files?.[0] ?? null;
        setCreateImage(file);
        if (file) {
            const reader = new FileReader();
            reader.onload = () => setCreateImagePreview(reader.result as string);
            reader.readAsDataURL(file);
        } else {
            setCreateImagePreview(null);
        }
    };

    const handleOpenCreateModal = () => {
        setCreateCommodityId('');
        setCreateName('');
        setCreateUnit('Kg');
        setCreateOrder(String(commodities.length + 1));
        setCreateIsActive(true);
        setCreateImage(null);
        setCreateImagePreview(null);
        setCreateModalOpen(true);
    };

    const handleSubmitCreate = (e: React.FormEvent) => {
        e.preventDefault();
        if (!createCommodityId || !createName.trim()) {
            toast.error('ID Komoditas Silinda dan Nama Komoditas wajib diisi.');
            return;
        }
        setIsSubmittingCreate(true);
        router.post(
            '/panel-harga/silinda/commodities',
            {
                commodity_id: Number(createCommodityId),
                name: createName.trim(),
                unit: createUnit.trim() || 'Kg',
                order: createOrder ? Number(createOrder) : undefined,
                is_active: createIsActive ? 1 : 0,
                image: createImage,
            },
            {
                forceFormData: true,
                preserveScroll: true,
                onSuccess: () => {
                    toast.success('Komoditas Silinda berhasil ditambahkan.');
                    setCreateModalOpen(false);
                },
                onError: (errors) => {
                    const first = Object.values(errors)[0];
                    toast.error(
                        first ? String(first) : 'Gagal menambahkan komoditas.'
                    );
                },
                onFinish: () => setIsSubmittingCreate(false),
            }
        );
    };

    const handleOpenEditModal = (item: SilindaCommodityItem) => {
        setEditingItem(item);
        setEditCommodityId(String(item.commodity_id));
        setEditName(item.name);
        setEditUnit(item.unit);
        setEditOrder(String(item.order));
        setEditIsActive(item.is_active);
        setEditImage(null);
        setEditImagePreview(item.image_url);
        setRemoveExistingImage(false);
        setEditModalOpen(true);
    };

    const handleEditImageChange = (e: React.ChangeEvent<HTMLInputElement>) => {
        const file = e.target.files?.[0] ?? null;
        setEditImage(file);
        setRemoveExistingImage(false);
        if (file) {
            const reader = new FileReader();
            reader.onload = () => setEditImagePreview(reader.result as string);
            reader.readAsDataURL(file);
        } else {
            setEditImagePreview(editingItem?.image_url ?? null);
        }
    };

    const handleSubmitEdit = (e: React.FormEvent) => {
        e.preventDefault();
        if (!editingItem || !editCommodityId || !editName.trim()) {
            toast.error('ID Komoditas Silinda dan Nama Komoditas wajib diisi.');
            return;
        }
        setIsSubmittingEdit(true);
        router.post(
            `/panel-harga/silinda/commodities/${editingItem.id}`,
            {
                _method: 'put',
                commodity_id: Number(editCommodityId),
                name: editName.trim(),
                unit: editUnit.trim() || 'Kg',
                order: editOrder ? Number(editOrder) : 0,
                is_active: editIsActive ? 1 : 0,
                image: editImage,
                remove_image: removeExistingImage ? 1 : 0,
            },
            {
                forceFormData: true,
                preserveScroll: true,
                onSuccess: () => {
                    toast.success('Komoditas Silinda berhasil diperbarui.');
                    setEditModalOpen(false);
                },
                onError: (errors) => {
                    const first = Object.values(errors)[0];
                    toast.error(
                        first ? String(first) : 'Gagal memperbarui komoditas.'
                    );
                },
                onFinish: () => setIsSubmittingEdit(false),
            }
        );
    };

    const handleDeleteCommodity = (item: SilindaCommodityItem) => {
        if (
            !window.confirm(
                `Hapus komoditas "${item.name}" (ID Silinda #${item.commodity_id}) dari daftar kelola?`
            )
        ) {
            return;
        }
        router.delete(`/panel-harga/silinda/commodities/${item.id}`, {
            preserveScroll: true,
            onSuccess: () => {
                toast.success(`Komoditas "${item.name}" berhasil dihapus.`);
            },
        });
    };

    return (
        <>
            <Head title="Harga Silinda Jabar - DKPP Indramayu" />

            <div className="flex flex-1 flex-col gap-5 p-4 md:p-6">
                {/* HEADER */}
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div className="flex items-center gap-3">
                        <div className="flex size-10 shrink-0 items-center justify-center rounded-xl bg-[#006565] text-white shadow-sm">
                            <RefreshCw className="size-5" />
                        </div>
                        <div>
                            <h1 className="text-lg font-bold tracking-tight text-neutral-900 sm:text-xl dark:text-neutral-100">
                                Harga Silinda Jabar
                            </h1>
                            <p className="text-xs text-neutral-500 sm:text-sm dark:text-neutral-400">
                                Sinkronisasi otomatis harian data harga komoditas {statistics.location_label} ke tabel{' '}
                                <code className="rounded bg-neutral-100 px-1 py-0.5 font-mono text-[11px] dark:bg-neutral-800">
                                    harga_silinda
                                </code>
                                .
                            </p>
                        </div>
                    </div>

                    <div className="flex flex-wrap items-center gap-2">
                        <Badge className="gap-1.5 border-teal-200 bg-teal-50 px-3 py-1.5 text-xs font-extrabold text-[#006565] dark:border-teal-800 dark:bg-teal-950/60 dark:text-teal-300">
                            <Clock className="size-3.5" />
                            Jadwal Otomatis: {statistics.schedule_label}
                        </Badge>
                    </div>
                </div>

                {/* STAT CARDS */}
                <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    <Card className="border-teal-200/70 shadow-2xs">
                        <CardContent className="flex items-center gap-3 p-4">
                            <div className="flex size-10 shrink-0 items-center justify-center rounded-xl bg-teal-50 text-[#006565] dark:bg-teal-950/50 dark:text-teal-300">
                                <MapPin className="size-5" />
                            </div>
                            <div className="min-w-0">
                                <div className="text-[11px] font-semibold text-neutral-500">
                                    Lokasi Sumber
                                </div>
                                <div className="truncate text-sm font-extrabold text-neutral-900 dark:text-neutral-100">
                                    {statistics.location_label}
                                </div>
                            </div>
                        </CardContent>
                    </Card>

                    <Card className="border-teal-200/70 shadow-2xs">
                        <CardContent className="flex items-center gap-3 p-4">
                            <div className="flex size-10 shrink-0 items-center justify-center rounded-xl bg-emerald-50 text-emerald-700 dark:bg-emerald-950/50 dark:text-emerald-300">
                                <Database className="size-5" />
                            </div>
                            <div>
                                <div className="text-[11px] font-semibold text-neutral-500">
                                    Komoditas Terisi ({formatDateIndo(selectedDate)})
                                </div>
                                <div className="text-sm font-extrabold text-emerald-700 dark:text-emerald-300">
                                    {statistics.selected_count} / {statistics.total_commodities} Komoditas
                                </div>
                            </div>
                        </CardContent>
                    </Card>

                    <Card className="border-teal-200/70 shadow-2xs">
                        <CardContent className="flex items-center gap-3 p-4">
                            <div className="flex size-10 shrink-0 items-center justify-center rounded-xl bg-sky-50 text-sky-700 dark:bg-sky-950/50 dark:text-sky-300">
                                <Calendar className="size-5" />
                            </div>
                            <div>
                                <div className="text-[11px] font-semibold text-neutral-500">
                                    Total Baris Tersimpan
                                </div>
                                <div className="text-sm font-extrabold text-sky-700 dark:text-sky-300">
                                    {statistics.total_records.toLocaleString('id-ID')} Data
                                </div>
                            </div>
                        </CardContent>
                    </Card>

                    <Card className="border-teal-200/70 shadow-2xs">
                        <CardContent className="flex items-center gap-3 p-4">
                            <div className="flex size-10 shrink-0 items-center justify-center rounded-xl bg-amber-50 text-amber-700 dark:bg-amber-950/50 dark:text-amber-300">
                                <Clock className="size-5" />
                            </div>
                            <div className="min-w-0">
                                <div className="text-[11px] font-semibold text-neutral-500">
                                    Sinkronisasi Terakhir
                                </div>
                                <div className="truncate text-xs font-extrabold text-neutral-900 dark:text-neutral-100">
                                    {statistics.last_synced_at || 'Belum pernah ditarik'}
                                </div>
                            </div>
                        </CardContent>
                    </Card>
                </div>

                {/* TAB NAVIGATION */}
                <div className="flex flex-wrap items-center justify-between gap-2 border-b border-neutral-200 pb-2 dark:border-neutral-800">
                    <div className="flex items-center gap-2">
                        <Button
                            type="button"
                            size="sm"
                            variant={activeTab === 'prices' ? 'default' : 'outline'}
                            onClick={() => setActiveTab('prices')}
                            className={
                                activeTab === 'prices'
                                    ? 'gap-1.5 bg-[#006565] text-xs font-bold text-white hover:bg-[#005252]'
                                    : 'gap-1.5 text-xs font-bold'
                            }
                        >
                            <Database className="size-3.5" />
                            Harga Harian Silinda
                        </Button>
                        <Button
                            type="button"
                            size="sm"
                            variant={
                                activeTab === 'commodities' ? 'default' : 'outline'
                            }
                            onClick={() => setActiveTab('commodities')}
                            className={
                                activeTab === 'commodities'
                                    ? 'gap-1.5 bg-[#006565] text-xs font-bold text-white hover:bg-[#005252]'
                                    : 'gap-1.5 text-xs font-bold'
                            }
                        >
                            <Layers className="size-3.5" />
                            Kelola Komoditas &amp; Gambar ({statistics.managed_count})
                        </Button>
                    </div>

                    {activeTab === 'commodities' && (
                        <Button
                            type="button"
                            size="sm"
                            onClick={handleOpenCreateModal}
                            className="gap-1.5 bg-[#006565] text-xs font-bold text-white hover:bg-[#005252]"
                        >
                            <Plus className="size-3.5" />
                            Tambah Komoditas Silinda
                        </Button>
                    )}
                </div>

                {activeTab === 'prices' ? (
                    <>
                        <div className="grid gap-4 lg:grid-cols-2">
                            {/* FORM PENGATURAN JADWAL OTOMATIS */}
                            <Card className="border-teal-200/80 shadow-xs dark:border-teal-900">
                                <CardHeader className="border-b border-teal-100 bg-teal-50/50 py-3.5 dark:border-teal-900/60 dark:bg-teal-950/30">
                                    <CardTitle className="flex items-center gap-2 text-sm font-extrabold text-[#006565] sm:text-sm dark:text-teal-300">
                                        <Clock className="size-4" />
                                        Pengaturan Jadwal Otomatis Harian
                                    </CardTitle>
                                </CardHeader>
                                <CardContent className="p-4">
                                    <form
                                        onSubmit={handleSaveSchedule}
                                        className="flex flex-col gap-3 sm:flex-row sm:items-end"
                                    >
                                        <div className="w-full space-y-1 sm:w-40">
                                            <Label className="text-xs font-bold">
                                                Jam Sinkron (WIB)
                                            </Label>
                                            <Input
                                                type="time"
                                                value={syncTime}
                                                onChange={(e) =>
                                                    setSyncTime(e.target.value)
                                                }
                                                className="h-9 font-mono text-xs"
                                                required
                                            />
                                        </div>
                                        <div className="flex flex-1 items-center gap-2 pb-1.5">
                                            <input
                                                id="silinda-auto-sync-toggle"
                                                type="checkbox"
                                                checked={autoSyncEnabled}
                                                onChange={(e) =>
                                                    setAutoSyncEnabled(
                                                        e.target.checked
                                                    )
                                                }
                                                className="size-4 rounded border-neutral-300 text-[#006565]"
                                            />
                                            <Label
                                                htmlFor="silinda-auto-sync-toggle"
                                                className="cursor-pointer text-xs font-bold"
                                            >
                                                Aktifkan Otomatis Harian
                                            </Label>
                                        </div>
                                        <Button
                                            type="submit"
                                            disabled={isSavingSchedule}
                                            className="h-9 gap-1.5 bg-[#006565] px-4 text-xs font-extrabold text-white hover:bg-[#005252]"
                                        >
                                            {isSavingSchedule ? (
                                                <>
                                                    <Loader2 className="size-3.5 animate-spin" />
                                                    Menyimpan...
                                                </>
                                            ) : (
                                                'Simpan Jadwal'
                                            )}
                                        </Button>
                                    </form>
                                    {scheduleSetting?.last_auto_sync_date && (
                                        <p className="mt-2.5 text-[11px] text-neutral-500">
                                            Sinkron otomatis terakhir:{' '}
                                            <strong>
                                                {formatDateIndo(
                                                    scheduleSetting.last_auto_sync_date
                                                )}
                                            </strong>{' '}
                                            ({scheduleSetting.last_auto_sync_status === 'success' ? 'Berhasil' : 'Gagal'})
                                        </p>
                                    )}
                                </CardContent>
                            </Card>

                            {/* FORM TARIK DATA MANUAL */}
                            <Card className="border-teal-200/80 shadow-xs dark:border-teal-900">
                                <CardHeader className="border-b border-teal-100 bg-teal-50/50 py-3.5 dark:border-teal-900/60 dark:bg-teal-950/30">
                                    <CardTitle className="flex items-center gap-2 text-sm font-extrabold text-[#006565] sm:text-sm dark:text-teal-300">
                                        <RefreshCw className="size-4" />
                                        Tarik Data API Silinda Jabar (Manual)
                                    </CardTitle>
                                </CardHeader>
                                <CardContent className="p-4">
                                    <form
                                        onSubmit={handleSyncNow}
                                        className="flex flex-col gap-3 sm:flex-row sm:items-end"
                                    >
                                        <div className="w-full space-y-1 sm:w-36">
                                            <Label className="text-xs font-bold">
                                                Tanggal Mulai
                                            </Label>
                                            <Input
                                                type="date"
                                                value={syncBegin}
                                                onChange={(e) =>
                                                    setSyncBegin(e.target.value)
                                                }
                                                className="h-9 text-xs"
                                                required
                                            />
                                        </div>
                                        <div className="w-full space-y-1 sm:w-36">
                                            <Label className="text-xs font-bold">
                                                Tanggal Akhir
                                            </Label>
                                            <Input
                                                type="date"
                                                value={syncEnd}
                                                onChange={(e) =>
                                                    setSyncEnd(e.target.value)
                                                }
                                                className="h-9 text-xs"
                                                required
                                            />
                                        </div>
                                        <Button
                                            type="submit"
                                            disabled={isSyncing}
                                            className="h-9 gap-1.5 bg-[#006565] px-4 text-xs font-extrabold text-white hover:bg-[#005252]"
                                        >
                                            {isSyncing ? (
                                                <>
                                                    <Loader2 className="size-3.5 animate-spin" />
                                                    Menarik...
                                                </>
                                            ) : (
                                                <>
                                                    <RefreshCw className="size-3.5" />
                                                    Tarik Sekarang
                                                </>
                                            )}
                                        </Button>
                                    </form>
                                </CardContent>
                            </Card>
                        </div>

                        {/* SINKRONISASI PUSH DARI KOMPUTER LOKAL KE VPS */}
                        <Card className="border-amber-200/80 bg-amber-50/30 shadow-xs dark:border-amber-900/60 dark:bg-amber-950/10">
                            <CardContent className="flex flex-col gap-3 p-4 lg:flex-row lg:items-center lg:justify-between">
                                <div className="space-y-1">
                                    <div className="text-xs font-extrabold text-amber-900 dark:text-amber-200">
                                        Sinkronisasi via Komputer Lokal / Kantor (Push ke VPS)
                                    </div>
                                    <p className="text-[11px] text-amber-800/90 dark:text-amber-300/90">
                                        Jika IP VPS diblokir Cloudflare Silinda (HTTP 403), jalankan skrip{' '}
                                        <code className="rounded bg-white/80 px-1 py-0.5 font-mono text-[10px] dark:bg-neutral-900">
                                            scripts/sync-silinda-to-vps.ps1
                                        </code>{' '}
                                        dari PC lokal/kantor memakai token berikut:
                                    </p>
                                </div>
                                <div className="flex flex-wrap items-center gap-2">
                                    <Input
                                        readOnly
                                        value={scheduleSetting?.push_token || ''}
                                        className="h-8 w-full bg-white font-mono text-[11px] sm:w-64 dark:bg-neutral-900"
                                    />
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="outline"
                                        onClick={() =>
                                            handleCopyText(
                                                scheduleSetting?.push_token || '',
                                                'Token Push'
                                            )
                                        }
                                        className="h-8 gap-1 bg-white text-xs font-bold dark:bg-neutral-900"
                                    >
                                        <Copy className="size-3.5" />
                                        Salin Token
                                    </Button>
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="outline"
                                        onClick={handleRegenerateToken}
                                        disabled={isRegeneratingToken}
                                        className="h-8 gap-1 bg-white text-xs font-bold text-amber-800 dark:bg-neutral-900 dark:text-amber-200"
                                    >
                                        <RefreshCw className="size-3.5" />
                                        Reset Token
                                    </Button>
                                </div>
                            </CardContent>
                        </Card>

                        {/* TABEL DATA HARGA SILINDA */}
                        <Card className="border-sidebar-border/70 shadow-xs">
                            <CardHeader className="border-b border-neutral-100 pb-4 dark:border-neutral-800">
                                <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                                    <div>
                                        <CardTitle className="text-sm font-extrabold sm:text-base">
                                            Data Harga Silinda &mdash; {formatDateIndo(selectedDate)}
                                        </CardTitle>
                                        <p className="text-xs text-neutral-500">
                                            {statistics.total_commodities} Komoditas aktif Pasar Indramayu.{' '}
                                            {prevDate
                                                ? `Pembanding H-1: ${formatDateIndo(prevDate)}.`
                                                : 'Belum ada data tanggal pembanding sebelumnya.'}
                                        </p>
                                    </div>

                                    <div className="flex flex-wrap items-center gap-2">
                                        {availableDates.length > 0 && (
                                            <div className="w-full sm:w-48">
                                                <Select
                                                    value={selectedDate}
                                                    onValueChange={handleDateChange}
                                                >
                                                    <SelectTrigger className="h-9 bg-white text-xs dark:bg-neutral-900">
                                                        <SelectValue placeholder="Pilih tanggal tersimpan" />
                                                    </SelectTrigger>
                                                    <SelectContent>
                                                        {availableDates.map((d) => (
                                                            <SelectItem key={d} value={d}>
                                                                {formatDateIndo(d)}
                                                            </SelectItem>
                                                        ))}
                                                    </SelectContent>
                                                </Select>
                                            </div>
                                        )}
                                        <Input
                                            type="date"
                                            value={selectedDate}
                                            onChange={(e) => handleDateChange(e.target.value)}
                                            className="h-9 w-full text-xs sm:w-40"
                                        />
                                        <div className="relative w-full sm:w-56">
                                            <Search className="pointer-events-none absolute top-2.5 left-3 size-4 text-neutral-400" />
                                            <Input
                                                placeholder="Cari komoditas atau ID..."
                                                value={searchQuery}
                                                onChange={(e) => setSearchQuery(e.target.value)}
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
                                                <th className="w-12 px-4 py-3 text-center">No</th>
                                                <th className="w-24 px-4 py-3 text-center">ID Silinda</th>
                                                <th className="px-4 py-3">Komoditas</th>
                                                <th className="w-24 px-4 py-3 text-center">Satuan</th>
                                                <th className="px-4 py-3 text-right">
                                                    Harga ({formatDateIndo(selectedDate)})
                                                </th>
                                                <th className="px-4 py-3 text-right">Selisih H-1</th>
                                                <th className="px-4 py-3 text-right">Waktu Sync</th>
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y divide-neutral-200 dark:divide-neutral-800">
                                            {filteredRows.length === 0 ? (
                                                <tr>
                                                    <td
                                                        colSpan={7}
                                                        className="px-4 py-10 text-center text-neutral-400"
                                                    >
                                                        Tidak ada komoditas yang cocok.
                                                    </td>
                                                </tr>
                                            ) : (
                                                filteredRows.map((row, idx) => (
                                                    <tr
                                                        key={row.commodity_id}
                                                        className="hover:bg-neutral-50/80 dark:hover:bg-neutral-900/50"
                                                    >
                                                        <td className="px-4 py-2.5 text-center font-semibold text-neutral-400">
                                                            {idx + 1}
                                                        </td>
                                                        <td className="px-4 py-2.5 text-center">
                                                            <Badge
                                                                variant="outline"
                                                                className="font-mono text-[11px] font-bold"
                                                            >
                                                                #{row.commodity_id}
                                                            </Badge>
                                                        </td>
                                                        <td className="px-4 py-2.5">
                                                            <div className="flex items-center gap-3">
                                                                {row.image_url ? (
                                                                    <img
                                                                        src={row.image_url}
                                                                        alt={row.commodity_name}
                                                                        className="size-9 shrink-0 rounded-lg border border-neutral-200 object-cover dark:border-neutral-700"
                                                                    />
                                                                ) : (
                                                                    <div className="flex size-9 shrink-0 items-center justify-center rounded-lg border border-dashed border-neutral-300 bg-neutral-50 text-neutral-400 dark:border-neutral-700 dark:bg-neutral-900">
                                                                        <ImageIcon className="size-4" />
                                                                    </div>
                                                                )}
                                                                <span className="font-bold text-neutral-900 dark:text-neutral-100">
                                                                    {row.commodity_name}
                                                                </span>
                                                            </div>
                                                        </td>
                                                        <td className="px-4 py-2.5 text-center text-neutral-500">
                                                            {row.unit}
                                                        </td>
                                                        <td className="px-4 py-2.5 text-right font-mono text-sm font-extrabold text-[#006565] dark:text-teal-300">
                                                            {formatRupiah(row.price)}
                                                        </td>
                                                        <td className="px-4 py-2.5 text-right font-mono text-xs font-bold">
                                                            {row.diff === null || row.diff === 0 ? (
                                                                <span className="text-neutral-400">-</span>
                                                            ) : row.diff > 0 ? (
                                                                <span className="inline-flex items-center gap-1 text-rose-600">
                                                                    <TrendingUp className="size-3.5" />
                                                                    +{formatRupiah(row.diff)}
                                                                </span>
                                                            ) : (
                                                                <span className="inline-flex items-center gap-1 text-emerald-600">
                                                                    <TrendingDown className="size-3.5" />
                                                                    -{formatRupiah(Math.abs(row.diff))}
                                                                </span>
                                                            )}
                                                        </td>
                                                        <td className="px-4 py-2.5 text-right text-[11px] text-neutral-500">
                                                            {row.synced_at || '-'}
                                                        </td>
                                                    </tr>
                                                ))
                                            )}
                                        </tbody>
                                    </table>
                                </div>
                            </CardContent>
                        </Card>
                    </>
                ) : (
                    /* TAB 2: KELOLA KOMODITAS & GAMBAR */
                    <Card className="border-sidebar-border/70 shadow-xs">
                        <CardHeader className="border-b border-neutral-100 pb-4 dark:border-neutral-800">
                            <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                                <div>
                                    <CardTitle className="text-sm font-extrabold sm:text-base">
                                        Kelola Komoditas Silinda ({filteredCommodities.length} Komoditas)
                                    </CardTitle>
                                    <p className="text-xs text-neutral-500">
                                        Tambah, ubah nama/satuan, unggah gambar komoditas, atau atur status aktif untuk sinkronisasi otomatis harian.
                                    </p>
                                </div>
                                <div className="relative w-full sm:w-64">
                                    <Search className="pointer-events-none absolute top-2.5 left-3 size-4 text-neutral-400" />
                                    <Input
                                        placeholder="Cari komoditas atau ID..."
                                        value={commSearchQuery}
                                        onChange={(e) => setCommSearchQuery(e.target.value)}
                                        className="h-9 pl-9 text-xs"
                                    />
                                </div>
                            </div>
                        </CardHeader>

                        <CardContent className="p-0">
                            <div className="overflow-x-auto">
                                <table className="w-full border-collapse text-left text-xs">
                                    <thead>
                                        <tr className="border-b border-teal-200/80 bg-gradient-to-r from-teal-50/95 via-emerald-50/70 to-teal-50/95 text-[11px] font-extrabold tracking-wider text-[#005757] uppercase">
                                            <th className="w-16 px-4 py-3 text-center">Urutan</th>
                                            <th className="w-20 px-4 py-3 text-center">Gambar</th>
                                            <th className="w-24 px-4 py-3 text-center">ID Silinda</th>
                                            <th className="px-4 py-3">Nama Komoditas</th>
                                            <th className="w-24 px-4 py-3 text-center">Satuan</th>
                                            <th className="w-28 px-4 py-3 text-center">Status</th>
                                            <th className="w-36 px-4 py-3 text-right">Aksi</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-neutral-200 dark:divide-neutral-800">
                                        {filteredCommodities.length === 0 ? (
                                            <tr>
                                                <td
                                                    colSpan={7}
                                                    className="px-4 py-10 text-center text-neutral-400"
                                                >
                                                    Belum ada data komoditas Silinda.
                                                </td>
                                            </tr>
                                        ) : (
                                            filteredCommodities.map((item) => (
                                                <tr
                                                    key={item.id}
                                                    className="hover:bg-neutral-50/80 dark:hover:bg-neutral-900/50"
                                                >
                                                    <td className="px-4 py-2.5 text-center font-mono font-bold text-neutral-500">
                                                        {item.order}
                                                    </td>
                                                    <td className="px-4 py-2.5">
                                                        <div className="flex justify-center">
                                                            {item.image_url ? (
                                                                <img
                                                                    src={item.image_url}
                                                                    alt={item.name}
                                                                    className="size-10 rounded-lg border border-neutral-200 object-cover dark:border-neutral-700"
                                                                />
                                                            ) : (
                                                                <div className="flex size-10 items-center justify-center rounded-lg border border-dashed border-neutral-300 bg-neutral-50 text-neutral-400 dark:border-neutral-700 dark:bg-neutral-900">
                                                                    <ImageIcon className="size-4" />
                                                                </div>
                                                            )}
                                                        </div>
                                                    </td>
                                                    <td className="px-4 py-2.5 text-center">
                                                        <Badge
                                                            variant="outline"
                                                            className="font-mono text-[11px] font-bold"
                                                        >
                                                            #{item.commodity_id}
                                                        </Badge>
                                                    </td>
                                                    <td className="px-4 py-2.5 font-bold text-neutral-900 dark:text-neutral-100">
                                                        {item.name}
                                                    </td>
                                                    <td className="px-4 py-2.5 text-center text-neutral-600 dark:text-neutral-300">
                                                        {item.unit}
                                                    </td>
                                                    <td className="px-4 py-2.5 text-center">
                                                        {item.is_active ? (
                                                            <Badge className="gap-1 bg-emerald-100 text-[10px] font-bold text-emerald-800 hover:bg-emerald-100">
                                                                <CheckCircle2 className="size-3" />
                                                                Aktif
                                                            </Badge>
                                                        ) : (
                                                            <Badge className="gap-1 bg-neutral-200 text-[10px] font-bold text-neutral-600 hover:bg-neutral-200">
                                                                <XCircle className="size-3" />
                                                                Nonaktif
                                                            </Badge>
                                                        )}
                                                    </td>
                                                    <td className="px-4 py-2.5 text-right">
                                                        <div className="flex items-center justify-end gap-1.5">
                                                            <Button
                                                                type="button"
                                                                size="sm"
                                                                variant="outline"
                                                                onClick={() => handleOpenEditModal(item)}
                                                                className="h-7 gap-1 px-2 text-[11px] font-bold"
                                                            >
                                                                <Edit3 className="size-3" />
                                                                Edit
                                                            </Button>
                                                            <Button
                                                                type="button"
                                                                size="sm"
                                                                variant="outline"
                                                                onClick={() => handleDeleteCommodity(item)}
                                                                className="h-7 px-2 text-rose-600 hover:bg-rose-50 hover:text-rose-700"
                                                                title="Hapus Komoditas"
                                                            >
                                                                <Trash2 className="size-3.5" />
                                                            </Button>
                                                        </div>
                                                    </td>
                                                </tr>
                                            ))
                                        )}
                                    </tbody>
                                </table>
                            </div>
                        </CardContent>
                    </Card>
                )}

                {/* MODAL TAMBAH KOMODITAS SILINDA */}
                <Dialog open={createModalOpen} onOpenChange={setCreateModalOpen}>
                    <DialogContent className="sm:max-w-md">
                        <DialogHeader>
                            <DialogTitle className="flex items-center gap-2 text-base font-extrabold text-[#006565]">
                                <Plus className="size-4" />
                                Tambah Komoditas Silinda
                            </DialogTitle>
                            <DialogDescription className="text-xs">
                                Masukkan ID komoditas dari API Silinda Jabar, nama, satuan, dan gambar komoditas.
                            </DialogDescription>
                        </DialogHeader>

                        <form onSubmit={handleSubmitCreate} className="space-y-4">
                            <div className="grid grid-cols-2 gap-3">
                                <div className="space-y-1">
                                    <Label className="text-xs font-bold">
                                        ID Komoditas Silinda *
                                    </Label>
                                    <Input
                                        type="number"
                                        min={1}
                                        value={createCommodityId}
                                        onChange={(e) => setCreateCommodityId(e.target.value)}
                                        placeholder="Contoh: 6"
                                        className="h-9 font-mono text-xs"
                                        required
                                    />
                                </div>
                                <div className="space-y-1">
                                    <Label className="text-xs font-bold">
                                        Urutan Tampil
                                    </Label>
                                    <Input
                                        type="number"
                                        min={0}
                                        value={createOrder}
                                        onChange={(e) => setCreateOrder(e.target.value)}
                                        className="h-9 font-mono text-xs"
                                    />
                                </div>
                            </div>

                            <div className="grid grid-cols-3 gap-3">
                                <div className="col-span-2 space-y-1">
                                    <Label className="text-xs font-bold">
                                        Nama Komoditas *
                                    </Label>
                                    <Input
                                        value={createName}
                                        onChange={(e) => setCreateName(e.target.value)}
                                        placeholder="Contoh: Daging Sapi"
                                        className="h-9 text-xs"
                                        required
                                    />
                                </div>
                                <div className="space-y-1">
                                    <Label className="text-xs font-bold">Satuan *</Label>
                                    <Input
                                        value={createUnit}
                                        onChange={(e) => setCreateUnit(e.target.value)}
                                        placeholder="Kg / Liter"
                                        className="h-9 text-xs"
                                        required
                                    />
                                </div>
                            </div>

                            <div className="space-y-1.5">
                                <Label className="text-xs font-bold">
                                    Gambar Komoditas (Maks 2 MB)
                                </Label>
                                <div className="flex items-center gap-3">
                                    {createImagePreview ? (
                                        <div className="relative">
                                            <img
                                                src={createImagePreview}
                                                alt="Preview"
                                                className="size-14 rounded-lg border object-cover"
                                            />
                                            <button
                                                type="button"
                                                onClick={() => {
                                                    setCreateImage(null);
                                                    setCreateImagePreview(null);
                                                }}
                                                className="absolute -top-1.5 -right-1.5 flex size-5 items-center justify-center rounded-full bg-rose-600 text-white shadow"
                                            >
                                                <X className="size-3" />
                                            </button>
                                        </div>
                                    ) : (
                                        <div className="flex size-14 items-center justify-center rounded-lg border border-dashed border-neutral-300 bg-neutral-50 text-neutral-400">
                                            <ImageIcon className="size-5" />
                                        </div>
                                    )}
                                    <label className="inline-flex cursor-pointer items-center gap-1.5 rounded-lg border border-teal-300 bg-teal-50/60 px-3 py-2 text-xs font-bold text-[#006565] hover:bg-teal-100/70">
                                        <Upload className="size-3.5" />
                                        Pilih Gambar
                                        <input
                                            type="file"
                                            accept="image/*"
                                            onChange={handleCreateImageChange}
                                            className="hidden"
                                        />
                                    </label>
                                </div>
                            </div>

                            <div className="flex items-center gap-2">
                                <input
                                    id="create-silinda-active"
                                    type="checkbox"
                                    checked={createIsActive}
                                    onChange={(e) => setCreateIsActive(e.target.checked)}
                                    className="size-4 rounded border-neutral-300 text-[#006565]"
                                />
                                <Label htmlFor="create-silinda-active" className="text-xs font-bold">
                                    Aktif (ikut ditarik otomatis harian jam 12:30 WIB)
                                </Label>
                            </div>

                            <DialogFooter className="gap-2">
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    onClick={() => setCreateModalOpen(false)}
                                    className="text-xs"
                                >
                                    Batal
                                </Button>
                                <Button
                                    type="submit"
                                    size="sm"
                                    disabled={isSubmittingCreate}
                                    className="gap-1.5 bg-[#006565] text-xs font-bold text-white hover:bg-[#005252]"
                                >
                                    {isSubmittingCreate ? (
                                        <>
                                            <Loader2 className="size-3.5 animate-spin" />
                                            Menyimpan...
                                        </>
                                    ) : (
                                        'Simpan Komoditas'
                                    )}
                                </Button>
                            </DialogFooter>
                        </form>
                    </DialogContent>
                </Dialog>

                {/* MODAL EDIT KOMODITAS & UPLOAD GAMBAR */}
                <Dialog open={editModalOpen} onOpenChange={setEditModalOpen}>
                    <DialogContent className="sm:max-w-md">
                        <DialogHeader>
                            <DialogTitle className="flex items-center gap-2 text-base font-extrabold text-[#006565]">
                                <Edit3 className="size-4" />
                                Edit Komoditas &amp; Gambar
                            </DialogTitle>
                            <DialogDescription className="text-xs">
                                Perbarui informasi komoditas Silinda atau unggah gambar komoditas seperti pada Harga Konsumen.
                            </DialogDescription>
                        </DialogHeader>

                        <form onSubmit={handleSubmitEdit} className="space-y-4">
                            <div className="grid grid-cols-2 gap-3">
                                <div className="space-y-1">
                                    <Label className="text-xs font-bold">
                                        ID Komoditas Silinda *
                                    </Label>
                                    <Input
                                        type="number"
                                        min={1}
                                        value={editCommodityId}
                                        onChange={(e) => setEditCommodityId(e.target.value)}
                                        className="h-9 font-mono text-xs"
                                        required
                                    />
                                </div>
                                <div className="space-y-1">
                                    <Label className="text-xs font-bold">
                                        Urutan Tampil
                                    </Label>
                                    <Input
                                        type="number"
                                        min={0}
                                        value={editOrder}
                                        onChange={(e) => setEditOrder(e.target.value)}
                                        className="h-9 font-mono text-xs"
                                    />
                                </div>
                            </div>

                            <div className="grid grid-cols-3 gap-3">
                                <div className="col-span-2 space-y-1">
                                    <Label className="text-xs font-bold">
                                        Nama Komoditas *
                                    </Label>
                                    <Input
                                        value={editName}
                                        onChange={(e) => setEditName(e.target.value)}
                                        className="h-9 text-xs"
                                        required
                                    />
                                </div>
                                <div className="space-y-1">
                                    <Label className="text-xs font-bold">Satuan *</Label>
                                    <Input
                                        value={editUnit}
                                        onChange={(e) => setEditUnit(e.target.value)}
                                        className="h-9 text-xs"
                                        required
                                    />
                                </div>
                            </div>

                            <div className="space-y-1.5">
                                <Label className="text-xs font-bold">
                                    Gambar Komoditas (Maks 2 MB)
                                </Label>
                                <div className="flex items-center gap-3">
                                    {editImagePreview && !removeExistingImage ? (
                                        <div className="relative">
                                            <img
                                                src={editImagePreview}
                                                alt="Preview"
                                                className="size-14 rounded-lg border object-cover"
                                            />
                                            <button
                                                type="button"
                                                onClick={() => {
                                                    setEditImage(null);
                                                    setEditImagePreview(null);
                                                    setRemoveExistingImage(true);
                                                }}
                                                title="Hapus gambar"
                                                className="absolute -top-1.5 -right-1.5 flex size-5 items-center justify-center rounded-full bg-rose-600 text-white shadow"
                                            >
                                                <X className="size-3" />
                                            </button>
                                        </div>
                                    ) : (
                                        <div className="flex size-14 items-center justify-center rounded-lg border border-dashed border-neutral-300 bg-neutral-50 text-neutral-400">
                                            <ImageIcon className="size-5" />
                                        </div>
                                    )}
                                    <label className="inline-flex cursor-pointer items-center gap-1.5 rounded-lg border border-teal-300 bg-teal-50/60 px-3 py-2 text-xs font-bold text-[#006565] hover:bg-teal-100/70">
                                        <Upload className="size-3.5" />
                                        {editImagePreview && !removeExistingImage
                                            ? 'Ganti Gambar'
                                            : 'Pilih Gambar'}
                                        <input
                                            type="file"
                                            accept="image/*"
                                            onChange={handleEditImageChange}
                                            className="hidden"
                                        />
                                    </label>
                                </div>
                            </div>

                            <div className="flex items-center gap-2">
                                <input
                                    id="edit-silinda-active"
                                    type="checkbox"
                                    checked={editIsActive}
                                    onChange={(e) => setEditIsActive(e.target.checked)}
                                    className="size-4 rounded border-neutral-300 text-[#006565]"
                                />
                                <Label htmlFor="edit-silinda-active" className="text-xs font-bold">
                                    Aktif (ikut ditarik otomatis harian jam 12:30 WIB)
                                </Label>
                            </div>

                            <DialogFooter className="gap-2">
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    onClick={() => setEditModalOpen(false)}
                                    className="text-xs"
                                >
                                    Batal
                                </Button>
                                <Button
                                    type="submit"
                                    size="sm"
                                    disabled={isSubmittingEdit}
                                    className="gap-1.5 bg-[#006565] text-xs font-bold text-white hover:bg-[#005252]"
                                >
                                    {isSubmittingEdit ? (
                                        <>
                                            <Loader2 className="size-3.5 animate-spin" />
                                            Menyimpan...
                                        </>
                                    ) : (
                                        'Simpan Perubahan'
                                    )}
                                </Button>
                            </DialogFooter>
                        </form>
                    </DialogContent>
                </Dialog>
            </div>
        </>
    );
}

SilindaIndex.layout = {
    breadcrumbs: [
        {
            title: 'Dashboard',
            href: dashboard(),
        },
        {
            title: 'Silinda',
            href: '/panel-harga/silinda',
        },
    ] satisfies BreadcrumbItem[],
};
