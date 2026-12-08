import { Head, router } from '@inertiajs/react';
import {
    Calendar,
    Crosshair,
    Download,
    ExternalLink,
    Image as ImageIcon,
    Loader2,
    MapPin,
    Pencil,
    Plus,
    Search,
    ShoppingBag,
    Trash2,
    Upload,
    X,
} from 'lucide-react';
import React, { useEffect, useMemo, useState } from 'react';
import { toast } from 'sonner';

import ShimmerImage from '@/components/shimmer-image';
import { TablePagination } from '@/components/sppd/table-pagination';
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

interface GpmPhoto {
    path: string;
    url: string;
}

interface GpmAdminItem {
    id: number;
    nama_kegiatan: string;
    tanggal_pelaksanaan: string;
    tanggal_formatted: string;
    kecamatan: string;
    desa: string;
    latitude: number | null;
    longitude: number | null;
    sumber_dana: string;
    keterangan: string;
    dokumentasi: GpmPhoto[];
    creator_name: string;
}

interface PageProps {
    activities: GpmAdminItem[];
    sumberDanaOptions: string[];
    territory: {
        kecamatanList: string[];
        desaByKecamatan: Record<string, string[]>;
        centroids: Record<
            string,
            Record<string, { lon: number; lat: number }>
        >;
    };
    statistics: {
        total_kegiatan: number;
        tahun_ini: number;
        tahun_berjalan: number;
        total_kecamatan: number;
        total_desa: number;
    };
}

function getWibToday(): string {
    return new Intl.DateTimeFormat('en-CA', {
        timeZone: 'Asia/Jakarta',
    }).format(new Date());
}

