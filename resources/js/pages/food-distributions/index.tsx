import { Head, Link, router } from '@inertiajs/react';
import {
    ArrowDownLeft,
    ArrowUpRight,
    Edit3,
    ExternalLink,
    Globe2,
    MapPin,
    Navigation,
    Package,
    Plus,
    Search,
    Trash2,
    Truck,
} from 'lucide-react';
import React, { useMemo, useState } from 'react';
import { toast } from 'sonner';

import { AdminMiniHero } from '@/components/admin-mini-hero';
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

interface CommodityOption {
    id: number;
    name: string;
    unit: string;
    category: string | null;
}

interface RegionOption {
    id: number;
    code: string;
    province_name: string;
    name: string;
    latitude: number;
    longitude: number;
    is_origin_default: boolean;
}

interface DistributionRow {
    id: number;
    commodity_id: number;
    commodity_name: string;
    direction: 'out' | 'in';
    origin_region_id: number;
    origin_name: string;
    origin_province: string;
    origin_coords: [number, number] | null;
    destination_region_id: number;
    destination_name: string;
    destination_province: string;
    destination_coords: [number, number] | null;
    distribution_date: string | null;
    volume: number;
    unit: string;
    transport_mode: string | null;
    notes: string | null;
}

interface Props {
    commodities: CommodityOption[];
    regions: RegionOption[];
    defaultOriginId: number | null;
    distributions: DistributionRow[];
    filters: {
        commodity_id: number | null;
        direction: 'out' | 'in' | null;
        search: string;
    };
    statistics: {
        total_records: number;
        total_out_volume: number;
        total_in_volume: number;
        unique_destinations: number;
        total_regions: number;
    };
}

