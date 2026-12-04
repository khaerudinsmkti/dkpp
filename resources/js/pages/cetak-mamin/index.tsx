import { Head, router } from '@inertiajs/react';
import {
    AlertTriangle,
    CheckCircle2,
    Coffee,
    Download,
    Edit3,
    Eye,
    FileText,
    Plus,
    Printer,
    Search,
    Trash2,
    Utensils,
    Wallet,
} from 'lucide-react';
import React, { useEffect, useMemo, useState } from 'react';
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

interface SubKegiatanItem {
    id: number;
    no_rekening: string;
    nama_kegiatan: string;
    sub_kegiatan: string;
    kode_sub_kegiatan: string;
    tahun_anggaran?: number;
    jenis_anggaran?: string | null;
    total_anggaran?: number | null;
    total_terpakai?: number | null;
    sisa_anggaran?: number | null;
    is_active: boolean;
}

interface DpaItem {
    id: number;
    nomor_dpa: string;
    tahun_anggaran: number;
    keterangan: string | null;
    is_active: boolean;
}

interface PejabatItem {
    id: number;
    nama: string;
    nip: string | null;
    jabatan: string | null;
    is_active: boolean;
}

interface JenisOptionItem {
    value: string;
    label: string;
    kode_rekening: string;
    uraian: string;
}

interface CetakMaminRecord {
    id: number;
    sub_kegiatan_id: number | null;
    sub_kegiatan: {
        id: number;
        kode_sub_kegiatan: string;
        nama_kegiatan: string;
        sub_kegiatan: string;
    } | null;
    dpa_id: number | null;
    dpa: {
        id: number;
        nomor_dpa: string;
        tahun_anggaran: number;
        tanggal_dpa: string | null;
    } | null;
    kepala_dinas_id: number | null;
    kepala_dinas_nama: string | null;
    jenis: string;
    jenis_label: string;
    kode_rekening: string;
    uraian: string;
    jumlah: number;
    terbilang: string;
    created_at_formatted: string;
}

interface BudgetInfo {
    pagu: number;
    realisasi_rka: number;
    terpakai_sptjb: number;
    total_terpakai: number;
    sisa_anggaran: number;
    kode_rekening_rka: string;
    jenis_anggaran: string;
    tahun_anggaran: number;
}

interface PageProps {
    records: CetakMaminRecord[];
    subKegiatans: SubKegiatanItem[];
    allSubKegiatans?: SubKegiatanItem[];
    dpas: DpaItem[];
    kepalaDinasList: PejabatItem[];
    jenisOptions: JenisOptionItem[];
    budgetMap: Record<string, BudgetInfo>;
    statistics: {
        total_records: number;
        total_jumlah: number;
        total_cetak: number;
        total_mamin: number;
    };
}

function formatRupiah(amount: number): string {
    return new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        maximumFractionDigits: 0,
    }).format(amount || 0);
}

function getJenisBadgeClass(jenis: string): string {
    if (jenis === 'cetak') {
        return 'border-sky-200 bg-sky-50 text-sky-700 dark:border-sky-900 dark:bg-sky-950/40 dark:text-sky-300';
    }
    if (jenis === 'mamin_biasa') {
        return 'border-amber-200 bg-amber-50 text-amber-700 dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-300';
    }
    return 'border-emerald-200 bg-emerald-50 text-emerald-700 dark:border-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-300';
}

function getJenisIcon(jenis: string) {
    if (jenis === 'cetak') return Printer;
    if (jenis === 'mamin_biasa') return Coffee;
    return Utensils;
}