function formatFileSize(bytes: number): string {
    if (bytes < 1024) return `${bytes} B`;
    if (bytes < 1024 * 1024) return `${Math.round(bytes / 1024)} KB`;
    return `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
}

async function compressImageFile(
    file: File,
    maxDim = 1280,
    quality = 0.78
): Promise<File> {
    if (!file.type.startsWith('image/')) return file;

    try {
        const bitmap = await createImageBitmap(file);
        const { width, height } = bitmap;
        const scale = Math.min(1, maxDim / Math.max(width, height));
        const targetW = Math.max(1, Math.round(width * scale));
        const targetH = Math.max(1, Math.round(height * scale));

        const canvas = document.createElement('canvas');
        canvas.width = targetW;
        canvas.height = targetH;
        const ctx = canvas.getContext('2d');
        if (!ctx) {
            bitmap.close();
            return file;
        }
        ctx.drawImage(bitmap, 0, 0, targetW, targetH);
        bitmap.close();

        const blob = await new Promise<Blob | null>((resolve) => {
            canvas.toBlob(
                (b) => {
                    if (b && b.size > 0) {
                        resolve(b);
                    } else {
                        canvas.toBlob(resolve, 'image/jpeg', quality);
                    }
                },
                'image/webp',
                quality
            );
        });

        if (!blob || (blob.size >= file.size && scale === 1)) {
            return file;
        }

        const ext = blob.type === 'image/webp' ? 'webp' : 'jpg';
        const baseName = file.name.replace(/\.[^.]+$/, '') || 'gpm-photo';
        return new File([blob], `${baseName}.${ext}`, {
            type: blob.type,
            lastModified: Date.now(),
        });
    } catch {
        return file;
    }
}

const ADMIN_PERIOD_OPTIONS = [
    { value: 'ALL', label: 'Semua Periode', start: 1, end: 12 },
    { value: 'TW1', label: 'Triwulan 1 (Jan–Mar)', start: 1, end: 3 },
    { value: 'TW2', label: 'Triwulan 2 (Apr–Jun)', start: 4, end: 6 },
    { value: 'TW3', label: 'Triwulan 3 (Jul–Sep)', start: 7, end: 9 },
    { value: 'TW4', label: 'Triwulan 4 (Okt–Des)', start: 10, end: 12 },
    { value: 'S1', label: 'Semester 1 (Jan–Jun)', start: 1, end: 6 },
    { value: 'S2', label: 'Semester 2 (Jul–Des)', start: 7, end: 12 },
] as const;

export default function GpmAdminIndex({
    activities = [],
    sumberDanaOptions = [],
    territory,
    statistics,
}: PageProps) {
    // Filter & Pagination
    const [yearFilter, setYearFilter] = useState<string>('ALL');
    const [periodFilter, setPeriodFilter] = useState<string>('ALL');
    const [kecamatanFilter, setKecamatanFilter] = useState<string>('ALL');
    const [searchQuery, setSearchQuery] = useState('');
    const [page, setPage] = useState(1);
    const [perPage, setPerPage] = useState(10);

    // Modal Form State
    const [modalOpen, setModalOpen] = useState(false);
    const [editingItem, setEditingItem] = useState<GpmAdminItem | null>(null);
    const [namaKegiatan, setNamaKegiatan] = useState('');
    const [tanggalPelaksanaan, setTanggalPelaksanaan] = useState(getWibToday);
    const [kecamatan, setKecamatan] = useState('');
    const [desa, setDesa] = useState('');
    const [latitude, setLatitude] = useState('');
    const [longitude, setLongitude] = useState('');
    const [sumberDana, setSumberDana] = useState(sumberDanaOptions[0] || '');
    const [keterangan, setKeterangan] = useState('');
    const [existingPhotos, setExistingPhotos] = useState<GpmPhoto[]>([]);
    const [removedPhotos, setRemovedPhotos] = useState<string[]>([]);
    const [newFiles, setNewFiles] = useState<File[]>([]);
    const [newFilePreviews, setNewFilePreviews] = useState<string[]>([]);
    const [isSubmitting, setIsSubmitting] = useState(false);

    // Gallery preview modal
    const [previewItem, setPreviewItem] = useState<GpmAdminItem | null>(null);

    const availableYears = useMemo(() => {
        const set = new Set<string>([String(statistics.tahun_berjalan)]);
        activities.forEach((a) => {
            const yr = String(a.tanggal_pelaksanaan || '').slice(0, 4);
            if (/^\d{4}$/.test(yr)) set.add(yr);
        });
        return Array.from(set).sort((a, b) => b.localeCompare(a));
    }, [activities, statistics.tahun_berjalan]);

    const filteredActivities = useMemo(() => {
        const q = searchQuery.trim().toLowerCase();
        const activePeriod = ADMIN_PERIOD_OPTIONS.find(
            (p) => p.value === periodFilter
        );
        return activities.filter((a) => {
            if (
                yearFilter !== 'ALL' &&
                String(a.tanggal_pelaksanaan || '').slice(0, 4) !== yearFilter
            ) {
                return false;
            }
            if (periodFilter !== 'ALL' && activePeriod) {
                const monthNum = parseInt(
                    String(a.tanggal_pelaksanaan || '').slice(5, 7),
                    10
                );
                if (
                    Number.isNaN(monthNum) ||
                    monthNum < activePeriod.start ||
                    monthNum > activePeriod.end
                ) {
                    return false;
                }
            }
            if (
                kecamatanFilter !== 'ALL' &&
                a.kecamatan.toUpperCase() !== kecamatanFilter.toUpperCase()
            ) {
                return false;
            }
            if (!q) return true;
            return (
                a.nama_kegiatan.toLowerCase().includes(q) ||
                a.desa.toLowerCase().includes(q) ||
                a.kecamatan.toLowerCase().includes(q) ||
                a.sumber_dana.toLowerCase().includes(q) ||
                a.keterangan.toLowerCase().includes(q)
            );
        });
    }, [activities, yearFilter, periodFilter, kecamatanFilter, searchQuery]);

    useEffect(() => {
        setPage(1);
    }, [yearFilter, kecamatanFilter, searchQuery]);

    const safePage = Math.min(
        page,
        Math.max(1, Math.ceil(filteredActivities.length / perPage))
    );
    const paginatedActivities = useMemo(() => {
        const start = (safePage - 1) * perPage;
        return filteredActivities.slice(start, start + perPage);
    }, [filteredActivities, safePage, perPage]);

    const desaOptions = useMemo(() => {
        if (!kecamatan) return [];
        const matchKey = Object.keys(territory.desaByKecamatan).find(
            (k) => k.toUpperCase() === kecamatan.toUpperCase()
        );
        return matchKey ? territory.desaByKecamatan[matchKey] : [];
    }, [kecamatan, territory.desaByKecamatan]);

    const fillVillageCoordinates = (kecVal: string, desaVal: string) => {
        const kecUpper = kecVal.toUpperCase();
        const desUpper = desaVal.toUpperCase();
        const coords = territory.centroids?.[kecUpper]?.[desUpper];
        if (coords) {
            setLatitude(String(coords.lat));
            setLongitude(String(coords.lon));
            toast.success(
                `Koordinat Desa ${desaVal} diisi otomatis (${coords.lat}, ${coords.lon}).`
            );
        } else {
            toast.info(
                'Koordinat centroid desa tidak ditemukan, silakan isi manual.'
            );
        }
    };

    const resetForm = () => {
        newFilePreviews.forEach((url) => URL.revokeObjectURL(url));
        setEditingItem(null);
        setNamaKegiatan('');
        setTanggalPelaksanaan(getWibToday());
        setKecamatan('');
        setDesa('');
        setLatitude('');
        setLongitude('');
        setSumberDana(sumberDanaOptions[0] || '');
        setKeterangan('');
        setExistingPhotos([]);
        setRemovedPhotos([]);
        setNewFiles([]);
        setNewFilePreviews([]);
    };

    const openCreateModal = () => {
        resetForm();
        setModalOpen(true);
    };

    const openEditModal = (item: GpmAdminItem) => {
        resetForm();
        setEditingItem(item);
        setNamaKegiatan(item.nama_kegiatan);
        setTanggalPelaksanaan(item.tanggal_pelaksanaan);
        setKecamatan(item.kecamatan);
        setDesa(item.desa);
        setLatitude(item.latitude !== null ? String(item.latitude) : '');
        setLongitude(item.longitude !== null ? String(item.longitude) : '');
        setSumberDana(item.sumber_dana || '');
        setKeterangan(item.keterangan || '');
        setExistingPhotos(item.dokumentasi || []);
        setModalOpen(true);
    };

    const [isCompressingPhotos, setIsCompressingPhotos] = useState(false);

    const handleFilesSelected = async (
        e: React.ChangeEvent<HTMLInputElement>
    ) => {
        const files = Array.from(e.target.files || []);
        e.target.value = '';
        if (files.length === 0) return;

        setIsCompressingPhotos(true);
        try {
            const compressed = await Promise.all(
                files.map((f) => compressImageFile(f))
            );
            const previews = compressed.map((f) => URL.createObjectURL(f));
            setNewFiles((prev) => [...prev, ...compressed]);
            setNewFilePreviews((prev) => [...prev, ...previews]);
        } finally {
            setIsCompressingPhotos(false);
        }
    };

    const removeNewFile = (index: number) => {
        URL.revokeObjectURL(newFilePreviews[index]);
        setNewFiles((prev) => prev.filter((_, i) => i !== index));
        setNewFilePreviews((prev) => prev.filter((_, i) => i !== index));
    };

    const toggleRemoveExistingPhoto = (path: string) => {
        setRemovedPhotos((prev) =>
            prev.includes(path)
                ? prev.filter((p) => p !== path)
                : [...prev, path]
        );
    };

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        if (!namaKegiatan.trim() || !kecamatan || !desa) {
            toast.error('Nama Kegiatan, Kecamatan, dan Desa wajib diisi.');
            return;
        }

        const formData = new FormData();
        formData.append('nama_kegiatan', namaKegiatan.trim());
        formData.append('tanggal_pelaksanaan', tanggalPelaksanaan);
        formData.append('kecamatan', kecamatan);
        formData.append('desa', desa);
        if (latitude.trim() !== '') formData.append('latitude', latitude.trim());
        if (longitude.trim() !== '')
            formData.append('longitude', longitude.trim());
        formData.append('sumber_dana', sumberDana.trim());
        formData.append('keterangan', keterangan.trim());

        removedPhotos.forEach((p, idx) => {
            formData.append(`removed_photos[${idx}]`, p);
        });
        newFiles.forEach((file) => {
            formData.append('dokumentasi[]', file);
        });

        setIsSubmitting(true);
        const targetUrl = editingItem
            ? `/gpm-admin/${editingItem.id}`
            : '/gpm-admin';

        router.post(targetUrl, formData, {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                toast.success(
                    editingItem
                        ? 'Data kegiatan GPM berhasil diperbarui.'
                        : 'Data kegiatan GPM berhasil ditambahkan.'
                );
                setModalOpen(false);
                resetForm();
            },
            onError: (errors) => {
                const first = Object.values(errors)[0];
                toast.error(
                    first ? String(first) : 'Gagal menyimpan data kegiatan GPM.'
                );
            },
            onFinish: () => setIsSubmitting(false),
        });
    };

    const adminPdfUrl = useMemo(() => {
        const params = new URLSearchParams();
        if (yearFilter !== 'ALL') params.set('year', yearFilter);
        if (periodFilter !== 'ALL') params.set('period', periodFilter);
        if (kecamatanFilter !== 'ALL') params.set('kecamatan', kecamatanFilter);
        if (searchQuery.trim()) params.set('search', searchQuery.trim());
        const qs = params.toString();
        return qs ? `/gpm/pdf?${qs}` : '/gpm/pdf';
    }, [yearFilter, periodFilter, kecamatanFilter, searchQuery]);

    const handleDelete = (item: GpmAdminItem) => {
        if (
            !window.confirm(
                `Hapus kegiatan GPM "${item.nama_kegiatan}" (${item.tanggal_formatted}) beserta seluruh foto dokumentasinya?`
            )
        ) {
            return;
        }
        router.delete(`/gpm-admin/${item.id}`, {
            preserveScroll: true,
            onSuccess: () => {
                toast.success('Data kegiatan GPM berhasil dihapus.');
            },
        });
    };

    return (
        <>
            <Head title="Kelola Gerakan Pangan Murah (GPM) - DKPP Indramayu" />

            <div className="flex flex-1 flex-col gap-5 p-4 md:p-6">
                {/* HEADER */}
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div className="flex items-center gap-3">
                        <div className="flex size-11 items-center justify-center rounded-xl bg-[#006565] text-white shadow-sm">
                            <ShoppingBag className="size-5" />
                        </div>
                        <div>
                            <h1 className="text-2xl font-bold tracking-tight text-neutral-900 dark:text-neutral-100">
                                Gerakan Pangan Murah (GPM)
                            </h1>
                            <p className="text-sm text-neutral-500 dark:text-neutral-400">
                                Kelola data pelaksanaan GPM, lokasi koordinat peta sebaran, sumber dana, dan arsip dokumentasi foto.
                            </p>
                        </div>
                    </div>

                    <div className="flex flex-wrap items-center gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            asChild
                            className="h-9 gap-1.5 border-teal-300 text-xs font-bold text-[#006565] hover:bg-teal-50"
                        >
                            <a
                                href={adminPdfUrl}
                                target="_blank"
                                rel="noreferrer"
                            >
                                <Download className="size-4" />
                                Download PDF
                            </a>
                        </Button>
                        <Button
                            type="button"
                            variant="outline"
                            asChild
                            className="h-9 gap-1.5 border-teal-300 text-xs font-bold text-[#006565] hover:bg-teal-50"
                        >
                            <a href="/gpm" target="_blank" rel="noreferrer">
                                <ExternalLink className="size-4" />
                                Lihat Portal Publik (/gpm)
                            </a>
                        </Button>
                        <Button
                            type="button"
                            onClick={openCreateModal}
                            className="h-9 gap-1.5 bg-[#006565] text-xs font-bold text-white hover:bg-[#005252]"
                        >
                            <Plus className="size-4" />
                            Tambah Kegiatan GPM
                        </Button>
                    </div>
                </div>

                {/* KPI CARDS */}
                <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    <div className="rounded-2xl border border-teal-200/70 bg-gradient-to-br from-white via-teal-50/30 to-emerald-50/40 px-4 py-3 shadow-2xs dark:border-teal-900/60 dark:from-neutral-900">
                        <div className="text-[10.5px] font-bold tracking-wider text-teal-700/80 uppercase">
                            Total Kegiatan GPM
                        </div>
                        <div className="mt-1 text-2xl font-black text-[#006565] dark:text-teal-300">
                            {statistics.total_kegiatan}
                        </div>
                        <p className="text-[11px] text-neutral-500">
                            Seluruh tahun tercatat
                        </p>
                    </div>

                    <div className="rounded-2xl border border-emerald-200/70 bg-gradient-to-br from-white via-emerald-50/30 to-teal-50/30 px-4 py-3 shadow-2xs dark:border-emerald-900/60 dark:from-neutral-900">
                        <div className="text-[10.5px] font-bold tracking-wider text-emerald-700/80 uppercase">
                            Pelaksanaan Tahun {statistics.tahun_berjalan}
                        </div>
                        <div className="mt-1 text-2xl font-black text-emerald-700 dark:text-emerald-300">
                            {statistics.tahun_ini}
                        </div>
                        <p className="text-[11px] text-neutral-500">
                            Kegiatan tahun berjalan
                        </p>
                    </div>

                    <div className="rounded-2xl border border-sky-200/70 bg-gradient-to-br from-white via-sky-50/30 to-blue-50/30 px-4 py-3 shadow-2xs dark:border-sky-900/60 dark:from-neutral-900">
                        <div className="text-[10.5px] font-bold tracking-wider text-sky-700/80 uppercase">
                            Kecamatan Terjangkau
                        </div>
                        <div className="mt-1 text-2xl font-black text-sky-700 dark:text-sky-300">
                            {statistics.total_kecamatan}{' '}
                            <span className="text-xs font-bold text-neutral-400">
                                / 31
                            </span>
                        </div>
                        <p className="text-[11px] text-neutral-500">
                            Kabupaten Indramayu
                        </p>
                    </div>

                    <div className="rounded-2xl border border-amber-200/70 bg-gradient-to-br from-white via-amber-50/30 to-orange-50/30 px-4 py-3 shadow-2xs dark:border-amber-900/60 dark:from-neutral-900">
                        <div className="text-[10.5px] font-bold tracking-wider text-amber-700/80 uppercase">
                            Desa / Kel. Terjangkau
                        </div>
                        <div className="mt-1 text-2xl font-black text-amber-700 dark:text-amber-300">
                            {statistics.total_desa}
                        </div>
                        <p className="text-[11px] text-neutral-500">
                            Titik lokasi kegiatan
                        </p>
                    </div>
                </div>

                {/* TABEL DATA GPM */}
                <Card className="border-sidebar-border/70 shadow-xs">
                    <CardHeader className="border-b border-neutral-100 pb-4 dark:border-neutral-800">
                        <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                            <div>
                                <CardTitle className="text-base font-extrabold">
                                    Daftar Kegiatan GPM Tersimpan (
                                    {filteredActivities.length} Kegiatan)
                                </CardTitle>
                                <p className="text-xs text-neutral-500">
                                    Data yang disimpan di sini otomatis tampil pada peta sebaran, grafik bulanan, dan daftar publik di <code>/gpm</code>.
                                </p>
                            </div>

                            <div className="flex flex-wrap items-center gap-2">
                                <div className="w-full sm:w-32">
                                    <Select
                                        value={yearFilter}
                                        onValueChange={setYearFilter}
                                    >
                                        <SelectTrigger className="h-9 bg-white text-xs dark:bg-neutral-900">
                                            <SelectValue placeholder="Tahun" />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="ALL">
                                                Semua Tahun
                                            </SelectItem>
                                            {availableYears.map((yr) => (
                                                <SelectItem key={yr} value={yr}>
                                                    Tahun {yr}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                </div>

                                <div className="w-full sm:w-44">
                                    <Select
                                        value={periodFilter}
                                        onValueChange={(v) => {
                                            setPeriodFilter(v);
                                            setPage(1);
                                        }}
                                    >
                                        <SelectTrigger className="h-9 bg-white text-xs dark:bg-neutral-900">
                                            <SelectValue placeholder="Periode" />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {ADMIN_PERIOD_OPTIONS.map((p) => (
                                                <SelectItem
                                                    key={p.value}
                                                    value={p.value}
                                                >
                                                    {p.label}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                </div>

                                <div className="w-full sm:w-44">
                                    <Select
                                        value={kecamatanFilter}
                                        onValueChange={setKecamatanFilter}
                                    >
                                        <SelectTrigger className="h-9 bg-white text-xs dark:bg-neutral-900">
                                            <SelectValue placeholder="Kecamatan" />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="ALL">
                                                Semua Kecamatan
                                            </SelectItem>
                                            {territory.kecamatanList.map(
                                                (k) => (
                                                    <SelectItem
                                                        key={k}
                                                        value={k}
                                                    >
                                                        Kec. {k}
                                                    </SelectItem>
                                                )
                                            )}
                                        </SelectContent>
                                    </Select>
                                </div>

                                <div className="relative w-full sm:w-64">
                                    <Search className="pointer-events-none absolute top-2.5 left-3 size-4 text-neutral-400" />
                                    <Input
                                        placeholder="Cari kegiatan, desa, sumber dana..."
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
                                        <th className="px-4 py-3">Tanggal</th>
                                        <th className="px-4 py-3">
                                            Nama Kegiatan
                                        </th>
                                        <th className="px-4 py-3">
                                            Desa &amp; Kecamatan
                                        </th>
                                        <th className="px-4 py-3">Koordinat</th>
                                        <th className="px-4 py-3">
                                            Sumber Dana
                                        </th>
                                        <th className="px-4 py-3 text-center">
                                            Foto
                                        </th>
                                        <th className="px-4 py-3 text-right">
                                            Aksi
                                        </th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-neutral-200 dark:divide-neutral-800">
                                    {paginatedActivities.length === 0 ? (
                                        <tr>
                                            <td
                                                colSpan={8}
                                                className="px-4 py-10 text-center text-neutral-400"
                                            >
                                                Belum ada data kegiatan GPM. Klik{' '}
                                                <strong>
                                                    Tambah Kegiatan GPM
                                                </strong>{' '}
                                                untuk mulai mendata.
                                            </td>
                                        </tr>
                                    ) : (
                                        paginatedActivities.map((item, idx) => (
                                            <tr
                                                key={item.id}
                                                className="hover:bg-neutral-50/80 dark:hover:bg-neutral-900/50"
                                            >
                                                <td className="px-3 py-3 text-center font-bold text-neutral-500">
                                                    {(safePage - 1) * perPage +
                                                        idx +
                                                        1}
                                                </td>
                                                <td className="px-4 py-3 whitespace-nowrap font-semibold">
                                                    {item.tanggal_formatted}
                                                </td>
                                                <td className="max-w-xs px-4 py-3">
                                                    <div className="font-bold text-neutral-900 dark:text-neutral-100">
                                                        {item.nama_kegiatan}
                                                    </div>
                                                    {item.keterangan && (
                                                        <div className="mt-0.5 line-clamp-1 text-[11px] text-neutral-500">
                                                            {item.keterangan}
                                                        </div>
                                                    )}
                                                </td>
                                                <td className="px-4 py-3 whitespace-nowrap">
                                                    <div className="font-semibold">
                                                        Desa {item.desa}
                                                    </div>
                                                    <div className="text-[11px] text-neutral-500">
                                                        Kec. {item.kecamatan}
                                                    </div>
                                                </td>
                                                <td className="px-4 py-3 whitespace-nowrap font-mono text-[11px] text-neutral-600">
                                                    {item.latitude !== null &&
                                                    item.longitude !== null ? (
                                                        <span>
                                                            {item.latitude.toFixed(
                                                                5
                                                            )}
                                                            ,{' '}
                                                            {item.longitude.toFixed(
                                                                5
                                                            )}
                                                        </span>
                                                    ) : (
                                                        <span className="text-neutral-400">
                                                            Auto desa
                                                        </span>
                                                    )}
                                                </td>
                                                <td className="px-4 py-3">
                                                    <Badge
                                                        variant="outline"
                                                        className="border-teal-300 bg-teal-50/50 text-[10.5px] font-bold text-[#006565]"
                                                    >
                                                        {item.sumber_dana || '-'}
                                                    </Badge>
                                                </td>
                                                <td className="px-4 py-3 text-center">
                                                    {item.dokumentasi.length >
                                                    0 ? (
                                                        <Button
                                                            type="button"
                                                            size="sm"
                                                            variant="outline"
                                                            onClick={() =>
                                                                setPreviewItem(
                                                                    item
                                                                )
                                                            }
                                                            className="h-7 gap-1 px-2 text-[11px] font-bold text-[#006565]"
                                                        >
                                                            <ImageIcon className="size-3.5" />
                                                            {
                                                                item.dokumentasi
                                                                    .length
                                                            }
                                                        </Button>
                                                    ) : (
                                                        <span className="text-neutral-400">
                                                            0
                                                        </span>
                                                    )}
                                                </td>
                                                <td className="px-4 py-3 text-right whitespace-nowrap">
                                                    <div className="flex items-center justify-end gap-1">
                                                        <Button
                                                            type="button"
                                                            size="sm"
                                                            variant="outline"
                                                            onClick={() =>
                                                                openEditModal(
                                                                    item
                                                                )
                                                            }
                                                            className="h-7 gap-1 px-2 text-[11px]"
                                                        >
                                                            <Pencil className="size-3.5" />
                                                            Edit
                                                        </Button>
                                                        <Button
                                                            type="button"
                                                            size="sm"
                                                            variant="ghost"
                                                            onClick={() =>
                                                                handleDelete(
                                                                    item
                                                                )
                                                            }
                                                            className="h-7 px-2 text-rose-600 hover:bg-rose-50 hover:text-rose-700"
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
                        <TablePagination
                            totalItems={filteredActivities.length}
                            currentPage={safePage}
                            perPage={perPage}
                            onPageChange={setPage}
                            onPerPageChange={(n) => {
                                setPerPage(n);
                                setPage(1);
                            }}
                        />
                    </CardContent>
                </Card>

                {/* DIALOG FORM TAMBAH / EDIT GPM */}
                <Dialog
                    open={modalOpen}
                    onOpenChange={(open) => {
                        setModalOpen(open);
                        if (!open) resetForm();
                    }}
                >
                    <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
                        <DialogHeader>
                            <DialogTitle className="flex items-center gap-2 text-[#006565]">
                                <ShoppingBag className="size-5" />
                                {editingItem
                                    ? 'Edit Data Kegiatan GPM'
                                    : 'Tambah Kegiatan Gerakan Pangan Murah (GPM)'}
                            </DialogTitle>
                            <DialogDescription>
                                Lengkapi detail pelaksanaan GPM, lokasi desa/kecamatan, koordinat peta, sumber dana, dan unggah foto dokumentasi (bisa lebih dari 1 foto).
                            </DialogDescription>
                        </DialogHeader>

                        <form onSubmit={handleSubmit} className="space-y-4">
                            <div className="grid gap-3 sm:grid-cols-3">
                                <div className="space-y-1.5 sm:col-span-2">
                                    <Label className="text-xs font-bold">
                                        Nama Kegiatan *
                                    </Label>
                                    <Input
                                        required
                                        value={namaKegiatan}
                                        onChange={(e) =>
                                            setNamaKegiatan(e.target.value)
                                        }
                                        placeholder="Contoh: GPM Stabilisasi Harga Jelang HBKN"
                                        className="h-9 text-xs"
                                    />
                                </div>
                                <div className="space-y-1.5">
                                    <Label className="text-xs font-bold">
                                        Tanggal Pelaksanaan *
                                    </Label>
                                    <div className="relative">
                                        <Calendar className="pointer-events-none absolute top-2.5 left-2.5 size-4 text-neutral-400" />
                                        <Input
                                            type="date"
                                            required
                                            value={tanggalPelaksanaan}
                                            onChange={(e) =>
                                                setTanggalPelaksanaan(
                                                    e.target.value
                                                )
                                            }
                                            className="h-9 pl-8 text-xs"
                                        />
                                    </div>
                                </div>
                            </div>

                            <div className="grid gap-3 sm:grid-cols-2">
                                <div className="space-y-1.5">
                                    <Label className="text-xs font-bold">
                                        Kecamatan *
                                    </Label>
                                    <Select
                                        value={kecamatan}
                                        onValueChange={(val) => {
                                            setKecamatan(val);
                                            setDesa('');
                                        }}
                                    >
                                        <SelectTrigger className="h-9 text-xs">
                                            <SelectValue placeholder="Pilih Kecamatan..." />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {territory.kecamatanList.map(
                                                (k) => (
                                                    <SelectItem
                                                        key={k}
                                                        value={k}
                                                    >
                                                        {k}
                                                    </SelectItem>
                                                )
                                            )}
                                        </SelectContent>
                                    </Select>
                                </div>

                                <div className="space-y-1.5">
                                    <Label className="text-xs font-bold">
                                        Desa / Kelurahan *
                                    </Label>
                                    <Select
                                        value={desa}
                                        disabled={!kecamatan}
                                        onValueChange={(val) => {
                                            setDesa(val);
                                            if (!latitude && !longitude) {
                                                const c =
                                                    territory.centroids?.[
                                                        kecamatan.toUpperCase()
                                                    ]?.[val.toUpperCase()];
                                                if (c) {
                                                    setLatitude(String(c.lat));
                                                    setLongitude(String(c.lon));
                                                }
                                            }
                                        }}
                                    >
                                        <SelectTrigger className="h-9 text-xs">
                                            <SelectValue placeholder="Pilih Desa..." />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {desaOptions.map((d) => (
                                                <SelectItem key={d} value={d}>
                                                    {d}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                </div>
                            </div>

                            {/* Koordinat */}
                            <div className="rounded-xl border border-teal-200/70 bg-teal-50/30 p-3 dark:border-teal-900 dark:bg-teal-950/20">
                                <div className="mb-2 flex flex-wrap items-center justify-between gap-2">
                                    <Label className="flex items-center gap-1.5 text-xs font-bold text-[#006565]">
                                        <MapPin className="size-3.5" />
                                        Koordinat Lokasi (Opsional)
                                    </Label>
                                    {kecamatan && desa && (
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="outline"
                                            onClick={() =>
                                                fillVillageCoordinates(
                                                    kecamatan,
                                                    desa
                                                )
                                            }
                                            className="h-7 gap-1 border-teal-300 text-[11px] font-bold text-[#006565]"
                                        >
                                            <Crosshair className="size-3" />
                                            Isi Koordinat Desa
                                        </Button>
                                    )}
                                </div>
                                <div className="grid gap-3 sm:grid-cols-2">
                                    <div className="space-y-1">
                                        <Label className="text-[11px]">
                                            Latitude (Lintang)
                                        </Label>
                                        <Input
                                            type="text"
                                            value={latitude}
                                            onChange={(e) =>
                                                setLatitude(e.target.value)
                                            }
                                            placeholder="-6.327500"
                                            className="h-8 bg-white font-mono text-xs dark:bg-neutral-900"
                                        />
                                    </div>
                                    <div className="space-y-1">
                                        <Label className="text-[11px]">
                                            Longitude (Bujur)
                                        </Label>
                                        <Input
                                            type="text"
                                            value={longitude}
                                            onChange={(e) =>
                                                setLongitude(e.target.value)
                                            }
                                            placeholder="108.324900"
                                            className="h-8 bg-white font-mono text-xs dark:bg-neutral-900"
                                        />
                                    </div>
                                </div>
                            </div>

                            {/* Sumber Dana & Keterangan */}
                            <div className="space-y-1.5">
                                <Label className="text-xs font-bold">
                                    Sumber Dana
                                </Label>
                                <Input
                                    list="gpm-sumber-dana-list"
                                    value={sumberDana}
                                    onChange={(e) =>
                                        setSumberDana(e.target.value)
                                    }
                                    placeholder="Pilih atau ketik sumber dana..."
                                    className="h-9 text-xs"
                                />
                                <datalist id="gpm-sumber-dana-list">
                                    {sumberDanaOptions.map((opt) => (
                                        <option key={opt} value={opt} />
                                    ))}
                                </datalist>
                            </div>

                            <div className="space-y-1.5">
                                <Label className="text-xs font-bold">
                                    Keterangan
                                </Label>
                                <textarea
                                    rows={3}
                                    value={keterangan}
                                    onChange={(e) =>
                                        setKeterangan(e.target.value)
                                    }
                                    placeholder="Komoditas yang dijual, jumlah pengunjung, kolaborasi mitra, dll."
                                    className="w-full rounded-md border border-input bg-background px-3 py-2 text-xs ring-offset-background focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                />
                            </div>

                            {/* Upload Multiple Dokumentasi */}
                            <div className="space-y-2">
                                <Label className="text-xs font-bold">
                                    Dokumentasi Foto (Bisa Lebih dari 1 Foto)
                                </Label>
                                <label className="flex cursor-pointer flex-col items-center justify-center rounded-xl border-2 border-dashed border-teal-300 bg-teal-50/30 px-4 py-4 text-center transition hover:bg-teal-50/70 dark:border-teal-800 dark:bg-teal-950/20">
                                    <Upload className="mb-1 size-5 text-[#006565]" />
                                    <span className="text-xs font-bold text-[#006565]">
                                        Klik untuk memilih foto dokumentasi
                                    </span>
                                    <span className="text-[10.5px] text-neutral-500">
                                        {isCompressingPhotos
                                            ? 'Mengompres foto agar hemat penyimpanan...'
                                            : 'Format JPG, PNG, WEBP — otomatis dikompres ke WebP (maks. 1280px)'}
                                    </span>
                                    <input
                                        type="file"
                                        accept="image/jpeg,image/png,image/webp"
                                        multiple
                                        onChange={handleFilesSelected}
                                        className="hidden"
                                    />
                                </label>

                                {/* Existing photos (edit mode) */}
                                {existingPhotos.length > 0 && (
                                    <div className="space-y-1">
                                        <div className="text-[11px] font-bold text-neutral-600">
                                            Foto Tersimpan (klik X untuk menandai hapus):
                                        </div>
                                        <div className="grid grid-cols-3 gap-2 sm:grid-cols-4">
                                            {existingPhotos.map((photo) => {
                                                const marked =
                                                    removedPhotos.includes(
                                                        photo.path
                                                    );
                                                return (
                                                    <div
                                                        key={photo.path}
                                                        className={`relative overflow-hidden rounded-lg border ${
                                                            marked
                                                                ? 'border-rose-500 opacity-40'
                                                                : 'border-neutral-200'
                                                        }`}
                                                    >
                                                        <img
                                                            src={photo.url}
                                                            alt="Dokumentasi"
                                                            className="h-20 w-full object-cover"
                                                        />
                                                        <button
                                                            type="button"
                                                            onClick={() =>
                                                                toggleRemoveExistingPhoto(
                                                                    photo.path
                                                                )
                                                            }
                                                            className={`absolute top-1 right-1 rounded-full p-1 text-white ${
                                                                marked
                                                                    ? 'bg-emerald-600'
                                                                    : 'bg-rose-600'
                                                            }`}
                                                            title={
                                                                marked
                                                                    ? 'Batalkan Hapus'
                                                                    : 'Tandai Hapus'
                                                            }
                                                        >
                                                            <X className="size-3" />
                                                        </button>
                                                    </div>
                                                );
                                            })}
                                        </div>
                                    </div>
                                )}

                                {/* Newly selected files */}
                                {newFilePreviews.length > 0 && (
                                    <div className="space-y-1">
                                        <div className="text-[11px] font-bold text-[#006565]">
                                            Foto Baru ({newFilePreviews.length}{' '}
                                            file siap diunggah):
                                        </div>
                                        <div className="grid grid-cols-3 gap-2 sm:grid-cols-4">
                                            {newFilePreviews.map((url, idx) => (
                                                <div
                                                    key={url}
                                                    className="relative overflow-hidden rounded-lg border border-teal-300"
                                                >
                                                    <img
                                                        src={url}
                                                        alt={`Preview ${idx + 1}`}
                                                        className="h-20 w-full object-cover"
                                                    />
                                                    {newFiles[idx] && (
                                                        <span className="absolute bottom-1 left-1 rounded bg-black/70 px-1.5 py-0.5 text-[9.5px] font-bold text-white">
                                                            {formatFileSize(
                                                                newFiles[idx]
                                                                    .size
                                                            )}
                                                        </span>
                                                    )}
                                                    <button
                                                        type="button"
                                                        onClick={() =>
                                                            removeNewFile(idx)
                                                        }
                                                        className="absolute top-1 right-1 rounded-full bg-black/70 p-1 text-white hover:bg-rose-600"
                                                    >
                                                        <X className="size-3" />
                                                    </button>
                                                </div>
                                            ))}
                                        </div>
                                    </div>
                                )}
                            </div>

                            <DialogFooter>
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() => setModalOpen(false)}
                                    className="text-xs"
                                >
                                    Batal
                                </Button>
                                <Button
                                    type="submit"
                                    disabled={
                                        isSubmitting || isCompressingPhotos
                                    }
                                    className="bg-[#006565] text-xs font-bold text-white hover:bg-[#005252]"
                                >
                                    {(isSubmitting || isCompressingPhotos) && (
                                        <Loader2 className="mr-1.5 size-3.5 animate-spin" />
                                    )}
                                    {editingItem
                                        ? 'Simpan Perubahan'
                                        : 'Simpan Kegiatan GPM'}
                                </Button>
                            </DialogFooter>
                        </form>
                    </DialogContent>
                </Dialog>

                {/* DIALOG PREVIEW FOTO */}
                <Dialog
                    open={Boolean(previewItem)}
                    onOpenChange={(open) => {
                        if (!open) setPreviewItem(null);
                    }}
                >
                    <DialogContent className="max-h-[85vh] overflow-y-auto sm:max-w-2xl">
                        <DialogHeader>
                            <DialogTitle className="text-base font-extrabold text-[#006565]">
                                Dokumentasi: {previewItem?.nama_kegiatan}
                            </DialogTitle>
                            <DialogDescription>
                                {previewItem?.tanggal_formatted} &bull; Desa{' '}
                                {previewItem?.desa}, Kec.{' '}
                                {previewItem?.kecamatan}
                            </DialogDescription>
                        </DialogHeader>
                        <div className="grid gap-3 sm:grid-cols-2">
                            {previewItem?.dokumentasi.map((photo, idx) => (
                                <a
                                    key={photo.path}
                                    href={photo.url}
                                    target="_blank"
                                    rel="noreferrer"
                                    className="overflow-hidden rounded-xl border hover:opacity-90"
                                >
                                    <ShimmerImage
                                        src={photo.url}
                                        alt={`Foto ${idx + 1}`}
                                        containerClassName="h-48 w-full"
                                        className="h-48 w-full object-cover"
                                    />
                                </a>
                            ))}
                        </div>
                    </DialogContent>
                </Dialog>
            </div>
        </>
    );
}

GpmAdminIndex.layout = {
    breadcrumbs: [
        {
            title: 'Dashboard',
            href: dashboard(),
        },
        {
            title: 'Gerakan Pangan Murah (GPM)',
            href: '/gpm-admin',
        },
    ] satisfies BreadcrumbItem[],
};