function RegionSearchSelect({
    label,
    regions,
    valueId,
    onChange,
}: {
    label: string;
    regions: RegionOption[];
    valueId: string;
    onChange: (id: string) => void;
}) {
    const [query, setQuery] = useState('');
    const selected = regions.find((r) => String(r.id) === valueId) ?? null;

    const filtered = useMemo(() => {
        const q = query.trim().toLowerCase();
        if (!q) {
            return regions.slice(0, 80);
        }

        return regions
            .filter(
                (r) =>
                    r.name.toLowerCase().includes(q) ||
                    r.province_name.toLowerCase().includes(q) ||
                    r.code.toLowerCase().includes(q),
            )
            .slice(0, 80);
    }, [regions, query]);

    return (
        <div className="space-y-1.5">
            <Label>{label}</Label>
            <Input
                placeholder="Ketik nama kab/kota atau provinsi (mis. Jakarta, Bekasi)..."
                value={query}
                onChange={(e) => setQuery(e.target.value)}
                className="h-8 text-xs"
            />
            <Select value={valueId} onValueChange={onChange}>
                <SelectTrigger>
                    <SelectValue placeholder="Pilih kab/kota..." />
                </SelectTrigger>
                <SelectContent className="max-h-64">
                    {selected &&
                        !filtered.some((r) => r.id === selected.id) && (
                            <SelectItem value={String(selected.id)}>
                                {selected.name} — {selected.province_name}
                            </SelectItem>
                        )}
                    {filtered.map((r) => (
                        <SelectItem key={r.id} value={String(r.id)}>
                            {r.name} — {r.province_name}
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>
            {selected && (
                <p className="flex items-center gap-1.5 text-[11px] text-emerald-700 dark:text-emerald-400">
                    <MapPin className="h-3 w-3" />
                    Koordinat otomatis: {selected.latitude.toFixed(4)},{' '}
                    {selected.longitude.toFixed(4)} ({selected.code})
                </p>
            )}
        </div>
    );
}

export default function FoodDistributionsIndex({
    commodities,
    regions,
    defaultOriginId,
    distributions,
    filters,
    statistics,
}: Props) {
    const [search, setSearch] = useState(filters.search ?? '');
    const [filterCommodity, setFilterCommodity] = useState<string>(
        filters.commodity_id ? String(filters.commodity_id) : 'all',
    );
    const [filterDirection, setFilterDirection] = useState<string>(
        filters.direction ?? 'all',
    );

    const [modalOpen, setModalOpen] = useState(false);
    const [editing, setEditing] = useState<DistributionRow | null>(null);
    const [saving, setSaving] = useState(false);

    const todayStr = new Date().toISOString().slice(0, 10);
    const defaultOriginStr = defaultOriginId
        ? String(defaultOriginId)
        : regions[0]
          ? String(regions[0].id)
          : '';

    const [form, setForm] = useState({
        commodity_id: commodities[0] ? String(commodities[0].id) : '',
        direction: 'out' as 'out' | 'in',
        origin_region_id: defaultOriginStr,
        destination_region_id: '',
        distribution_date: todayStr,
        volume: '',
        unit: 'Ton',
        transport_mode: 'Truk Box',
        notes: '',
    });

    const openCreate = () => {
        setEditing(null);
        setForm({
            commodity_id: commodities[0] ? String(commodities[0].id) : '',
            direction: 'out',
            origin_region_id: defaultOriginStr,
            destination_region_id: '',
            distribution_date: todayStr,
            volume: '',
            unit: 'Ton',
            transport_mode: 'Truk Box',
            notes: '',
        });
        setModalOpen(true);
    };

    const openEdit = (row: DistributionRow) => {
        setEditing(row);
        setForm({
            commodity_id: String(row.commodity_id),
            direction: row.direction,
            origin_region_id: String(row.origin_region_id),
            destination_region_id: String(row.destination_region_id),
            distribution_date: row.distribution_date ?? todayStr,
            volume: row.volume > 0 ? String(row.volume) : '',
            unit: row.unit,
            transport_mode: row.transport_mode ?? '',
            notes: row.notes ?? '',
        });
        setModalOpen(true);
    };

    const handleDirectionChange = (dir: 'out' | 'in') => {
        if (dir === 'out') {
            setForm((prev) => ({
                ...prev,
                direction: 'out',
                origin_region_id: defaultOriginStr,
                destination_region_id:
                    prev.destination_region_id === defaultOriginStr
                        ? ''
                        : prev.destination_region_id,
            }));
        } else {
            setForm((prev) => ({
                ...prev,
                direction: 'in',
                origin_region_id:
                    prev.origin_region_id === defaultOriginStr
                        ? ''
                        : prev.origin_region_id,
                destination_region_id: defaultOriginStr,
            }));
        }
    };

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        setSaving(true);

        const payload = {
            ...form,
            commodity_id: Number(form.commodity_id),
            origin_region_id: Number(form.origin_region_id),
            destination_region_id: Number(form.destination_region_id),
            volume: form.volume.trim() === '' ? null : Number(form.volume),
        };

        if (editing) {
            router.put(`/food-distributions/${editing.id}`, payload, {
                preserveScroll: true,
                onSuccess: () => {
                    toast.success('Data distribusi berhasil diperbarui.');
                    setModalOpen(false);
                },
                onError: (errs) => {
                    toast.error(
                        Object.values(errs)[0] ?? 'Gagal memperbarui data.',
                    );
                },
                onFinish: () => setSaving(false),
            });
        } else {
            router.post('/food-distributions', payload, {
                preserveScroll: true,
                onSuccess: () => {
                    toast.success('Data distribusi berhasil ditambahkan.');
                    setModalOpen(false);
                },
                onError: (errs) => {
                    toast.error(
                        Object.values(errs)[0] ?? 'Gagal menyimpan data.',
                    );
                },
                onFinish: () => setSaving(false),
            });
        }
    };

    const handleDelete = (row: DistributionRow) => {
        if (
            !confirm(
                `Hapus catatan distribusi ${row.commodity_name} (${row.origin_name} → ${row.destination_name})?`,
            )
        ) {
            return;
        }

        router.delete(`/food-distributions/${row.id}`, {
            preserveScroll: true,
            onSuccess: () => toast.success('Data distribusi dihapus.'),
        });
    };

    const applyFilters = (
        nextCommodity = filterCommodity,
        nextDirection = filterDirection,
        nextSearch = search,
    ) => {
        router.get(
            '/food-distributions',
            {
                commodity_id:
                    nextCommodity !== 'all' ? nextCommodity : undefined,
                direction: nextDirection !== 'all' ? nextDirection : undefined,
                search: nextSearch.trim() || undefined,
            },
            { preserveState: true, preserveScroll: true },
        );
    };

    return (
        <>
            <Head title="Kelola Distribusi Pangan" />

            <div className="space-y-6 p-4 md:p-6">
                {/* Header */}
                <AdminMiniHero
                    icon={<Navigation className="h-5 w-5" />}
                    title="Kelola Distribusi Pangan (Keluar & Masuk)"
                    subtitle="Pencatatan arus keluar/masuk komoditas harga konsumen antar kab/kota se-Indonesia dengan deteksi koordinat otomatis dari database."
                    actions={
                        <>
                            <Button
                                variant="outline"
                                asChild
                                className="h-9 gap-1.5 rounded-xl px-3.5 text-xs font-bold border-white/25 bg-white/10 text-white hover:bg-white/20 hover:text-white"
                            >
                                <Link href="/distribusi-pangan" target="_blank">
                                    <ExternalLink className="h-4 w-4" />
                                    Lihat Peta Publik
                                </Link>
                            </Button>
                            <Button
                                onClick={openCreate}
                                className="h-9 gap-1.5 rounded-xl px-4 bg-white text-[#006565] text-xs font-extrabold shadow-sm hover:bg-emerald-50 cursor-pointer sm:ml-auto"
                            >
                                <Plus className="h-4 w-4" />
                                Tambah Distribusi
                            </Button>
                        </>
                    }
                />

                {/* Summary Cards */}
                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <Card>
                        <CardContent className="flex items-center justify-between pt-6">
                            <div>
                                <p className="text-xs font-medium text-muted-foreground">
                                    Total Catatan Distribusi
                                </p>
                                <p className="mt-1 text-2xl font-bold">
                                    {statistics.total_records.toLocaleString(
                                        'id-ID',
                                    )}
                                </p>
                            </div>
                            <Package className="h-8 w-8 text-blue-600/80" />
                        </CardContent>
                    </Card>

                    <Card>
                        <CardContent className="flex items-center justify-between pt-6">
                            <div>
                                <p className="text-xs font-medium text-muted-foreground">
                                    Total Volume Keluar
                                </p>
                                <p className="mt-1 text-2xl font-bold text-emerald-600">
                                    {statistics.total_out_volume.toLocaleString(
                                        'id-ID',
                                    )}
                                </p>
                                <p className="text-xs text-muted-foreground">
                                    {statistics.unique_destinations} kab/kota
                                    tujuan
                                </p>
                            </div>
                            <ArrowUpRight className="h-8 w-8 text-emerald-600/80" />
                        </CardContent>
                    </Card>

                    <Card>
                        <CardContent className="flex items-center justify-between pt-6">
                            <div>
                                <p className="text-xs font-medium text-muted-foreground">
                                    Total Volume Masuk
                                </p>
                                <p className="mt-1 text-2xl font-bold text-amber-600">
                                    {statistics.total_in_volume.toLocaleString(
                                        'id-ID',
                                    )}
                                </p>
                            </div>
                            <ArrowDownLeft className="h-8 w-8 text-amber-600/80" />
                        </CardContent>
                    </Card>

                    <Card>
                        <CardContent className="flex items-center justify-between pt-6">
                            <div>
                                <p className="text-xs font-medium text-muted-foreground">
                                    Database Koordinat Kab/Kota
                                </p>
                                <p className="mt-1 text-2xl font-bold">
                                    {statistics.total_regions} Wilayah
                                </p>
                                <p className="text-xs text-muted-foreground">
                                    38 Provinsi Indonesia
                                </p>
                            </div>
                            <Globe2 className="h-8 w-8 text-violet-600/80" />
                        </CardContent>
                    </Card>
                </div>

                {/* Filter & Table */}
                <Card>
                    <CardHeader className="pb-3">
                        <div className="flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
                            <CardTitle className="text-base">
                                Daftar Pergerakan Komoditas Pangan
                            </CardTitle>

                            <div className="flex flex-wrap items-center gap-2">
                                <Select
                                    value={filterCommodity}
                                    onValueChange={(v) => {
                                        setFilterCommodity(v);
                                        applyFilters(v, filterDirection, search);
                                    }}
                                >
                                    <SelectTrigger className="w-[200px]">
                                        <SelectValue placeholder="Semua Komoditas" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">
                                            Semua Komoditas
                                        </SelectItem>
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
                                    value={filterDirection}
                                    onValueChange={(v) => {
                                        setFilterDirection(v);
                                        applyFilters(filterCommodity, v, search);
                                    }}
                                >
                                    <SelectTrigger className="w-[160px]">
                                        <SelectValue placeholder="Semua Arah" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">
                                            Semua Arah
                                        </SelectItem>
                                        <SelectItem value="out">
                                            Keluar Daerah
                                        </SelectItem>
                                        <SelectItem value="in">
                                            Masuk Daerah
                                        </SelectItem>
                                    </SelectContent>
                                </Select>

                                <form
                                    onSubmit={(e) => {
                                        e.preventDefault();
                                        applyFilters();
                                    }}
                                    className="relative flex items-center gap-1"
                                >
                                    <Search className="absolute left-2.5 h-4 w-4 text-muted-foreground" />
                                    <Input
                                        placeholder="Cari wilayah / komoditas..."
                                        value={search}
                                        onChange={(e) =>
                                            setSearch(e.target.value)
                                        }
                                        className="w-[200px] pl-8"
                                    />
                                    <Button type="submit" variant="secondary">
                                        Cari
                                    </Button>
                                </form>
                            </div>
                        </div>
                    </CardHeader>

                    <CardContent>
                        {distributions.length === 0 ? (
                            <div className="rounded-lg border border-dashed py-12 text-center">
                                <Truck className="mx-auto h-10 w-10 text-muted-foreground/50" />
                                <p className="mt-2 text-sm font-medium text-muted-foreground">
                                    Belum ada data distribusi pangan.
                                </p>
                                <p className="mt-1 text-xs text-muted-foreground">
                                    Klik <strong>Tambah Distribusi</strong>{' '}
                                    untuk mencatat pengiriman keluar/masuk
                                    komoditas.
                                </p>
                            </div>
                        ) : (
                            <div className="overflow-x-auto">
                                <table className="w-full border-collapse text-sm">
                                    <thead>
                                        <tr className="border-b bg-muted/50 text-left text-xs font-semibold uppercase">
                                            <th className="px-3 py-3">
                                                Tanggal
                                            </th>
                                            <th className="px-3 py-3">
                                                Komoditas
                                            </th>
                                            <th className="px-3 py-3">Arah</th>
                                            <th className="px-3 py-3">
                                                Asal (Koordinat)
                                            </th>
                                            <th className="px-3 py-3">
                                                Tujuan (Koordinat)
                                            </th>
                                            <th className="px-3 py-3 text-right">
                                                Volume
                                            </th>
                                            <th className="px-3 py-3">
                                                Angkutan
                                            </th>
                                            <th className="px-3 py-3 text-right">
                                                Aksi
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y">
                                        {distributions.map((row) => (
                                            <tr
                                                key={row.id}
                                                className="hover:bg-muted/30"
                                            >
                                                <td className="px-3 py-2.5 whitespace-nowrap">
                                                    {row.distribution_date}
                                                </td>
                                                <td className="px-3 py-2.5 font-medium">
                                                    {row.commodity_name}
                                                </td>
                                                <td className="px-3 py-2.5">
                                                    {row.direction === 'out' ? (
                                                        <Badge className="bg-emerald-100 text-emerald-800 hover:bg-emerald-100 dark:bg-emerald-950 dark:text-emerald-300">
                                                            <ArrowUpRight className="mr-1 h-3 w-3" />
                                                            Keluar
                                                        </Badge>
                                                    ) : (
                                                        <Badge className="bg-amber-100 text-amber-800 hover:bg-amber-100 dark:bg-amber-950 dark:text-amber-300">
                                                            <ArrowDownLeft className="mr-1 h-3 w-3" />
                                                            Masuk
                                                        </Badge>
                                                    )}
                                                </td>
                                                <td className="px-3 py-2.5">
                                                    <div className="font-medium">
                                                        {row.origin_name}
                                                    </div>
                                                    <div className="text-[11px] text-muted-foreground">
                                                        {row.origin_province}
                                                        {row.origin_coords &&
                                                            ` • ${row.origin_coords[0].toFixed(2)}, ${row.origin_coords[1].toFixed(2)}`}
                                                    </div>
                                                </td>
                                                <td className="px-3 py-2.5">
                                                    <div className="font-medium">
                                                        {row.destination_name}
                                                    </div>
                                                    <div className="text-[11px] text-muted-foreground">
                                                        {
                                                            row.destination_province
                                                        }
                                                        {row.destination_coords &&
                                                            ` • ${row.destination_coords[0].toFixed(2)}, ${row.destination_coords[1].toFixed(2)}`}
                                                    </div>
                                                </td>
                                                <td className="px-3 py-2.5 text-right font-semibold tabular-nums">
                                                    {row.volume > 0
                                                        ? `${row.volume.toLocaleString('id-ID')} ${row.unit}`
                                                        : '-'}
                                                </td>
                                                <td className="px-3 py-2.5 text-xs text-muted-foreground">
                                                    {row.transport_mode || '-'}
                                                </td>
                                                <td className="px-3 py-2.5 text-right whitespace-nowrap">
                                                    <Button
                                                        variant="ghost"
                                                        size="icon"
                                                        onClick={() =>
                                                            openEdit(row)
                                                        }
                                                    >
                                                        <Edit3 className="h-4 w-4" />
                                                    </Button>
                                                    <Button
                                                        variant="ghost"
                                                        size="icon"
                                                        onClick={() =>
                                                            handleDelete(row)
                                                        }
                                                        className="text-rose-600 hover:text-rose-700"
                                                    >
                                                        <Trash2 className="h-4 w-4" />
                                                    </Button>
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

            {/* Modal Tambah / Edit */}
            <Dialog open={modalOpen} onOpenChange={setModalOpen}>
                <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-xl">
                    <DialogHeader>
                        <DialogTitle>
                            {editing
                                ? 'Edit Data Distribusi Pangan'
                                : 'Tambah Data Distribusi Pangan'}
                        </DialogTitle>
                        <DialogDescription>
                            Pilih komoditas harga konsumen dan wilayah
                            asal/tujuan. Koordinat otomatis diambil dari
                            database wilayah.
                        </DialogDescription>
                    </DialogHeader>

                    <form onSubmit={handleSubmit} className="space-y-4">
                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <div className="space-y-1.5">
                                <Label>Komoditas Pangan</Label>
                                <Select
                                    value={form.commodity_id}
                                    onValueChange={(v) =>
                                        setForm((p) => ({
                                            ...p,
                                            commodity_id: v,
                                        }))
                                    }
                                >
                                    <SelectTrigger>
                                        <SelectValue placeholder="Pilih komoditas" />
                                    </SelectTrigger>
                                    <SelectContent className="max-h-64">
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

                            <div className="space-y-1.5">
                                <Label>Arah Distribusi</Label>
                                <Select
                                    value={form.direction}
                                    onValueChange={(v) =>
                                        handleDirectionChange(
                                            v as 'out' | 'in',
                                        )
                                    }
                                >
                                    <SelectTrigger>
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="out">
                                            Keluar (Dari Indramayu ke Daerah
                                            Lain)
                                        </SelectItem>
                                        <SelectItem value="in">
                                            Masuk (Dari Daerah Lain ke
                                            Indramayu)
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                            </div>
                        </div>

                        <RegionSearchSelect
                            label="Wilayah Asal"
                            regions={regions}
                            valueId={form.origin_region_id}
                            onChange={(v) =>
                                setForm((p) => ({
                                    ...p,
                                    origin_region_id: v,
                                }))
                            }
                        />

                        <RegionSearchSelect
                            label="Wilayah Tujuan"
                            regions={regions}
                            valueId={form.destination_region_id}
                            onChange={(v) =>
                                setForm((p) => ({
                                    ...p,
                                    destination_region_id: v,
                                }))
                            }
                        />

                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
                            <div className="space-y-1.5">
                                <Label>Tanggal Distribusi</Label>
                                <Input
                                    type="date"
                                    value={form.distribution_date}
                                    onChange={(e) =>
                                        setForm((p) => ({
                                            ...p,
                                            distribution_date: e.target.value,
                                        }))
                                    }
                                    required
                                />
                            </div>

                            <div className="space-y-1.5">
                                <Label>Volume (Opsional)</Label>
                                <Input
                                    type="number"
                                    step="0.01"
                                    min="0"
                                    placeholder="Kosongkan jika belum ada"
                                    value={form.volume}
                                    onChange={(e) =>
                                        setForm((p) => ({
                                            ...p,
                                            volume: e.target.value,
                                        }))
                                    }
                                />
                            </div>

                            <div className="space-y-1.5">
                                <Label>Satuan</Label>
                                <Select
                                    value={form.unit}
                                    onValueChange={(v) =>
                                        setForm((p) => ({ ...p, unit: v }))
                                    }
                                >
                                    <SelectTrigger>
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="Ton">Ton</SelectItem>
                                        <SelectItem value="Kg">Kg</SelectItem>
                                        <SelectItem value="Kwintal">
                                            Kwintal
                                        </SelectItem>
                                        <SelectItem value="Liter">
                                            Liter
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                            </div>
                        </div>

                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <div className="space-y-1.5">
                                <Label>Moda / Angkutan (Opsional)</Label>
                                <Input
                                    placeholder="Truk Box / Fuso / Pickup"
                                    value={form.transport_mode}
                                    onChange={(e) =>
                                        setForm((p) => ({
                                            ...p,
                                            transport_mode: e.target.value,
                                        }))
                                    }
                                />
                            </div>
                            <div className="space-y-1.5">
                                <Label>Catatan (Opsional)</Label>
                                <Input
                                    placeholder="Keterangan tambahan"
                                    value={form.notes}
                                    onChange={(e) =>
                                        setForm((p) => ({
                                            ...p,
                                            notes: e.target.value,
                                        }))
                                    }
                                />
                            </div>
                        </div>

                        <DialogFooter>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setModalOpen(false)}
                            >
                                Batal
                            </Button>
                            <Button
                                type="submit"
                                disabled={saving}
                                className="bg-emerald-600 text-white hover:bg-emerald-700"
                            >
                                {saving ? 'Menyimpan...' : 'Simpan Data'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </>
    );
}