export default function CetakMaminIndex({
    records,
    subKegiatans,
    allSubKegiatans,
    dpas,
    kepalaDinasList,
    jenisOptions,
    budgetMap,
    statistics,
}: PageProps) {
    const defaultActiveDpaId = useMemo(
        () => String(dpas.find((d) => d.is_active)?.id || dpas[0]?.id || ''),
        [dpas]
    );
    const defaultKadinId = useMemo(
        () =>
            String(
                kepalaDinasList.find((k) => k.is_active)?.id ||
                    kepalaDinasList[0]?.id ||
                    ''
            ),
        [kepalaDinasList]
    );

    // Form Create State
    const [subKegiatanId, setSubKegiatanId] = useState('');
    const [dpaId, setDpaId] = useState(defaultActiveDpaId);
    const [kepalaDinasId, setKepalaDinasId] = useState(defaultKadinId);
    const [jenis, setJenis] = useState<string>(
        jenisOptions[0]?.value || 'cetak'
    );
    const [jumlah, setJumlah] = useState('');
    const [isSubmitting, setIsSubmitting] = useState(false);

    useEffect(() => {
        if (!dpaId && defaultActiveDpaId) {
            setDpaId(defaultActiveDpaId);
        }
    }, [dpaId, defaultActiveDpaId]);

    useEffect(() => {
        if (!kepalaDinasId && defaultKadinId) {
            setKepalaDinasId(defaultKadinId);
        }
    }, [kepalaDinasId, defaultKadinId]);

    const selectedDpaObj = useMemo(
        () => dpas.find((d) => String(d.id) === String(dpaId)) || null,
        [dpas, dpaId]
    );

    const visibleSubKegiatans = useMemo(() => {
        if (!selectedDpaObj) return subKegiatans;
        const matchedYear = subKegiatans.filter(
            (sk) =>
                !sk.tahun_anggaran ||
                sk.tahun_anggaran === selectedDpaObj.tahun_anggaran
        );
        return matchedYear.length > 0 ? matchedYear : subKegiatans;
    }, [subKegiatans, selectedDpaObj]);

    const selectedSubKegiatanObj = useMemo(
        () =>
            visibleSubKegiatans.find(
                (sk) => String(sk.id) === String(subKegiatanId)
            ) ||
            subKegiatans.find(
                (sk) => String(sk.id) === String(subKegiatanId)
            ) ||
            null,
        [visibleSubKegiatans, subKegiatans, subKegiatanId]
    );

    const selectedJenisMeta = useMemo(
        () => jenisOptions.find((o) => o.value === jenis) || jenisOptions[0],
        [jenisOptions, jenis]
    );

    const getBudgetInfo = (
        subIdStr: string,
        dpaIdStr: string,
        jenisVal: string
    ): BudgetInfo | null => {
        if (!subIdStr || !jenisVal) return null;
        const dpaObj = dpas.find((d) => String(d.id) === String(dpaIdStr));
        const tahun = dpaObj?.tahun_anggaran || new Date().getFullYear();
        return (
            budgetMap[`${subIdStr}|${tahun}|${jenisVal}`] ||
            budgetMap[`${subIdStr}|LATEST|${jenisVal}`] ||
            null
        );
    };

    const activeBudgetInfo = useMemo(
        () => getBudgetInfo(subKegiatanId, dpaId, jenis),
        [subKegiatanId, dpaId, jenis, budgetMap, dpas]
    );

    const numericInputJumlah = Number(jumlah) || 0;
    const isOverBudget =
        activeBudgetInfo !== null &&
        numericInputJumlah > activeBudgetInfo.sisa_anggaran;

    // Filter State
    const [searchQuery, setSearchQuery] = useState('');
    const [filterJenis, setFilterJenis] = useState('ALL');

    const filteredRecords = useMemo(() => {
        const q = searchQuery.trim().toLowerCase();
        return records.filter((rec) => {
            if (filterJenis !== 'ALL' && rec.jenis !== filterJenis) {
                return false;
            }
            if (!q) return true;
            return (
                rec.jenis_label.toLowerCase().includes(q) ||
                rec.kode_rekening.toLowerCase().includes(q) ||
                rec.uraian.toLowerCase().includes(q) ||
                (rec.sub_kegiatan?.sub_kegiatan || '')
                    .toLowerCase()
                    .includes(q) ||
                (rec.sub_kegiatan?.kode_sub_kegiatan || '')
                    .toLowerCase()
                    .includes(q) ||
                (rec.dpa?.nomor_dpa || '').toLowerCase().includes(q)
            );
        });
    }, [records, searchQuery, filterJenis]);

    // Edit Modal State
    const [editModalOpen, setEditModalOpen] = useState(false);
    const [editingItem, setEditingItem] = useState<CetakMaminRecord | null>(
        null
    );
    const [eSubKegiatanId, setESubKegiatanId] = useState('');
    const [eDpaId, setEDpaId] = useState('');
    const [eKepalaDinasId, setEKepalaDinasId] = useState('');
    const [eJenis, setEJenis] = useState('cetak');
    const [eJumlah, setEJumlah] = useState('');
    const [isSavingEdit, setIsSavingEdit] = useState(false);

    const editJenisMeta = useMemo(
        () => jenisOptions.find((o) => o.value === eJenis) || jenisOptions[0],
        [jenisOptions, eJenis]
    );

    const editBudgetInfo = useMemo(() => {
        const base = getBudgetInfo(eSubKegiatanId, eDpaId, eJenis);
        if (!base || !editingItem) return base;
        const sameSub = String(editingItem.sub_kegiatan_id || '') === String(eSubKegiatanId);
        const sameJenis = editingItem.jenis === eJenis;
        if (sameSub && sameJenis) {
            return {
                ...base,
                terpakai_sptjb: Math.max(0, base.terpakai_sptjb - editingItem.jumlah),
                total_terpakai: Math.max(0, base.total_terpakai - editingItem.jumlah),
                sisa_anggaran: base.sisa_anggaran + editingItem.jumlah,
            };
        }
        return base;
    }, [eSubKegiatanId, eDpaId, eJenis, editingItem, budgetMap, dpas]);

    const isEditOverBudget =
        editBudgetInfo !== null &&
        (Number(eJumlah) || 0) > editBudgetInfo.sisa_anggaran;

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        if (!subKegiatanId) {
            toast.error('Silakan pilih Sub Kegiatan terlebih dahulu.');
            return;
        }
        if (!dpaId) {
            toast.error('Silakan pilih Nomor DPA terlebih dahulu.');
            return;
        }
        const numericJumlah = Number(jumlah);
        if (!numericJumlah || numericJumlah <= 0) {
            toast.error('Jumlah (Rp) wajib diisi angka lebih dari 0.');
            return;
        }
        if (
            activeBudgetInfo !== null &&
            numericJumlah > activeBudgetInfo.sisa_anggaran
        ) {
            toast.error(
                `Jumlah yang diinput melebihi batas sisa anggaran (${formatRupiah(Math.max(0, activeBudgetInfo.sisa_anggaran))}). Data tidak dapat disimpan.`
            );
            return;
        }

        setIsSubmitting(true);
        router.post(
            '/cetak-mamin',
            {
                sub_kegiatan_id: Number(subKegiatanId),
                dpa_id: Number(dpaId),
                kepala_dinas_id: kepalaDinasId ? Number(kepalaDinasId) : null,
                jenis,
                jumlah: numericJumlah,
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    toast.success('Data SPTJB Cetak dan Mamin berhasil disimpan.');
                    setJumlah('');
                },
                onError: (errors) => {
                    const first = Object.values(errors)[0];
                    toast.error(
                        typeof first === 'string'
                            ? first
                            : 'Gagal menyimpan data Cetak dan Mamin.'
                    );
                },
                onFinish: () => setIsSubmitting(false),
            }
        );
    };

    const handleOpenEdit = (item: CetakMaminRecord) => {
        setEditingItem(item);
        setESubKegiatanId(
            item.sub_kegiatan_id ? String(item.sub_kegiatan_id) : ''
        );
        setEDpaId(item.dpa_id ? String(item.dpa_id) : defaultActiveDpaId);
        setEKepalaDinasId(
            item.kepala_dinas_id ? String(item.kepala_dinas_id) : defaultKadinId
        );
        setEJenis(item.jenis);
        setEJumlah(String(Math.round(item.jumlah)));
        setEditModalOpen(true);
    };

    const handleSaveEdit = (e: React.FormEvent) => {
        e.preventDefault();
        if (!editingItem) return;
        const numericJumlah = Number(eJumlah);
        if (!numericJumlah || numericJumlah <= 0) {
            toast.error('Jumlah (Rp) wajib diisi angka lebih dari 0.');
            return;
        }
        if (
            editBudgetInfo !== null &&
            numericJumlah > editBudgetInfo.sisa_anggaran
        ) {
            toast.error(
                `Jumlah yang diinput melebihi batas sisa anggaran (${formatRupiah(Math.max(0, editBudgetInfo.sisa_anggaran))}). Data tidak dapat disimpan.`
            );
            return;
        }

        setIsSavingEdit(true);
        router.put(
            `/cetak-mamin/${editingItem.id}`,
            {
                sub_kegiatan_id: Number(eSubKegiatanId),
                dpa_id: Number(eDpaId),
                kepala_dinas_id: eKepalaDinasId
                    ? Number(eKepalaDinasId)
                    : null,
                jenis: eJenis,
                jumlah: numericJumlah,
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    toast.success('Data SPTJB Cetak dan Mamin berhasil diperbarui.');
                    setEditModalOpen(false);
                    setEditingItem(null);
                },
                onError: (errors) => {
                    const first = Object.values(errors)[0];
                    toast.error(
                        typeof first === 'string'
                            ? first
                            : 'Gagal memperbarui data.'
                    );
                },
                onFinish: () => setIsSavingEdit(false),
            }
        );
    };

    const handleDelete = (item: CetakMaminRecord) => {
        if (
            !window.confirm(
                `Hapus data SPTJB ${item.jenis_label} (${formatRupiah(item.jumlah)})?`
            )
        ) {
            return;
        }

        router.delete(`/cetak-mamin/${item.id}`, {
            preserveScroll: true,
            onSuccess: () => {
                toast.success('Data Cetak dan Mamin berhasil dihapus.');
            },
        });
    };

    const openDocument = (url: string) => {
        window.open(url, '_blank', 'noopener,noreferrer');
    };

    return (
        <>
            <Head title="Cetak dan Mamin (SPTJB)" />

            <div className="mx-auto flex w-full max-w-[1440px] flex-col gap-5 p-4 md:p-6">
                {/* HEADER BANNER */}
                <div className="relative overflow-hidden rounded-2xl border border-teal-200/80 bg-gradient-to-r from-[#005555] via-[#006565] to-[#007a7a] p-5 text-white shadow-sm">
                    <div className="flex flex-wrap items-center justify-between gap-4">
                        <div className="flex items-start gap-3.5">
                            <div className="flex size-11 shrink-0 items-center justify-center rounded-xl bg-white/15 ring-1 ring-white/25 backdrop-blur-xs">
                                <Printer className="size-6 text-white" />
                            </div>
                            <div>
                                <div className="flex items-center gap-2">
                                    <h1 className="text-base font-extrabold tracking-tight sm:text-lg">
                                        Cetak dan Mamin (SPTJB)
                                    </h1>
                                    <Badge className="bg-white/20 text-[10px] font-bold text-white hover:bg-white/25">
                                        DKPP Indramayu
                                    </Badge>
                                </div>
                                <p className="mt-0.5 text-xs text-teal-100 md:text-sm">
                                    Pembuatan Surat Pernyataan Tanggung Jawab Belanja (SPTJB) untuk belanja Bahan Cetak, Mamin Biasa (Rapat), dan Mamin Lapangan.
                                </p>
                            </div>
                        </div>
                    </div>
                </div>

                {/* STAT CARDS */}
                <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    <Card className="border-sidebar-border/70 shadow-2xs">
                        <CardContent className="flex items-center justify-between p-4">
                            <div>
                                <p className="text-[11px] font-semibold text-neutral-500">
                                    Total Dokumen SPTJB
                                </p>
                                <p className="mt-1 text-2xl font-extrabold text-[#006565] dark:text-teal-300">
                                    {statistics.total_records}
                                </p>
                            </div>
                            <div className="flex size-10 items-center justify-center rounded-xl bg-teal-50 text-[#006565] dark:bg-teal-950/50 dark:text-teal-300">
                                <FileText className="size-5" />
                            </div>
                        </CardContent>
                    </Card>

                    <Card className="border-sidebar-border/70 shadow-2xs">
                        <CardContent className="flex items-center justify-between p-4">
                            <div>
                                <p className="text-[11px] font-semibold text-neutral-500">
                                    Total Bahan Cetak
                                </p>
                                <p className="mt-1 text-lg font-extrabold text-sky-700 dark:text-sky-300">
                                    {formatRupiah(statistics.total_cetak)}
                                </p>
                            </div>
                            <div className="flex size-10 items-center justify-center rounded-xl bg-sky-50 text-sky-700 dark:bg-sky-950/50 dark:text-sky-300">
                                <Printer className="size-5" />
                            </div>
                        </CardContent>
                    </Card>

                    <Card className="border-sidebar-border/70 shadow-2xs">
                        <CardContent className="flex items-center justify-between p-4">
                            <div>
                                <p className="text-[11px] font-semibold text-neutral-500">
                                    Total Mamin (Biasa &amp; Lapangan)
                                </p>
                                <p className="mt-1 text-lg font-extrabold text-emerald-700 dark:text-emerald-300">
                                    {formatRupiah(statistics.total_mamin)}
                                </p>
                            </div>
                            <div className="flex size-10 items-center justify-center rounded-xl bg-emerald-50 text-emerald-700 dark:bg-emerald-950/50 dark:text-emerald-300">
                                <Utensils className="size-5" />
                            </div>
                        </CardContent>
                    </Card>

                    <Card className="border-sidebar-border/70 shadow-2xs">
                        <CardContent className="flex items-center justify-between p-4">
                            <div>
                                <p className="text-[11px] font-semibold text-neutral-500">
                                    Total Keseluruhan
                                </p>
                                <p className="mt-1 text-lg font-extrabold text-neutral-900 dark:text-neutral-100">
                                    {formatRupiah(statistics.total_jumlah)}
                                </p>
                            </div>
                            <div className="flex size-10 items-center justify-center rounded-xl bg-neutral-100 text-neutral-700 dark:bg-neutral-800 dark:text-neutral-300">
                                <Wallet className="size-5" />
                            </div>
                        </CardContent>
                    </Card>
                </div>

                {/* FORM INPUT CETAK DAN MAMIN */}
                <Card className="border-teal-200/80 shadow-xs dark:border-teal-900">
                    <CardHeader className="border-b border-teal-100 bg-teal-50/50 py-3.5 dark:border-teal-900/60 dark:bg-teal-950/30">
                        <CardTitle className="flex items-center gap-2 text-sm font-extrabold text-[#006565] sm:text-sm dark:text-teal-300">
                            <Plus className="size-4" />
                            Form Input SPTJB Cetak dan Mamin
                        </CardTitle>
                    </CardHeader>
                    <CardContent className="p-5">
                        <form onSubmit={handleSubmit} className="space-y-5">
                            <div className="grid grid-cols-1 gap-4 md:grid-cols-12">
                                <div className="min-w-0 space-y-1.5 md:col-span-6">
                                    <Label className="text-xs font-extrabold text-[#006565] dark:text-teal-300">
                                        1. Pilih Sub Kegiatan (Anggaran Dibuka) *
                                    </Label>
                                    <Select
                                        value={subKegiatanId}
                                        onValueChange={setSubKegiatanId}
                                    >
                                        <SelectTrigger className="h-10 w-full min-w-0 overflow-hidden border-teal-300 bg-white text-xs font-semibold [&>span]:truncate dark:bg-neutral-900">
                                            <SelectValue placeholder="-- Pilih Sub Kegiatan --" />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {visibleSubKegiatans.map((sk) => (
                                                <SelectItem
                                                    key={`${sk.id}-${sk.tahun_anggaran || 'x'}`}
                                                    value={String(sk.id)}
                                                >
                                                    [{sk.kode_sub_kegiatan}]{' '}
                                                    {sk.sub_kegiatan}
                                                    {sk.jenis_anggaran
                                                        ? ` (${sk.jenis_anggaran === 'perubahan' ? 'Perubahan' : 'Murni'} ${sk.tahun_anggaran || ''})`
                                                        : ''}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                </div>

                                <div className="min-w-0 space-y-1.5 md:col-span-3">
                                    <Label className="text-xs font-extrabold text-[#006565] dark:text-teal-300">
                                        2. Pilih Nomor DPA *
                                    </Label>
                                    <Select
                                        value={dpaId}
                                        onValueChange={setDpaId}
                                    >
                                        <SelectTrigger className="h-10 w-full min-w-0 overflow-hidden border-teal-300 bg-white text-xs font-semibold [&>span]:truncate dark:bg-neutral-900">
                                            <SelectValue placeholder="-- Pilih Nomor DPA --" />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {dpas
                                                .filter((d) => d.is_active)
                                                .map((d) => (
                                                    <SelectItem
                                                        key={d.id}
                                                        value={String(d.id)}
                                                    >
                                                        {d.nomor_dpa} (TA{' '}
                                                        {d.tahun_anggaran})
                                                    </SelectItem>
                                                ))}
                                        </SelectContent>
                                    </Select>
                                </div>

                                <div className="min-w-0 space-y-1.5 md:col-span-3">
                                    <Label className="text-xs font-bold text-neutral-700 dark:text-neutral-300">
                                        Pengguna Anggaran
                                    </Label>
                                    <Select
                                        value={kepalaDinasId}
                                        onValueChange={setKepalaDinasId}
                                    >
                                        <SelectTrigger className="h-10 w-full min-w-0 overflow-hidden bg-white text-xs [&>span]:truncate dark:bg-neutral-900">
                                            <SelectValue placeholder="-- Pilih Kepala Dinas --" />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {kepalaDinasList.map((k) => (
                                                <SelectItem
                                                    key={k.id}
                                                    value={String(k.id)}
                                                >
                                                    {k.nama}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                </div>
                            </div>

                            {/* INFO TOTAL & SISA ANGGARAN SUB KEGIATAN (MURNI / PERUBAHAN YANG SEDANG DIBUKA) */}
                            {selectedSubKegiatanObj &&
                                selectedSubKegiatanObj.total_anggaran !==
                                    null &&
                                selectedSubKegiatanObj.total_anggaran !==
                                    undefined && (
                                    <div className="rounded-xl border border-teal-200/80 bg-teal-50/40 p-3.5 text-xs dark:border-teal-900 dark:bg-teal-950/20">
                                        <div className="flex flex-wrap items-center justify-between gap-2">
                                            <div className="font-extrabold text-[#006565] dark:text-teal-300">
                                                Ringkasan Anggaran Sub Kegiatan (
                                                {selectedSubKegiatanObj.jenis_anggaran ===
                                                'perubahan'
                                                    ? 'Anggaran Perubahan'
                                                    : 'Anggaran Murni'}{' '}
                                                TA{' '}
                                                {
                                                    selectedSubKegiatanObj.tahun_anggaran
                                                }{' '}
                                                &bull; Dibuka)
                                            </div>
                                            <Badge
                                                variant="outline"
                                                className="border-teal-300 bg-white font-mono text-[10.5px] font-bold text-[#006565] dark:border-teal-800 dark:bg-neutral-900 dark:text-teal-300"
                                            >
                                                {
                                                    selectedSubKegiatanObj.kode_sub_kegiatan
                                                }
                                            </Badge>
                                        </div>
                                        <div className="mt-2.5 grid grid-cols-1 gap-2 sm:grid-cols-3">
                                            <div className="rounded-lg bg-white/90 px-3 py-2 dark:bg-neutral-900/70">
                                                <div className="text-[10px] font-bold text-neutral-400 uppercase">
                                                    Total Anggaran Sub Kegiatan
                                                </div>
                                                <div className="font-mono text-xs font-extrabold text-neutral-800 dark:text-neutral-100">
                                                    {formatRupiah(
                                                        selectedSubKegiatanObj.total_anggaran ||
                                                            0
                                                    )}
                                                </div>
                                            </div>
                                            <div className="rounded-lg bg-white/90 px-3 py-2 dark:bg-neutral-900/70">
                                                <div className="text-[10px] font-bold text-neutral-400 uppercase">
                                                    Total Realisasi Sub Kegiatan
                                                </div>
                                                <div className="font-mono text-xs font-extrabold text-amber-700 dark:text-amber-300">
                                                    {formatRupiah(
                                                        selectedSubKegiatanObj.total_terpakai ||
                                                            0
                                                    )}
                                                </div>
                                            </div>
                                            <div className="rounded-lg bg-white/90 px-3 py-2 dark:bg-neutral-900/70">
                                                <div className="text-[10px] font-bold text-neutral-400 uppercase">
                                                    Sisa Anggaran Sub Kegiatan
                                                </div>
                                                <div
                                                    className={`font-mono text-xs font-extrabold ${
                                                        (selectedSubKegiatanObj.sisa_anggaran ||
                                                            0) <= 0
                                                            ? 'text-rose-600 dark:text-rose-400'
                                                            : 'text-emerald-700 dark:text-emerald-400'
                                                    }`}
                                                >
                                                    {formatRupiah(
                                                        Math.max(
                                                            0,
                                                            selectedSubKegiatanObj.sisa_anggaran ||
                                                                0
                                                        )
                                                    )}
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                )}

                            {/* PILIHAN OPSI CETAK / MAMIN BIASA / MAMIN LAPANGAN */}
                            <div className="space-y-2">
                                <Label className="text-xs font-extrabold text-[#006565] dark:text-teal-300">
                                    3. Pilih Jenis Belanja *
                                </Label>
                                <div className="grid grid-cols-1 gap-3 md:grid-cols-3">
                                    {jenisOptions.map((opt) => {
                                        const isSelected = jenis === opt.value;
                                        const IconComp = getJenisIcon(
                                            opt.value
                                        );
                                        const cardBudget = getBudgetInfo(
                                            subKegiatanId,
                                            dpaId,
                                            opt.value
                                        );
                                        return (
                                            <button
                                                key={opt.value}
                                                type="button"
                                                onClick={() =>
                                                    setJenis(opt.value)
                                                }
                                                className={`flex flex-col items-start gap-1.5 rounded-xl border p-3.5 text-left transition-all ${
                                                    isSelected
                                                        ? 'border-[#006565] bg-teal-50/70 ring-1 ring-[#006565] dark:border-teal-400 dark:bg-teal-950/40'
                                                        : 'border-neutral-200 bg-white hover:border-teal-300 hover:bg-neutral-50 dark:border-neutral-800 dark:bg-neutral-900'
                                                }`}
                                            >
                                                <div className="flex w-full items-center justify-between gap-2">
                                                    <div className="flex items-center gap-2">
                                                        <IconComp
                                                            className={`size-4 ${
                                                                isSelected
                                                                    ? 'text-[#006565] dark:text-teal-300'
                                                                    : 'text-neutral-500'
                                                            }`}
                                                        />
                                                        <span className="text-xs font-extrabold text-neutral-900 dark:text-neutral-100">
                                                            {opt.label}
                                                        </span>
                                                    </div>
                                                    {isSelected && (
                                                        <CheckCircle2 className="size-4 text-[#006565] dark:text-teal-300" />
                                                    )}
                                                </div>
                                                <div className="font-mono text-[11px] font-bold text-[#006565] dark:text-teal-300">
                                                    {opt.kode_rekening}
                                                </div>
                                                <p className="text-[11px] leading-snug text-neutral-600 dark:text-neutral-400">
                                                    {opt.uraian}
                                                </p>
                                                {subKegiatanId && cardBudget && (
                                                    <div className="mt-1 flex w-full items-center justify-between rounded-lg border border-teal-200/80 bg-white/90 px-2 py-1 text-[10.5px] dark:border-teal-900 dark:bg-neutral-950">
                                                        <span className="font-semibold text-neutral-500">
                                                            Sisa Anggaran:
                                                        </span>
                                                        <span
                                                            className={`font-mono font-extrabold ${
                                                                cardBudget.sisa_anggaran <=
                                                                0
                                                                    ? 'text-rose-600 dark:text-rose-400'
                                                                    : 'text-emerald-700 dark:text-emerald-400'
                                                            }`}
                                                        >
                                                            {formatRupiah(
                                                                Math.max(
                                                                    0,
                                                                    cardBudget.sisa_anggaran
                                                                )
                                                            )}
                                                        </span>
                                                    </div>
                                                )}
                                            </button>
                                        );
                                    })}
                                </div>
                            </div>

                            {/* INFO SISA ANGGARAN PADA KODE REKENING TERPILIH */}
                            {subKegiatanId && activeBudgetInfo && (
                                <div
                                    className={`rounded-xl border p-3.5 text-xs ${
                                        isOverBudget ||
                                        activeBudgetInfo.sisa_anggaran <= 0
                                            ? 'border-rose-300 bg-rose-50/80 dark:border-rose-900 dark:bg-rose-950/30'
                                            : 'border-emerald-200 bg-emerald-50/60 dark:border-emerald-900 dark:bg-emerald-950/20'
                                    }`}
                                >
                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                        <div className="font-extrabold text-neutral-800 dark:text-neutral-100">
                                            Informasi Pagu &amp; Sisa Anggaran (
                                            <span className="font-mono text-[#006565] dark:text-teal-300">
                                                {
                                                    activeBudgetInfo.kode_rekening_rka
                                                }
                                            </span>{' '}
                                            &bull;{' '}
                                            {activeBudgetInfo.jenis_anggaran ===
                                            'perubahan'
                                                ? 'Anggaran Perubahan'
                                                : 'Anggaran Murni'}{' '}
                                            TA {activeBudgetInfo.tahun_anggaran})
                                        </div>
                                        <Badge
                                            variant="outline"
                                            className={`font-mono text-[11px] font-extrabold ${
                                                isOverBudget ||
                                                activeBudgetInfo.sisa_anggaran <=
                                                    0
                                                    ? 'border-rose-300 bg-rose-100 text-rose-700 dark:border-rose-800 dark:bg-rose-950 dark:text-rose-300'
                                                    : 'border-emerald-300 bg-emerald-100 text-emerald-800 dark:border-emerald-800 dark:bg-emerald-950 dark:text-emerald-300'
                                            }`}
                                        >
                                            Sisa:{' '}
                                            {formatRupiah(
                                                Math.max(
                                                    0,
                                                    activeBudgetInfo.sisa_anggaran
                                                )
                                            )}
                                        </Badge>
                                    </div>

                                    <div className="mt-2.5 grid grid-cols-1 gap-2 sm:grid-cols-3">
                                        <div className="rounded-lg bg-white/80 px-3 py-2 dark:bg-neutral-900/70">
                                            <div className="text-[10px] font-bold text-neutral-400 uppercase">
                                                Pagu Anggaran
                                            </div>
                                            <div className="font-mono text-xs font-extrabold text-neutral-800 dark:text-neutral-100">
                                                {formatRupiah(
                                                    activeBudgetInfo.pagu
                                                )}
                                            </div>
                                        </div>
                                        <div className="rounded-lg bg-white/80 px-3 py-2 dark:bg-neutral-900/70">
                                            <div className="text-[10px] font-bold text-neutral-400 uppercase">
                                                Sudah Terpakai
                                            </div>
                                            <div className="font-mono text-xs font-extrabold text-amber-700 dark:text-amber-300">
                                                {formatRupiah(
                                                    activeBudgetInfo.total_terpakai
                                                )}
                                            </div>
                                            {(activeBudgetInfo.realisasi_rka >
                                                0 ||
                                                activeBudgetInfo.terpakai_sptjb >
                                                    0) && (
                                                <div className="text-[10px] text-neutral-500">
                                                    RKA:{' '}
                                                    {formatRupiah(
                                                        activeBudgetInfo.realisasi_rka
                                                    )}{' '}
                                                    &bull; SPTJB:{' '}
                                                    {formatRupiah(
                                                        activeBudgetInfo.terpakai_sptjb
                                                    )}
                                                </div>
                                            )}
                                        </div>
                                        <div className="rounded-lg bg-white/80 px-3 py-2 dark:bg-neutral-900/70">
                                            <div className="text-[10px] font-bold text-neutral-400 uppercase">
                                                Sisa Anggaran Tersedia
                                            </div>
                                            <div
                                                className={`font-mono text-xs font-extrabold ${
                                                    isOverBudget ||
                                                    activeBudgetInfo.sisa_anggaran <=
                                                        0
                                                        ? 'text-rose-600 dark:text-rose-400'
                                                        : 'text-emerald-700 dark:text-emerald-400'
                                                }`}
                                            >
                                                {formatRupiah(
                                                    Math.max(
                                                        0,
                                                        activeBudgetInfo.sisa_anggaran
                                                    )
                                                )}
                                            </div>
                                            {numericInputJumlah > 0 &&
                                                !isOverBudget && (
                                                    <div className="text-[10px] text-neutral-500">
                                                        Sisa setelah simpan:{' '}
                                                        <strong className="font-mono text-emerald-700 dark:text-emerald-400">
                                                            {formatRupiah(
                                                                activeBudgetInfo.sisa_anggaran -
                                                                    numericInputJumlah
                                                            )}
                                                        </strong>
                                                    </div>
                                                )}
                                        </div>
                                    </div>

                                    {isOverBudget && (
                                        <div className="mt-2.5 flex items-start gap-2 rounded-lg border border-rose-300 bg-rose-100/90 px-3 py-2 text-xs font-bold text-rose-800 dark:border-rose-800 dark:bg-rose-950/70 dark:text-rose-200">
                                            <AlertTriangle className="mt-0.5 size-4 shrink-0" />
                                            <span>
                                                Peringatan: Jumlah yang diinput (
                                                {formatRupiah(
                                                    numericInputJumlah
                                                )}
                                                ) melebihi batas sisa pagu
                                                anggaran (
                                                {formatRupiah(
                                                    Math.max(
                                                        0,
                                                        activeBudgetInfo.sisa_anggaran
                                                    )
                                                )}
                                                ). Data tidak bisa disimpan!
                                            </span>
                                        </div>
                                    )}
                                </div>
                            )}

                            {/* JUMLAH & SIMPAN */}
                            <div className="grid grid-cols-1 items-end gap-4 md:grid-cols-12">
                                <div className="space-y-1.5 md:col-span-5">
                                    <Label className="text-xs font-extrabold text-[#006565] dark:text-teal-300">
                                        4. Jumlah (Rp) *
                                    </Label>
                                    <Input
                                        type="number"
                                        min={1}
                                        step="1"
                                        value={jumlah}
                                        onChange={(e) =>
                                            setJumlah(e.target.value)
                                        }
                                        placeholder="Contoh: 1500000"
                                        className={`h-10 bg-white font-mono text-sm font-bold dark:bg-neutral-900 ${
                                            isOverBudget
                                                ? 'border-rose-500 text-rose-700 focus-visible:ring-rose-500'
                                                : 'border-teal-300'
                                        }`}
                                        required
                                    />
                                    {numericInputJumlah > 0 && (
                                        <p
                                            className={`text-[11px] font-semibold ${
                                                isOverBudget
                                                    ? 'text-rose-600 dark:text-rose-400'
                                                    : 'text-emerald-700 dark:text-emerald-400'
                                            }`}
                                        >
                                            Nominal:{' '}
                                            {formatRupiah(numericInputJumlah)}
                                            {isOverBudget &&
                                                ' (Melebihi batas sisa pagu!)'}
                                        </p>
                                    )}
                                </div>

                                <div className="rounded-xl border border-teal-200/80 bg-teal-50/40 px-3.5 py-2.5 text-xs md:col-span-5 dark:border-teal-900 dark:bg-teal-950/20">
                                    <div className="text-[10px] font-bold tracking-wider text-neutral-500 uppercase">
                                        Preview Rekening &amp; Uraian di SPTJB
                                    </div>
                                    <div className="mt-0.5 font-mono text-xs font-extrabold text-[#006565] dark:text-teal-300">
                                        {selectedJenisMeta?.kode_rekening}
                                    </div>
                                    <div className="text-[11px] font-medium text-neutral-700 dark:text-neutral-300">
                                        {selectedJenisMeta?.uraian}
                                    </div>
                                </div>

                                <div className="flex justify-end md:col-span-2">
                                    <Button
                                        type="submit"
                                        disabled={isSubmitting || isOverBudget}
                                        className="h-10 w-full gap-1.5 bg-[#006565] font-bold text-white shadow-xs hover:bg-[#005050] disabled:opacity-50"
                                    >
                                        <Plus className="size-4" />
                                        {isSubmitting
                                            ? 'Menyimpan...'
                                            : 'Simpan'}
                                    </Button>
                                </div>
                            </div>
                        </form>
                    </CardContent>
                </Card>

                {/* DAFTAR DATA TERSIMPAN */}
                <Card className="border-sidebar-border/70 shadow-xs">
                    <CardHeader className="border-b border-neutral-100 pb-4 dark:border-neutral-800">
                        <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                            <div>
                                <CardTitle className="text-sm font-extrabold sm:text-base">
                                    Daftar SPTJB Cetak dan Mamin Tersimpan
                                </CardTitle>
                                <p className="text-xs text-neutral-500">
                                    Klik Preview / Download PDF atau Word untuk mencetak formulir SPTJB.
                                </p>
                            </div>
                            <div className="flex flex-wrap items-center gap-2">
                                <div className="relative w-full sm:w-56">
                                    <Search className="pointer-events-none absolute top-1/2 left-2.5 size-3.5 -translate-y-1/2 text-neutral-400" />
                                    <Input
                                        value={searchQuery}
                                        onChange={(e) =>
                                            setSearchQuery(e.target.value)
                                        }
                                        placeholder="Cari sub kegiatan, DPA..."
                                        className="h-9 pl-8 text-xs"
                                    />
                                </div>
                                <Select
                                    value={filterJenis}
                                    onValueChange={setFilterJenis}
                                >
                                    <SelectTrigger className="h-9 w-40 text-xs">
                                        <SelectValue placeholder="Semua Jenis" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="ALL">
                                            Semua Jenis
                                        </SelectItem>
                                        {jenisOptions.map((opt) => (
                                            <SelectItem
                                                key={opt.value}
                                                value={opt.value}
                                            >
                                                {opt.label}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>
                        </div>
                    </CardHeader>
                    <CardContent className="p-0">
                        <div className="overflow-x-auto">
                            <table className="w-full border-collapse text-left text-xs">
                                <thead>
                                    <tr className="border-b border-neutral-200 bg-neutral-50/80 text-[11px] font-bold tracking-wider text-neutral-500 uppercase dark:border-neutral-800 dark:bg-neutral-900/50">
                                        <th className="w-12 px-4 py-3 text-center">
                                            No
                                        </th>
                                        <th className="px-4 py-3">
                                            Jenis &amp; Kode Rekening
                                        </th>
                                        <th className="px-4 py-3">
                                            Sub Kegiatan &amp; Nomor DPA
                                        </th>
                                        <th className="px-4 py-3">Uraian</th>
                                        <th className="px-4 py-3 text-right">
                                            Jumlah (Rp)
                                        </th>
                                        <th className="px-4 py-3 text-right">
                                            Aksi &amp; Cetak SPTJB
                                        </th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-neutral-100 dark:divide-neutral-800">
                                    {filteredRecords.length === 0 ? (
                                        <tr>
                                            <td
                                                colSpan={6}
                                                className="px-4 py-10 text-center text-neutral-400"
                                            >
                                                Belum ada data SPTJB Cetak dan Mamin tersimpan.
                                            </td>
                                        </tr>
                                    ) : (
                                        filteredRecords.map((rec, idx) => (
                                            <tr
                                                key={rec.id}
                                                className="hover:bg-neutral-50/70 dark:hover:bg-neutral-900/40"
                                            >
                                                <td className="px-4 py-3 text-center font-semibold text-neutral-400">
                                                    {idx + 1}
                                                </td>
                                                <td className="px-4 py-3">
                                                    <Badge
                                                        variant="outline"
                                                        className={`font-bold ${getJenisBadgeClass(rec.jenis)}`}
                                                    >
                                                        {rec.jenis_label}
                                                    </Badge>
                                                    <div className="mt-1 font-mono text-[11px] font-bold text-[#006565] dark:text-teal-300">
                                                        {rec.kode_rekening}
                                                    </div>
                                                    <div className="text-[10px] text-neutral-400">
                                                        {rec.created_at_formatted}
                                                    </div>
                                                </td>
                                                <td className="max-w-[280px] px-4 py-3">
                                                    <div className="font-bold text-neutral-800 dark:text-neutral-200">
                                                        {rec.sub_kegiatan
                                                            ?.sub_kegiatan ||
                                                            '-'}
                                                    </div>
                                                    <div className="mt-0.5 font-mono text-[10px] text-neutral-500">
                                                        {rec.sub_kegiatan
                                                            ?.kode_sub_kegiatan ||
                                                            '-'}{' '}
                                                        &bull; DPA:{' '}
                                                        {rec.dpa?.nomor_dpa ||
                                                            '-'}
                                                    </div>
                                                </td>
                                                <td className="max-w-[240px] px-4 py-3 text-neutral-700 dark:text-neutral-300">
                                                    {rec.uraian}
                                                </td>
                                                <td className="px-4 py-3 text-right font-mono font-extrabold text-neutral-900 dark:text-neutral-100">
                                                    {formatRupiah(rec.jumlah)}
                                                </td>
                                                <td className="px-4 py-3 text-right">
                                                    <div className="inline-flex flex-wrap items-center justify-end gap-1.5">
                                                        <Button
                                                            size="sm"
                                                            variant="outline"
                                                            onClick={() =>
                                                                openDocument(
                                                                    `/cetak-mamin/${rec.id}/sptjb-pdf`
                                                                )
                                                            }
                                                            className="h-7 gap-1 border-teal-300 bg-teal-50/70 px-2 text-[11px] font-bold text-[#006565] hover:bg-teal-100"
                                                            title="Preview PDF SPTJB"
                                                        >
                                                            <Eye className="size-3.5" />
                                                            PDF
                                                        </Button>
                                                        <Button
                                                            size="sm"
                                                            variant="outline"
                                                            onClick={() =>
                                                                openDocument(
                                                                    `/cetak-mamin/${rec.id}/sptjb-pdf?download=1`
                                                                )
                                                            }
                                                            className="h-7 gap-1 px-2 text-[11px] font-semibold"
                                                            title="Download PDF SPTJB"
                                                        >
                                                            <Download className="size-3.5" />
                                                        </Button>
                                                        <Button
                                                            size="sm"
                                                            variant="outline"
                                                            onClick={() =>
                                                                openDocument(
                                                                    `/cetak-mamin/${rec.id}/sptjb-pdf?format=word`
                                                                )
                                                            }
                                                            className="h-7 gap-1 border-blue-200 bg-blue-50/70 px-2 text-[11px] font-bold text-blue-700 hover:bg-blue-100"
                                                            title="Download Word SPTJB"
                                                        >
                                                            Word
                                                        </Button>
                                                        <Button
                                                            size="sm"
                                                            variant="outline"
                                                            onClick={() =>
                                                                handleOpenEdit(
                                                                    rec
                                                                )
                                                            }
                                                            className="h-7 px-2 text-xs"
                                                            title="Edit"
                                                        >
                                                            <Edit3 className="size-3.5" />
                                                        </Button>
                                                        <Button
                                                            size="sm"
                                                            variant="outline"
                                                            onClick={() =>
                                                                handleDelete(
                                                                    rec
                                                                )
                                                            }
                                                            className="h-7 px-2 text-xs text-rose-600 hover:bg-rose-50"
                                                            title="Hapus"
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
            </div>

            {/* DIALOG EDIT */}
            <Dialog open={editModalOpen} onOpenChange={setEditModalOpen}>
                <DialogContent className="sm:max-w-lg">
                    <DialogHeader>
                        <DialogTitle className="flex items-center gap-2 text-[#006565]">
                            <Edit3 className="size-4" />
                            Edit Data SPTJB Cetak dan Mamin
                        </DialogTitle>
                        <DialogDescription>
                            Perbarui Sub Kegiatan, Nomor DPA, jenis belanja, atau jumlah nominal.
                        </DialogDescription>
                    </DialogHeader>

                    <form onSubmit={handleSaveEdit} className="space-y-4">
                        <div className="space-y-1.5">
                            <Label className="text-xs font-bold">
                                Sub Kegiatan *
                            </Label>
                            <Select
                                value={eSubKegiatanId}
                                onValueChange={setESubKegiatanId}
                            >
                                <SelectTrigger className="h-9 w-full min-w-0 overflow-hidden text-xs [&>span]:truncate">
                                    <SelectValue placeholder="Pilih Sub Kegiatan" />
                                </SelectTrigger>
                                <SelectContent>
                                    {(allSubKegiatans || subKegiatans).map((sk) => (
                                        <SelectItem
                                            key={sk.id}
                                            value={String(sk.id)}
                                        >
                                            [{sk.kode_sub_kegiatan}]{' '}
                                            {sk.sub_kegiatan}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>

                        <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                            <div className="space-y-1.5">
                                <Label className="text-xs font-bold">
                                    Nomor DPA *
                                </Label>
                                <Select
                                    value={eDpaId}
                                    onValueChange={setEDpaId}
                                >
                                    <SelectTrigger className="h-9 w-full min-w-0 overflow-hidden text-xs [&>span]:truncate">
                                        <SelectValue placeholder="Pilih Nomor DPA" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {dpas.map((d) => (
                                            <SelectItem
                                                key={d.id}
                                                value={String(d.id)}
                                            >
                                                {d.nomor_dpa} (TA{' '}
                                                {d.tahun_anggaran})
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>

                            <div className="space-y-1.5">
                                <Label className="text-xs font-bold">
                                    Pengguna Anggaran
                                </Label>
                                <Select
                                    value={eKepalaDinasId}
                                    onValueChange={setEKepalaDinasId}
                                >
                                    <SelectTrigger className="h-9 w-full min-w-0 overflow-hidden text-xs [&>span]:truncate">
                                        <SelectValue placeholder="Pilih Kepala Dinas" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {kepalaDinasList.map((k) => (
                                            <SelectItem
                                                key={k.id}
                                                value={String(k.id)}
                                            >
                                                {k.nama}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>
                        </div>

                        <div className="space-y-1.5">
                            <Label className="text-xs font-bold">
                                Jenis Belanja *
                            </Label>
                            <Select value={eJenis} onValueChange={setEJenis}>
                                <SelectTrigger className="h-9 text-xs">
                                    <SelectValue placeholder="Pilih Jenis" />
                                </SelectTrigger>
                                <SelectContent>
                                    {jenisOptions.map((opt) => (
                                        <SelectItem
                                            key={opt.value}
                                            value={opt.value}
                                        >
                                            {opt.label} ({opt.kode_rekening})
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            {editJenisMeta && (
                                <p className="text-[11px] text-neutral-500">
                                    Uraian: <strong>{editJenisMeta.uraian}</strong>
                                </p>
                            )}
                        </div>

                        <div className="space-y-1.5">
                            <Label className="text-xs font-bold">
                                Jumlah (Rp) *
                            </Label>
                            <Input
                                type="number"
                                min={1}
                                step="1"
                                value={eJumlah}
                                onChange={(e) => setEJumlah(e.target.value)}
                                className={`h-9 font-mono text-xs font-bold ${
                                    isEditOverBudget
                                        ? 'border-rose-500 text-rose-700'
                                        : ''
                                }`}
                                required
                            />
                            {editBudgetInfo && (
                                <p
                                    className={`text-[11px] font-semibold ${
                                        isEditOverBudget
                                            ? 'text-rose-600'
                                            : 'text-emerald-700'
                                    }`}
                                >
                                    Batas Sisa Anggaran:{' '}
                                    {formatRupiah(
                                        Math.max(
                                            0,
                                            editBudgetInfo.sisa_anggaran
                                        )
                                    )}
                                    {isEditOverBudget &&
                                        ' — Melebihi batas pagu, tidak bisa disimpan!'}
                                </p>
                            )}
                        </div>

                        <DialogFooter>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setEditModalOpen(false)}
                                className="text-xs"
                            >
                                Batal
                            </Button>
                            <Button
                                type="submit"
                                disabled={isSavingEdit || isEditOverBudget}
                                className="bg-[#006565] text-xs font-bold text-white hover:bg-[#005050] disabled:opacity-50"
                            >
                                {isSavingEdit
                                    ? 'Menyimpan...'
                                    : 'Simpan Perubahan'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </>
    );
}

CetakMaminIndex.layout = {
    breadcrumbs: [
        {
            title: 'Dashboard',
            href: dashboard(),
        },
        {
            title: 'Cetak dan Mamin',
            href: '/cetak-mamin',
        },
    ] satisfies BreadcrumbItem[],
};
