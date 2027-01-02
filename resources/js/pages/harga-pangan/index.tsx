import { Head, Link, router } from '@inertiajs/react';
import {
    AlertTriangle,
    ArrowDown,
    ArrowUp,
    Calendar,
    CheckCircle2,
    ChevronLeft,
    ChevronRight,
    Clock,
    Copy,
    Download,
    KeyRound,
    Loader2,
    Maximize2,
    Minimize2,
    Minus,
    Plus,
    RefreshCw,
    Save,
    Search,
    Send,
    Square,
    Table2,
    Trash2,
} from 'lucide-react';
import React, { useEffect, useMemo, useRef, useState } from 'react';
import { toast } from 'sonner';

import { AdminMiniHero } from '@/components/admin-mini-hero';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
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

interface KomoditasMaster {
    id: string;
    nama: string;
    satuan: string;
}

interface AvailableDateItem {
    date: string;
    total_rows: number;
    sent_rows: number;
}

interface TokenStatusInfo {
    has_token: boolean;
    token_masked: string | null;
    token_expires_at: string | null;
    token_is_expired: boolean;
}

interface EntryRecord {
    id: number | null;
    uid?: string;
    entry_date: string;
    sort_order: number;
    status_kirim: 'Belum' | 'Terkirim' | 'Gagal' | string;
    nama_usaha: string;
    location_name: string;
    location: string;
    responden_name: string;
    responden_phone: string;
    alasan_laporan: string;
    prices: Record<string, string>;
    last_http_status: number | null;
    last_response_message: string | null;
    last_sent_at: string | null;
}

interface EditableRow extends EntryRecord {
    uid: string;
    selected: boolean;
    isSendingRow?: boolean;
}

interface AutoCopySettingInfo {
    enabled: boolean;
    time: string;
    target: 'today' | 'tomorrow';
    last_date: string | null;
    last_at: string | null;
    last_summary: string | null;
}

interface HolidayStatusInfo {
    is_holiday: boolean;
    type: string | null;
    reason: string | null;
}

interface PageProps {
    selectedDate: string;
    previousDate: string | null;
    previousAverages?: Record<string, number | null>;
    availableDates: AvailableDateItem[];
    entries: EntryRecord[];
    masterKomoditas: KomoditasMaster[];
    tokenStatus: TokenStatusInfo;
    autoCopySetting?: AutoCopySettingInfo;
    holidayStatus?: HolidayStatusInfo;
}

function getXsrfToken(): string {
    const match = document.cookie
        .split('; ')
        .find((row) => row.startsWith('XSRF-TOKEN='));
    return match ? decodeURIComponent(match.split('=')[1] || '') : '';
}

function shiftDate(dateStr: string, days: number): string {
    const d = new Date(`${dateStr}T00:00:00`);
    d.setDate(d.getDate() + days);
    const y = d.getFullYear();
    const m = String(d.getMonth() + 1).padStart(2, '0');
    const day = String(d.getDate()).padStart(2, '0');
    return `${y}-${m}-${day}`;
}

function getWibTodayDate(): string {
    return new Intl.DateTimeFormat('en-CA', {
        timeZone: 'Asia/Jakarta',
    }).format(new Date());
}

function formatWibClock(d: Date): { dateLabel: string; timeLabel: string } {
    const dateLabel = new Intl.DateTimeFormat('id-ID', {
        timeZone: 'Asia/Jakarta',
        weekday: 'long',
        day: '2-digit',
        month: 'long',
        year: 'numeric',
    }).format(d);
    const timeLabel = new Intl.DateTimeFormat('id-ID', {
        timeZone: 'Asia/Jakarta',
        hour: '2-digit',
        minute: '2-digit',
        second: '2-digit',
        hour12: false,
    })
        .format(d)
        .replace(/\./g, ':');
    return { dateLabel, timeLabel };
}

const delay = (ms: number) => new Promise((resolve) => setTimeout(resolve, ms));

const BERAS_MEDIUM_ID = '28';
const BERAS_SPHP_ID = '109';
const BERAS_MEDIUM_NON_SPHP_ID = '165';

function computeBerasMedium(prices: Record<string, string>): string {
    const nonSphp = Number(prices[BERAS_MEDIUM_NON_SPHP_ID]) || 0;
    const sphp = Number(prices[BERAS_SPHP_ID]) || 0;
    if (nonSphp > 0 && sphp > 0) {
        return String(Math.round((nonSphp + sphp) / 2));
    }
    if (nonSphp > 0) {
        return String(Math.round(nonSphp));
    }
    if (sphp > 0) {
        return String(Math.round(sphp));
    }
    return '';
}

export default function HargaPanganIndex({
    selectedDate,
    previousDate,
    previousAverages = {},
    availableDates = [],
    entries: initialEntries = [],
    masterKomoditas = [],
    tokenStatus,
    autoCopySetting = {
        enabled: true,
        time: '05:30',
        target: 'tomorrow',
        last_date: null,
        last_at: null,
        last_summary: null,
    },
    holidayStatus = {
        is_holiday: false,
        type: null,
        reason: null,
    },
}: PageProps) {
    const isHolidayBlocked = Boolean(holidayStatus?.is_holiday);
    const toEditableRows = (list: EntryRecord[]): EditableRow[] =>
        list.map((e, idx) => ({
            ...e,
            uid: e.id ? `db-${e.id}` : `new-${Date.now()}-${idx}`,
            selected: e.status_kirim !== 'Terkirim',
            isSendingRow: false,
        }));

    const [rows, setRows] = useState<EditableRow[]>(() =>
        toEditableRows(initialEntries)
    );
    const [deletedIds, setDeletedIds] = useState<number[]>([]);
    const [hasUnsavedChanges, setHasUnsavedChanges] = useState(false);
    const [isSaving, setIsSaving] = useState(false);

    // Live clock WIB
    const [nowClock, setNowClock] = useState<Date>(() => new Date());
    useEffect(() => {
        const timer = window.setInterval(() => {
            setNowClock(new Date());
        }, 1000);
        return () => window.clearInterval(timer);
    }, []);
    const wibClock = useMemo(() => formatWibClock(nowClock), [nowClock]);

    // Search & filter di dalam tabel
    const [searchQuery, setSearchQuery] = useState('');
    const [statusFilter, setStatusFilter] = useState<string>('ALL');
    const [isTableFullscreen, setIsTableFullscreen] = useState(false);

    // Jadwal Auto Salin Harian
    const [autoCopyModalOpen, setAutoCopyModalOpen] = useState(false);
    const [autoCopyEnabled, setAutoCopyEnabled] = useState<boolean>(autoCopySetting.enabled);
    const [autoCopyTime, setAutoCopyTime] = useState<string>(autoCopySetting.time || '05:30');
    const [autoCopyTarget, setAutoCopyTarget] = useState<'today' | 'tomorrow'>(
        autoCopySetting.target || 'tomorrow'
    );
    const [isSavingAutoCopy, setIsSavingAutoCopy] = useState(false);

    useEffect(() => {
        setAutoCopyEnabled(autoCopySetting.enabled);
        setAutoCopyTime(autoCopySetting.time || '05:30');
        setAutoCopyTarget(autoCopySetting.target || 'tomorrow');
    }, [autoCopySetting.enabled, autoCopySetting.time, autoCopySetting.target]);

    const handleSaveAutoCopySchedule = () => {
        setIsSavingAutoCopy(true);
        router.post(
            '/harga-pangan/auto-copy-schedule',
            {
                enabled: autoCopyEnabled,
                time: autoCopyTime,
                target: autoCopyTarget,
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    const targetText =
                        autoCopyTarget === 'tomorrow' ? 'untuk Besok' : 'untuk Hari Ini';
                    toast.success(
                        autoCopyEnabled
                            ? `Jadwal auto salin disimpan (${autoCopyTime} WIB, ${targetText}).`
                            : 'Auto salin harian dinonaktifkan.'
                    );
                    setAutoCopyModalOpen(false);
                },
                onError: () => {
                    toast.error('Gagal menyimpan jadwal auto salin.');
                },
                onFinish: () => setIsSavingAutoCopy(false),
            }
        );
    };

    useEffect(() => {
        if (!isTableFullscreen) return;
        const prevOverflow = document.body.style.overflow;
        document.body.style.overflow = 'hidden';
        const onKeyDown = (e: KeyboardEvent) => {
            if (e.key === 'Escape') {
                setIsTableFullscreen(false);
            }
        };
        window.addEventListener('keydown', onKeyDown);
        return () => {
            document.body.style.overflow = prevOverflow;
            window.removeEventListener('keydown', onKeyDown);
        };
    }, [isTableFullscreen]);

    // Copy modal
    const [copyModalOpen, setCopyModalOpen] = useState(false);
    const [copySourceDate, setCopySourceDate] = useState(previousDate || '');
    const [copyReplaceExisting, setCopyReplaceExisting] = useState(false);
    const [isCopying, setIsCopying] = useState(false);

    // Send to API Bapanas state
    const stopSendingRef = useRef(false);
    const [isSending, setIsSending] = useState(false);
    const [sendProgress, setSendProgress] = useState<{
        current: number;
        total: number;
        currentName: string;
        success: number;
        failed: number;
    } | null>(null);

    useEffect(() => {
        setRows(toEditableRows(initialEntries));
        setDeletedIds([]);
        setHasUnsavedChanges(false);
        setSendProgress(null);
    }, [initialEntries, selectedDate]);

    useEffect(() => {
        setCopySourceDate(previousDate || availableDates[0]?.date || '');
    }, [previousDate, availableDates]);

    // =========================================================================
    // NAVIGATION TANGGAL
    // =========================================================================
    const navigateToDate = (newDate: string) => {
        if (!newDate || newDate === selectedDate) return;
        if (
            hasUnsavedChanges &&
            !window.confirm(
                'Ada perubahan di tabel yang belum disimpan. Tetap pindah tanggal dan buang perubahan?'
            )
        ) {
            return;
        }
        router.get(
            '/harga-pangan',
            { date: newDate },
            { preserveScroll: true }
        );
    };

    // =========================================================================
    // INLINE EDIT HANDLERS
    // =========================================================================
    const updateRowField = (
        uid: string,
        field: keyof EntryRecord,
        value: string
    ) => {
        setRows((prev) =>
            prev.map((r) => (r.uid === uid ? { ...r, [field]: value } : r))
        );
        setHasUnsavedChanges(true);
    };

    const updateRowPrice = (uid: string, komId: string, rawValue: string) => {
        if (komId === BERAS_MEDIUM_ID) {
            return;
        }
        const clean = rawValue.replace(/[^0-9]/g, '');
        setRows((prev) =>
            prev.map((r) => {
                if (r.uid !== uid) return r;
                const nextPrices: Record<string, string> = {
                    ...r.prices,
                    [komId]: clean,
                };
                if (
                    komId === BERAS_MEDIUM_NON_SPHP_ID ||
                    komId === BERAS_SPHP_ID
                ) {
                    nextPrices[BERAS_MEDIUM_ID] =
                        computeBerasMedium(nextPrices);
                }
                return {
                    ...r,
                    prices: nextPrices,
                };
            })
        );
        setHasUnsavedChanges(true);
    };

    const handleAddRow = () => {
        const emptyPrices: Record<string, string> = {};
        masterKomoditas.forEach((k) => {
            emptyPrices[k.id] = '';
        });

        const newRow: EditableRow = {
            id: null,
            uid: `new-${Date.now()}-${Math.random().toString(36).slice(2, 6)}`,
            entry_date: selectedDate,
            sort_order: rows.length + 1,
            status_kirim: 'Belum',
            nama_usaha: '',
            location_name: 'Pasar Indramayu',
            location: '',
            responden_name: '',
            responden_phone: '',
            alasan_laporan: '',
            prices: emptyPrices,
            last_http_status: null,
            last_response_message: null,
            last_sent_at: null,
            selected: true,
        };

        setRows((prev) => [...prev, newRow]);
        setHasUnsavedChanges(true);
    };

    const handleDeleteRow = (row: EditableRow) => {
        if (
            !window.confirm(
                `Hapus baris pedagang "${row.nama_usaha || '(Baris Baru)'}" dari tanggal ${selectedDate}?`
            )
        ) {
            return;
        }
        if (row.id) {
            setDeletedIds((prev) => [...prev, row.id as number]);
        }
        setRows((prev) => prev.filter((r) => r.uid !== row.uid));
        setHasUnsavedChanges(true);
    };

    // =========================================================================
    // SAVE ALL CHANGES
    // =========================================================================
    const saveAllToServer = async (
        silent = false
    ): Promise<EditableRow[] | null> => {
        const invalidRows = rows.filter((r) => !r.nama_usaha.trim());
        if (invalidRows.length > 0) {
            toast.error(
                'Nama Usaha wajib diisi untuk setiap baris sebelum menyimpan.'
            );
            return null;
        }

        setIsSaving(true);
        try {
            const res = await fetch('/harga-pangan/save-all', {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-XSRF-TOKEN': getXsrfToken(),
                },
                body: JSON.stringify({
                    entry_date: selectedDate,
                    rows: rows.map((r) => ({
                        id: r.id,
                        status_kirim: r.status_kirim,
                        nama_usaha: r.nama_usaha.trim(),
                        location_name: r.location_name.trim(),
                        location: r.location.trim(),
                        responden_name: r.responden_name.trim(),
                        responden_phone: r.responden_phone.trim(),
                        alasan_laporan: r.alasan_laporan.trim(),
                        prices: r.prices,
                    })),
                    deleted_ids: deletedIds,
                }),
            });

            const data = await res.json();
            if (!res.ok || !data.ok) {
                toast.error(data.message || 'Gagal menyimpan perubahan tabel.');
                return null;
            }

            const selectedByName = new Map<string, boolean>();
            rows.forEach((r) => {
                selectedByName.set(
                    r.id ? `id:${r.id}` : `name:${r.nama_usaha.trim().toLowerCase()}`,
                    r.selected
                );
            });

            const fresh: EditableRow[] = (data.entries || []).map(
                (e: EntryRecord) => {
                    const prevSel =
                        selectedByName.get(`id:${e.id}`) ??
                        selectedByName.get(
                            `name:${e.nama_usaha.trim().toLowerCase()}`
                        );
                    return {
                        ...e,
                        uid: `db-${e.id}`,
                        selected:
                            prevSel !== undefined
                                ? prevSel
                                : e.status_kirim !== 'Terkirim',
                        isSendingRow: false,
                    };
                }
            );

            setRows(fresh);
            setDeletedIds([]);
            setHasUnsavedChanges(false);
            if (!silent) {
                toast.success(
                    data.message || 'Perubahan tabel berhasil disimpan.'
                );
            }
            return fresh;
        } catch {
            toast.error('Kesalahan jaringan saat menyimpan tabel.');
            return null;
        } finally {
            setIsSaving(false);
        }
    };

    // =========================================================================
    // COPY FROM PREVIOUS DATE
    // =========================================================================
    const handleQuickCopyPrevious = () => {
        if (!previousDate) {
            toast.error(
                'Belum ada data di tanggal sebelumnya untuk disalin.'
            );
            return;
        }
        if (rows.length > 0) {
            setCopySourceDate(previousDate);
            setCopyReplaceExisting(false);
            setCopyModalOpen(true);
            return;
        }
        executeCopy(previousDate, false);
    };

    const executeCopy = (sourceDate: string, replaceExisting: boolean) => {
        if (!sourceDate) {
            toast.error('Pilih tanggal sumber terlebih dahulu.');
            return;
        }
        setIsCopying(true);
        router.post(
            '/harga-pangan/copy-previous',
            {
                target_date: selectedDate,
                source_date: sourceDate,
                replace_existing: replaceExisting,
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    toast.success(
                        `Data dari tanggal ${sourceDate} berhasil disalin ke ${selectedDate}.`
                    );
                    setCopyModalOpen(false);
                },
                onError: (errors) => {
                    const first = Object.values(errors)[0];
                    toast.error(
                        first ? String(first) : 'Gagal menyalin data.'
                    );
                },
                onFinish: () => setIsCopying(false),
            }
        );
    };

    // =========================================================================
    // KIRIM DATA DARI TABEL KE API BAPANAS
    // =========================================================================
    const runSendToApi = async (onlyFailed = false) => {
        if (isHolidayBlocked) {
            toast.error(
                `Pengiriman ke API Bapanas diblokir karena ${holidayStatus.reason}. Mulai tahun 2027 hanya mengirim pada hari kerja (Senin–Jumat).`
            );
            return;
        }

        if (!tokenStatus.has_token) {
            toast.error(
                'Token Bearer Panel Harga belum diatur. Silakan atur token terlebih dahulu di menu Panel Harga (Bapanas).'
            );
            return;
        }

        // Auto-save dulu jika ada perubahan atau baris baru yang belum punya ID
        let activeRows = rows;
        if (hasUnsavedChanges || rows.some((r) => !r.id)) {
            const saved = await saveAllToServer(true);
            if (!saved) return;
            activeRows = saved;
        }

        const targets = onlyFailed
            ? activeRows.filter((r) => r.status_kirim === 'Gagal' && r.id)
            : activeRows.filter((r) => r.selected && r.id);

        if (targets.length === 0) {
            toast.error(
                onlyFailed
                    ? 'Tidak ada baris berstatus Gagal untuk dikirim ulang.'
                    : 'Centang minimal 1 baris pedagang yang ingin dikirim ke API Bapanas.'
            );
            return;
        }

        if (
            !window.confirm(
                `Kirim ${targets.length} data pedagang tanggal ${selectedDate} ke API Panel Harga Bapanas (jeda 1,5 detik/baris)?`
            )
        ) {
            return;
        }

        stopSendingRef.current = false;
        setIsSending(true);
        const batchCode = `HP-${selectedDate.replace(/-/g, '')}-${String(Date.now()).slice(-4)}`;

        let successCount = 0;
        let failedCount = 0;

        for (let i = 0; i < targets.length; i++) {
            if (stopSendingRef.current) {
                toast.info(
                    `Pengiriman dihentikan di baris ${i + 1}/${targets.length}.`
                );
                break;
            }

            const target = targets[i];
            setSendProgress({
                current: i + 1,
                total: targets.length,
                currentName: target.nama_usaha,
                success: successCount,
                failed: failedCount,
            });

            setRows((prev) =>
                prev.map((r) =>
                    r.id === target.id ? { ...r, isSendingRow: true } : r
                )
            );

            try {
                const res = await fetch(
                    `/harga-pangan/entries/${target.id}/send`,
                    {
                        method: 'POST',
                        headers: {
                            Accept: 'application/json',
                            'Content-Type': 'application/json',
                            'X-XSRF-TOKEN': getXsrfToken(),
                        },
                        body: JSON.stringify({ batch_code: batchCode }),
                    }
                );

                const data = await res.json();
                const isOk = Boolean(res.ok && data.ok);

                if (isOk) {
                    successCount++;
                } else {
                    failedCount++;
                }

                if (data.entry) {
                    setRows((prev) =>
                        prev.map((r) =>
                            r.id === target.id
                                ? {
                                      ...r,
                                      ...data.entry,
                                      uid: `db-${data.entry.id}`,
                                      selected: !isOk,
                                      isSendingRow: false,
                                  }
                                : r
                        )
                    );
                } else {
                    setRows((prev) =>
                        prev.map((r) =>
                            r.id === target.id
                                ? {
                                      ...r,
                                      status_kirim: isOk ? 'Terkirim' : 'Gagal',
                                      last_response_message:
                                          data.message || 'Gagal mengirim',
                                      isSendingRow: false,
                                  }
                                : r
                        )
                    );
                }
            } catch {
                failedCount++;
                setRows((prev) =>
                    prev.map((r) =>
                        r.id === target.id
                            ? {
                                  ...r,
                                  status_kirim: 'Gagal',
                                  last_response_message:
                                      'Gagal terhubung ke server Laravel.',
                                  isSendingRow: false,
                              }
                            : r
                    )
                );
            }

            setSendProgress({
                current: i + 1,
                total: targets.length,
                currentName: target.nama_usaha,
                success: successCount,
                failed: failedCount,
            });

            if (i < targets.length - 1 && !stopSendingRef.current) {
                await delay(1500);
            }
        }

        setIsSending(false);
        if (!stopSendingRef.current) {
            toast.success(
                `Pengiriman selesai! Berhasil: ${successCount}, Gagal: ${failedCount}.`
            );
        }
    };

    // =========================================================================
    // COMPUTED STATS & FILTERED ROWS
    // =========================================================================
    const filteredRows = useMemo(() => {
        const q = searchQuery.trim().toLowerCase();
        return rows.filter((r) => {
            if (statusFilter !== 'ALL' && r.status_kirim !== statusFilter) {
                return false;
            }
            if (!q) return true;
            return (
                r.nama_usaha.toLowerCase().includes(q) ||
                r.location_name.toLowerCase().includes(q) ||
                r.responden_name.toLowerCase().includes(q) ||
                r.responden_phone.toLowerCase().includes(q)
            );
        });
    }, [rows, searchQuery, statusFilter]);

    const summary = useMemo(() => {
        const total = rows.length;
        const terkirim = rows.filter((r) => r.status_kirim === 'Terkirim').length;
        const gagal = rows.filter((r) => r.status_kirim === 'Gagal').length;
        const belum = total - terkirim - gagal;
        const selected = rows.filter((r) => r.selected).length;
        return { total, terkirim, gagal, belum, selected };
    }, [rows]);

    const allVisibleSelected =
        filteredRows.length > 0 && filteredRows.every((r) => r.selected);

    const averagePrices = useMemo(() => {
        const result: Record<string, { avg: number | null; count: number }> = {};
        masterKomoditas.forEach((kom) => {
            let sum = 0;
            let count = 0;
            filteredRows.forEach((r) => {
                const n = Number(r.prices[kom.id] || 0);
                if (Number.isFinite(n) && n > 0) {
                    sum += n;
                    count++;
                }
            });
            result[kom.id] = {
                avg: count > 0 ? Math.round(sum / count) : null,
                count,
            };
        });
        return result;
    }, [filteredRows, masterKomoditas]);

    return (
        <>
            <Head title="Harga Pangan Harian - DKPP Indramayu" />

            <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                {/* HEADER */}
                <AdminMiniHero
                    icon={<Table2 className="h-5 w-5" />}
                    title="Harga Pangan Harian (Panel Bapanas)"
                    subtitle="Tabel harga eceran 27 komoditas per pedagang — edit langsung di tabel, salin dari hari sebelumnya, dan kirim langsung ke API Bapanas."
                    badge={
                        <div className="flex items-center gap-2 rounded-xl border border-white/25 bg-white/10 px-3 py-1.5 text-xs text-white backdrop-blur-xs">
                            <Clock className="size-4 shrink-0 text-emerald-200" />
                            <div className="leading-tight">
                                <div className="font-mono text-sm font-extrabold text-white">
                                    {wibClock.timeLabel} WIB
                                </div>
                                <div className="text-[10.5px] font-medium text-emerald-50/80">
                                    {wibClock.dateLabel}
                                </div>
                            </div>
                        </div>
                    }
                    actions={
                        <>
                            <Button
                                type="button"
                                variant="outline"
                                asChild
                                className="h-9 gap-1.5 rounded-xl px-3.5 text-xs font-bold border-white/25 bg-white/10 text-white hover:bg-white/20 hover:text-white"
                            >
                                <Link href="/panel-harga">
                                    <KeyRound className="size-4" />
                                    Token &amp; Log API
                                </Link>
                            </Button>
                            <Button
                                type="button"
                                variant="outline"
                                asChild
                                className="h-9 gap-1.5 rounded-xl px-3.5 text-xs font-bold border-white/25 bg-white/10 text-white hover:bg-white/20 hover:text-white"
                            >
                                <a href={`/harga-pangan/export?date=${selectedDate}`}>
                                    <Download className="size-4" />
                                    Export Excel
                                </a>
                            </Button>
                        </>
                    }
                />

                {/* ALERT TOKEN */}
                {(!tokenStatus.has_token || tokenStatus.token_is_expired) && (
                    <div className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-amber-300 bg-amber-50 px-4 py-2.5 text-xs text-amber-900 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-200">
                        <div className="flex items-center gap-2">
                            <AlertTriangle className="size-4 shrink-0 text-amber-600" />
                            <span>
                                {!tokenStatus.has_token
                                    ? 'Token Bearer Bapanas belum diatur. Anda tetap bisa mengisi/mengedit tabel, namun atur token dulu sebelum mengirim ke API Bapanas.'
                                    : `Token Bearer Bapanas kedaluwarsa (${tokenStatus.token_expires_at}). Perbarui token sebelum mengirim ke API.`}
                            </span>
                        </div>
                        <Button
                            type="button"
                            size="sm"
                            asChild
                            className="h-7 bg-amber-600 text-xs font-bold text-white hover:bg-amber-700"
                        >
                            <Link href="/panel-harga">Atur Token</Link>
                        </Button>
                    </div>
                )}

                {/* TOOLBAR TANGGAL, COPY & RINGKASAN */}
                <Card className="border-sidebar-border/70 shadow-xs">
                    <CardContent className="flex flex-col gap-3 p-4 lg:flex-row lg:items-center lg:justify-between">
                        {/* Filter Tanggal */}
                        <div className="flex flex-wrap items-center gap-2">
                            <div className="flex items-center rounded-lg border bg-white p-0.5 dark:bg-neutral-900">
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    onClick={() =>
                                        navigateToDate(
                                            shiftDate(selectedDate, -1)
                                        )
                                    }
                                    className="h-8 px-2"
                                    title="Hari Sebelumnya"
                                >
                                    <ChevronLeft className="size-4" />
                                </Button>
                                <div className="relative flex items-center">
                                    <Calendar className="pointer-events-none absolute left-2.5 size-3.5 text-[#006565]" />
                                    <input
                                        type="date"
                                        value={selectedDate}
                                        onChange={(e) =>
                                            navigateToDate(e.target.value)
                                        }
                                        className="h-8 rounded-md border-0 bg-transparent pr-2 pl-8 text-xs font-bold text-neutral-900 focus:outline-none dark:text-neutral-100"
                                    />
                                </div>
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    onClick={() =>
                                        navigateToDate(
                                            shiftDate(selectedDate, 1)
                                        )
                                    }
                                    className="h-8 px-2"
                                    title="Hari Berikutnya"
                                >
                                    <ChevronRight className="size-4" />
                                </Button>
                            </div>

                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                onClick={() => navigateToDate(getWibTodayDate())}
                                className="h-9 text-xs font-bold"
                            >
                                Hari Ini
                            </Button>

                            {availableDates.length > 0 && (
                                <div className="w-48">
                                    <Select
                                        value={selectedDate}
                                        onValueChange={navigateToDate}
                                    >
                                        <SelectTrigger className="h-9 bg-white text-xs dark:bg-neutral-900">
                                            <SelectValue placeholder="Pilih Tanggal Data" />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {availableDates.map((d) => (
                                                <SelectItem
                                                    key={d.date}
                                                    value={d.date}
                                                >
                                                    {d.date} ({d.sent_rows}/
                                                    {d.total_rows} terkirim)
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                </div>
                            )}
                        </div>

                        {/* Tombol Copy & Aksi Utama */}
                        <div className="flex flex-wrap items-center gap-2">
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                disabled={isSending || isCopying}
                                onClick={handleQuickCopyPrevious}
                                className="h-9 gap-1.5 border-sky-300 bg-sky-50/70 text-xs font-bold text-sky-800 hover:bg-sky-100"
                            >
                                <Copy className="size-3.5" />
                                Salin dari Hari Sebelumnya
                                {previousDate ? ` (${previousDate})` : ''}
                            </Button>

                            {availableDates.length > 0 && (
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    disabled={isSending || isCopying}
                                    onClick={() => setCopyModalOpen(true)}
                                    className="h-9 text-xs font-bold"
                                >
                                    Salin dari Tanggal Lain...
                                </Button>
                            )}

                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                onClick={() => setAutoCopyModalOpen(true)}
                                className={`h-9 gap-1.5 text-xs font-bold ${
                                    autoCopySetting.enabled
                                        ? 'border-emerald-300 bg-emerald-50/70 text-emerald-800 hover:bg-emerald-100'
                                        : 'border-slate-300 bg-slate-50 text-slate-600 hover:bg-slate-100'
                                }`}
                                title="Kelola jam auto salin harian dari hari sebelumnya"
                            >
                                <Clock className="size-3.5" />
                                <span>
                                    Auto Salin:{' '}
                                    {autoCopySetting.enabled
                                        ? `${autoCopySetting.time} WIB (${autoCopySetting.target === 'tomorrow' ? 'Untuk Besok' : 'Hari Ini'})`
                                        : 'Nonaktif'}
                                </span>
                            </Button>
                        </div>
                    </CardContent>
                </Card>

                {/* BANNER HARI LIBUR BAPANAS (2027+ SABTU/MINGGU/TANGGAL MERAH) */}
                {isHolidayBlocked && (
                    <div className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-rose-300 bg-rose-50/90 px-4 py-3 text-xs text-rose-950 shadow-2xs dark:border-rose-900 dark:bg-rose-950/30 dark:text-rose-100">
                        <div className="flex items-start gap-2.5">
                            <AlertTriangle className="mt-0.5 size-4 shrink-0 text-rose-600" />
                            <div>
                                <div className="font-extrabold text-rose-900 dark:text-rose-200">
                                    Pengiriman ke API Bapanas Diblokir &mdash;{' '}
                                    {holidayStatus.reason}
                                </div>
                                <p className="mt-0.5 text-[11px] text-rose-800/90 dark:text-rose-300">
                                    Mulai tahun 2027, pengiriman data hanya
                                    berlaku pada hari kerja (Senin&ndash;Jumat).
                                    Pada Sabtu, Minggu, dan Tanggal Merah tidak
                                    dilakukan pengiriman; harga komoditas tetap
                                    dibiarkan mengikuti hari kerja sebelumnya
                                    untuk memudahkan salin data di hari
                                    berikutnya.
                                </p>
                            </div>
                        </div>
                        <div className="flex flex-wrap items-center gap-2">
                            <Link href="/panel-harga">
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    className="h-8 border-rose-300 bg-white text-xs font-bold text-rose-800 hover:bg-rose-100"
                                >
                                    Kelola Tanggal Merah
                                </Button>
                            </Link>
                        </div>
                    </div>
                )}

                {/* LIVE PROGRESS BAR SAAT KIRIM */}
                {sendProgress && (
                    <div className="rounded-xl border border-teal-200 bg-white p-3.5 shadow-2xs dark:border-teal-900 dark:bg-neutral-900">
                        <div className="mb-1.5 flex flex-wrap items-center justify-between gap-2 text-xs">
                            <span className="font-bold text-neutral-800 dark:text-neutral-200">
                                {isSending
                                    ? `Mengirim ${sendProgress.current}/${sendProgress.total}: ${sendProgress.currentName}...`
                                    : `Pengiriman selesai (${sendProgress.current}/${sendProgress.total})`}
                            </span>
                            <span className="font-mono text-[11px] font-bold">
                                <span className="text-emerald-700">
                                    Berhasil: {sendProgress.success}
                                </span>
                                {' • '}
                                <span className="text-rose-700">
                                    Gagal: {sendProgress.failed}
                                </span>
                            </span>
                        </div>
                        <div className="h-2.5 w-full overflow-hidden rounded-full bg-neutral-200 dark:bg-neutral-800">
                            <div
                                className="h-full rounded-full bg-[#006565] transition-all duration-300"
                                style={{
                                    width: `${Math.round((sendProgress.current / Math.max(1, sendProgress.total)) * 100)}%`,
                                }}
                            />
                        </div>
                    </div>
                )}

                {/* CARD TABEL SPREADSHEET EDITABLE */}
                <Card
                    className={
                        isTableFullscreen
                            ? 'fixed inset-0 z-50 flex flex-col rounded-none border-0 bg-white shadow-none dark:bg-neutral-950'
                            : 'border-sidebar-border/70 shadow-xs'
                    }
                >
                    <CardHeader className="shrink-0 border-b border-neutral-100 pb-3 dark:border-neutral-800">
                        <div className="flex flex-col gap-3 xl:flex-row xl:items-center xl:justify-between">
                            <div className="flex flex-wrap items-center gap-2">
                                <CardTitle className="text-base font-extrabold">
                                    Data Pedagang — {selectedDate}
                                </CardTitle>
                                <Badge variant="outline" className="text-[11px]">
                                    {summary.total} Pedagang
                                </Badge>
                                <Badge className="bg-emerald-100 text-[11px] font-bold text-emerald-800">
                                    Terkirim: {summary.terkirim}
                                </Badge>
                                <Badge className="bg-neutral-100 text-[11px] font-bold text-neutral-700">
                                    Belum: {summary.belum}
                                </Badge>
                                {summary.gagal > 0 && (
                                    <Badge className="bg-rose-100 text-[11px] font-bold text-rose-800">
                                        Gagal: {summary.gagal}
                                    </Badge>
                                )}
                                {hasUnsavedChanges && (
                                    <Badge className="bg-amber-100 text-[11px] font-bold text-amber-900">
                                        Perubahan belum disimpan
                                    </Badge>
                                )}
                            </div>

                            <div className="flex flex-wrap items-center gap-2">
                                <div className="w-32">
                                    <Select
                                        value={statusFilter}
                                        onValueChange={setStatusFilter}
                                    >
                                        <SelectTrigger className="h-8 bg-white text-xs dark:bg-neutral-900">
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="ALL">
                                                Semua Status
                                            </SelectItem>
                                            <SelectItem value="Belum">
                                                Belum Kirim
                                            </SelectItem>
                                            <SelectItem value="Terkirim">
                                                Terkirim
                                            </SelectItem>
                                            <SelectItem value="Gagal">
                                                Gagal
                                            </SelectItem>
                                        </SelectContent>
                                    </Select>
                                </div>
                                <div className="relative w-48">
                                    <Search className="pointer-events-none absolute top-2 left-2.5 size-3.5 text-neutral-400" />
                                    <Input
                                        placeholder="Cari pedagang / pasar..."
                                        value={searchQuery}
                                        onChange={(e) =>
                                            setSearchQuery(e.target.value)
                                        }
                                        className="h-8 pl-8 text-xs"
                                    />
                                </div>

                                <Button
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    disabled={isSending}
                                    onClick={handleAddRow}
                                    className="h-8 gap-1 border-teal-300 text-xs font-bold text-[#006565] hover:bg-teal-50"
                                >
                                    <Plus className="size-3.5" />
                                    Tambah Baris
                                </Button>

                                <Button
                                    type="button"
                                    size="sm"
                                    disabled={isSaving || isSending}
                                    onClick={() => saveAllToServer(false)}
                                    className={`h-8 gap-1.5 text-xs font-bold text-white ${
                                        hasUnsavedChanges
                                            ? 'bg-amber-600 hover:bg-amber-700'
                                            : 'bg-neutral-700 hover:bg-neutral-800'
                                    }`}
                                >
                                    {isSaving ? (
                                        <Loader2 className="size-3.5 animate-spin" />
                                    ) : (
                                        <Save className="size-3.5" />
                                    )}
                                    Simpan Tabel
                                </Button>

                                {isSending ? (
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="destructive"
                                        onClick={() => {
                                            stopSendingRef.current = true;
                                        }}
                                        className="h-8 gap-1.5 text-xs font-bold"
                                    >
                                        <Square className="size-3 fill-current" />
                                        Hentikan
                                    </Button>
                                ) : (
                                    <>
                                        {summary.gagal > 0 && !isHolidayBlocked && (
                                            <Button
                                                type="button"
                                                size="sm"
                                                variant="outline"
                                                onClick={() =>
                                                    runSendToApi(true)
                                                }
                                                className="h-8 gap-1 border-rose-300 text-xs font-bold text-rose-700 hover:bg-rose-50"
                                            >
                                                <RefreshCw className="size-3.5" />
                                                Retry Gagal ({summary.gagal})
                                            </Button>
                                        )}
                                        <Button
                                            type="button"
                                            size="sm"
                                            disabled={
                                                isHolidayBlocked ||
                                                summary.selected === 0
                                            }
                                            onClick={() => runSendToApi(false)}
                                            title={
                                                isHolidayBlocked
                                                    ? `Diblokir: ${holidayStatus.reason}`
                                                    : 'Kirim baris terpilih ke API Bapanas'
                                            }
                                            className={`h-8 gap-1.5 text-xs font-bold text-white ${
                                                isHolidayBlocked
                                                    ? 'bg-neutral-400 cursor-not-allowed'
                                                    : 'bg-[#006565] hover:bg-[#005252]'
                                            }`}
                                        >
                                            <Send className="size-3.5" />
                                            {isHolidayBlocked
                                                ? 'Kirim Diblokir (Hari Libur)'
                                                : `Kirim ke API Bapanas (${summary.selected})`}
                                        </Button>
                                    </>
                                )}

                                <Button
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    onClick={() =>
                                        setIsTableFullscreen((prev) => !prev)
                                    }
                                    className="h-8 gap-1.5 border-neutral-300 text-xs font-bold text-neutral-700 hover:bg-neutral-100 dark:border-neutral-700 dark:text-neutral-200 dark:hover:bg-neutral-800"
                                    title={
                                        isTableFullscreen
                                            ? 'Keluar Full Screen (Esc)'
                                            : 'Tampilkan Tabel Full Screen'
                                    }
                                >
                                    {isTableFullscreen ? (
                                        <>
                                            <Minimize2 className="size-3.5" />
                                            Keluar Full Screen
                                        </>
                                    ) : (
                                        <>
                                            <Maximize2 className="size-3.5" />
                                            Full Screen
                                        </>
                                    )}
                                </Button>
                            </div>
                        </div>
                    </CardHeader>

                    <CardContent
                        className={
                            isTableFullscreen
                                ? 'min-h-0 flex-1 overflow-hidden p-0'
                                : 'p-0'
                        }
                    >
                        {rows.length === 0 ? (
                            <div className="flex flex-col items-center justify-center gap-3 px-6 py-12 text-center">
                                <Table2 className="size-10 text-neutral-300" />
                                <div>
                                    <p className="text-sm font-bold text-neutral-700 dark:text-neutral-300">
                                        Belum ada data harga pangan untuk tanggal{' '}
                                        {selectedDate}
                                    </p>
                                    <p className="mt-0.5 text-xs text-neutral-500">
                                        Salin data dari hari sebelumnya agar tidak perlu mengetik ulang daftar pedagang, atau tambahkan baris baru secara manual.
                                    </p>
                                </div>
                                <div className="flex flex-wrap items-center justify-center gap-2">
                                    {previousDate && (
                                        <Button
                                            type="button"
                                            size="sm"
                                            onClick={handleQuickCopyPrevious}
                                            className="h-9 gap-1.5 bg-[#006565] text-xs font-bold text-white hover:bg-[#005252]"
                                        >
                                            <Copy className="size-4" />
                                            Salin dari {previousDate}
                                        </Button>
                                    )}
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="outline"
                                        onClick={handleAddRow}
                                        className="h-9 gap-1.5 text-xs font-bold"
                                    >
                                        <Plus className="size-4" />
                                        Tambah Baris Baru
                                    </Button>
                                </div>
                            </div>
                        ) : (
                            <div
                                className={
                                    isTableFullscreen
                                        ? 'h-full overflow-auto'
                                        : 'max-h-[68vh] overflow-auto'
                                }
                            >
                                <table className="w-max border-collapse text-left text-xs">
                                    <thead className="sticky top-0 z-20">
                                        <tr className="border-b border-teal-200 bg-[#006565] text-[11px] font-bold text-white">
                                            <th className="w-10 border-r border-teal-700 bg-[#006565] px-2 py-2.5 text-center md:sticky md:left-0 md:z-30">
                                                <Checkbox
                                                    checked={allVisibleSelected}
                                                    disabled={isSending}
                                                    onCheckedChange={(checked) => {
                                                        const val =
                                                            Boolean(checked);
                                                        const visibleUids =
                                                            new Set(
                                                                filteredRows.map(
                                                                    (r) => r.uid
                                                                )
                                                            );
                                                        setRows((prev) =>
                                                            prev.map((r) =>
                                                                visibleUids.has(
                                                                    r.uid
                                                                )
                                                                    ? {
                                                                          ...r,
                                                                          selected:
                                                                              val,
                                                                      }
                                                                    : r
                                                            )
                                                        );
                                                    }}
                                                    className="border-white data-[state=checked]:bg-white data-[state=checked]:text-[#006565]"
                                                />
                                            </th>
                                            <th className="w-24 border-r border-teal-700 bg-[#006565] px-2 py-2.5 text-center md:sticky md:left-10 md:z-30">
                                                STATUS_KIRIM
                                            </th>
                                            <th className="sticky left-0 z-30 min-w-[130px] max-w-[145px] border-r border-teal-700 bg-[#006565] px-2.5 py-2.5 shadow-[2px_0_4px_-2px_rgba(0,0,0,0.25)] md:left-[136px] md:min-w-[190px] md:max-w-none">
                                                Nama Usaha
                                            </th>
                                            <th className="min-w-[155px] border-r border-teal-700 px-2.5 py-2.5">
                                                Nama Lokasi
                                            </th>
                                            <th className="min-w-[210px] border-r border-teal-700 px-2.5 py-2.5">
                                                Alamat Lokasi
                                            </th>
                                            <th className="min-w-[125px] border-r border-teal-700 px-2.5 py-2.5">
                                                Nama Kontak
                                            </th>
                                            <th className="min-w-[125px] border-r border-teal-700 px-2.5 py-2.5">
                                                Telepon
                                            </th>
                                            <th className="min-w-[140px] border-r border-teal-700 px-2.5 py-2.5">
                                                Alasan Laporan
                                            </th>
                                            {masterKomoditas.map((kom) => (
                                                <th
                                                    key={kom.id}
                                                    className="min-w-[115px] border-r border-teal-700 px-2 py-2 text-center leading-tight"
                                                >
                                                    <div>{kom.nama}</div>
                                                    <div className="mt-0.5 text-[9.5px] font-normal text-teal-100">
                                                        {kom.id ===
                                                        BERAS_MEDIUM_ID
                                                            ? 'Auto: (Non SPHP+SPHP)/2'
                                                            : kom.satuan}
                                                    </div>
                                                </th>
                                            ))}
                                            <th className="w-12 px-2 py-2.5 text-center">
                                                Aksi
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-neutral-200 dark:divide-neutral-800">
                                        {filteredRows.map((row) => (
                                            <tr
                                                key={row.uid}
                                                className="group bg-white hover:bg-teal-50/40 dark:bg-neutral-950 dark:hover:bg-neutral-900"
                                            >
                                                {/* Sticky Checkbox (desktop only) */}
                                                <td className="border-r border-neutral-200 bg-white px-2 py-1.5 text-center group-hover:bg-teal-50/40 md:sticky md:left-0 md:z-10 dark:border-neutral-800 dark:bg-neutral-950">
                                                    <Checkbox
                                                        checked={row.selected}
                                                        disabled={isSending}
                                                        onCheckedChange={(
                                                            checked
                                                        ) => {
                                                            setRows((prev) =>
                                                                prev.map((r) =>
                                                                    r.uid ===
                                                                    row.uid
                                                                        ? {
                                                                              ...r,
                                                                              selected:
                                                                                  Boolean(
                                                                                      checked
                                                                                  ),
                                                                          }
                                                                        : r
                                                                )
                                                            );
                                                        }}
                                                    />
                                                </td>

                                                {/* Sticky STATUS_KIRIM (desktop only) */}
                                                <td
                                                    className="border-r border-neutral-200 bg-white px-2 py-1.5 text-center group-hover:bg-teal-50/40 md:sticky md:left-10 md:z-10 dark:border-neutral-800 dark:bg-neutral-950"
                                                    title={
                                                        row.last_response_message ||
                                                        ''
                                                    }
                                                >
                                                    {row.isSendingRow ? (
                                                        <Badge className="gap-1 bg-sky-100 px-1.5 text-[10px] text-sky-800">
                                                            <Loader2 className="size-3 animate-spin" />
                                                            Kirim
                                                        </Badge>
                                                    ) : row.status_kirim ===
                                                      'Terkirim' ? (
                                                        <Badge className="gap-1 bg-emerald-100 px-1.5 text-[10px] font-bold text-emerald-800">
                                                            <CheckCircle2 className="size-3" />
                                                            Terkirim
                                                        </Badge>
                                                    ) : row.status_kirim ===
                                                      'Gagal' ? (
                                                        <Badge className="bg-rose-100 px-1.5 text-[10px] font-bold text-rose-800">
                                                            Gagal
                                                        </Badge>
                                                    ) : (
                                                        <Badge
                                                            variant="outline"
                                                            className="px-1.5 text-[10px] text-neutral-500"
                                                        >
                                                            Belum
                                                        </Badge>
                                                    )}
                                                </td>

                                                {/* Sticky Nama Usaha (tetap statis di mobile & desktop) */}
                                                <td className="sticky left-0 z-10 min-w-[130px] max-w-[145px] border-r border-neutral-200 bg-white p-1 shadow-[2px_0_4px_-2px_rgba(0,0,0,0.12)] group-hover:bg-teal-50/40 md:left-[136px] md:min-w-[190px] md:max-w-none dark:border-neutral-800 dark:bg-neutral-950">
                                                    <input
                                                        type="text"
                                                        value={row.nama_usaha}
                                                        disabled={isSending}
                                                        placeholder="Nama Usaha..."
                                                        onChange={(e) =>
                                                            updateRowField(
                                                                row.uid,
                                                                'nama_usaha',
                                                                e.target.value
                                                            )
                                                        }
                                                        className="h-8 w-full rounded border border-transparent bg-transparent px-2 text-xs font-bold text-neutral-900 focus:border-[#006565] focus:bg-white focus:outline-none dark:text-neutral-100 dark:focus:bg-neutral-900"
                                                    />
                                                </td>

                                                {/* Nama Lokasi */}
                                                <td className="border-r border-neutral-200 p-1 dark:border-neutral-800">
                                                    <input
                                                        type="text"
                                                        value={row.location_name}
                                                        disabled={isSending}
                                                        onChange={(e) =>
                                                            updateRowField(
                                                                row.uid,
                                                                'location_name',
                                                                e.target.value
                                                            )
                                                        }
                                                        className="h-8 w-full rounded border border-transparent bg-transparent px-2 text-xs focus:border-[#006565] focus:bg-white focus:outline-none dark:focus:bg-neutral-900"
                                                    />
                                                </td>

                                                {/* Alamat Lokasi */}
                                                <td className="border-r border-neutral-200 p-1 dark:border-neutral-800">
                                                    <input
                                                        type="text"
                                                        value={row.location}
                                                        disabled={isSending}
                                                        onChange={(e) =>
                                                            updateRowField(
                                                                row.uid,
                                                                'location',
                                                                e.target.value
                                                            )
                                                        }
                                                        className="h-8 w-full rounded border border-transparent bg-transparent px-2 text-xs focus:border-[#006565] focus:bg-white focus:outline-none dark:focus:bg-neutral-900"
                                                    />
                                                </td>

                                                {/* Nama Kontak */}
                                                <td className="border-r border-neutral-200 p-1 dark:border-neutral-800">
                                                    <input
                                                        type="text"
                                                        value={
                                                            row.responden_name
                                                        }
                                                        disabled={isSending}
                                                        onChange={(e) =>
                                                            updateRowField(
                                                                row.uid,
                                                                'responden_name',
                                                                e.target.value
                                                            )
                                                        }
                                                        className="h-8 w-full rounded border border-transparent bg-transparent px-2 text-xs focus:border-[#006565] focus:bg-white focus:outline-none dark:focus:bg-neutral-900"
                                                    />
                                                </td>

                                                {/* Telepon */}
                                                <td className="border-r border-neutral-200 p-1 dark:border-neutral-800">
                                                    <input
                                                        type="text"
                                                        value={
                                                            row.responden_phone
                                                        }
                                                        disabled={isSending}
                                                        onChange={(e) =>
                                                            updateRowField(
                                                                row.uid,
                                                                'responden_phone',
                                                                e.target.value
                                                            )
                                                        }
                                                        className="h-8 w-full rounded border border-transparent bg-transparent px-2 font-mono text-xs focus:border-[#006565] focus:bg-white focus:outline-none dark:focus:bg-neutral-900"
                                                    />
                                                </td>

                                                {/* Alasan Laporan */}
                                                <td className="border-r border-neutral-200 p-1 dark:border-neutral-800">
                                                    <input
                                                        type="text"
                                                        value={
                                                            row.alasan_laporan
                                                        }
                                                        disabled={isSending}
                                                        onChange={(e) =>
                                                            updateRowField(
                                                                row.uid,
                                                                'alasan_laporan',
                                                                e.target.value
                                                            )
                                                        }
                                                        className="h-8 w-full rounded border border-transparent bg-transparent px-2 text-xs focus:border-[#006565] focus:bg-white focus:outline-none dark:focus:bg-neutral-900"
                                                    />
                                                </td>

                                                {/* 27 Kolom Harga Komoditas */}
                                                {masterKomoditas.map((kom) => {
                                                    const isAutoBerasMedium =
                                                        kom.id ===
                                                        BERAS_MEDIUM_ID;
                                                    const val =
                                                        row.prices[kom.id] ||
                                                        '';
                                                    const hasVal =
                                                        Number(val) > 0;
                                                    return (
                                                        <td
                                                            key={kom.id}
                                                            className={`border-r border-neutral-200 p-1 dark:border-neutral-800 ${
                                                                isAutoBerasMedium
                                                                    ? 'bg-sky-50/70 dark:bg-sky-950/30'
                                                                    : hasVal
                                                                      ? 'bg-emerald-50/70 dark:bg-emerald-950/30'
                                                                      : ''
                                                            }`}
                                                            title={
                                                                isAutoBerasMedium
                                                                    ? 'Otomatis dihitung dari (Beras Medium Non SPHP + Beras SPHP) / 2'
                                                                    : undefined
                                                            }
                                                        >
                                                            <input
                                                                type="text"
                                                                inputMode="numeric"
                                                                value={val}
                                                                readOnly={
                                                                    isAutoBerasMedium
                                                                }
                                                                disabled={
                                                                    isSending
                                                                }
                                                                placeholder={
                                                                    isAutoBerasMedium
                                                                        ? 'Auto'
                                                                        : '-'
                                                                }
                                                                onChange={(e) =>
                                                                    updateRowPrice(
                                                                        row.uid,
                                                                        kom.id,
                                                                        e.target
                                                                            .value
                                                                    )
                                                                }
                                                                className={`h-8 w-full rounded border border-transparent bg-transparent px-2 text-right font-mono text-xs focus:outline-none ${
                                                                    isAutoBerasMedium
                                                                        ? 'cursor-default font-bold text-sky-800 dark:text-sky-300'
                                                                        : hasVal
                                                                          ? 'font-bold text-[#005757] focus:border-[#006565] focus:bg-white dark:text-emerald-300 dark:focus:bg-neutral-900'
                                                                          : 'text-neutral-400 focus:border-[#006565] focus:bg-white dark:focus:bg-neutral-900'
                                                                }`}
                                                            />
                                                        </td>
                                                    );
                                                })}

                                                {/* Aksi Hapus */}
                                                <td className="px-2 py-1 text-center">
                                                    <Button
                                                        type="button"
                                                        size="sm"
                                                        variant="ghost"
                                                        disabled={isSending}
                                                        onClick={() =>
                                                            handleDeleteRow(row)
                                                        }
                                                        className="h-7 px-1.5 text-rose-600 hover:bg-rose-50 hover:text-rose-700"
                                                        title="Hapus Baris"
                                                    >
                                                        <Trash2 className="size-3.5" />
                                                    </Button>
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                    <tfoot className="sticky bottom-0 z-20 border-t-2 border-[#006565] bg-teal-50 shadow-[0_-2px_6px_-2px_rgba(0,0,0,0.12)] dark:bg-teal-950">
                                        <tr className="text-xs font-extrabold text-[#005757] dark:text-teal-200">
                                            <td
                                                colSpan={3}
                                                className="sticky left-0 z-30 border-r border-teal-200 bg-teal-50 px-3 py-2.5 shadow-[2px_0_4px_-2px_rgba(0,0,0,0.12)] dark:border-teal-800 dark:bg-teal-950"
                                            >
                                                <div>Harga Rata-Rata</div>
                                                <div className="text-[10px] font-normal text-teal-700/80 dark:text-teal-300/80">
                                                    Ringkasan tampilan (tidak dikirim ke Bapanas)
                                                </div>
                                            </td>
                                            <td
                                                colSpan={5}
                                                className="border-r border-teal-200 px-3 py-2 text-[11px] font-medium text-teal-800/80 dark:border-teal-800 dark:text-teal-300/80"
                                            >
                                                Dihitung dari {filteredRows.length} baris pedagang yang tampil (hanya harga &gt; 0)
                                            </td>
                                            {masterKomoditas.map((kom) => {
                                                const stat = averagePrices[kom.id];
                                                const prevAvg =
                                                    previousAverages[kom.id] ??
                                                    null;
                                                const diff =
                                                    stat &&
                                                    stat.avg !== null &&
                                                    prevAvg !== null
                                                        ? stat.avg - prevAvg
                                                        : null;
                                                const titleTooltip =
                                                    prevAvg !== null &&
                                                    previousDate
                                                        ? `Kemarin (${previousDate}): Rp ${new Intl.NumberFormat('id-ID').format(prevAvg)}`
                                                        : 'Belum ada data pembanding hari sebelumnya';

                                                return (
                                                    <td
                                                        key={kom.id}
                                                        title={titleTooltip}
                                                        className="border-r border-teal-200 px-2 py-2 text-right font-mono dark:border-teal-800"
                                                    >
                                                        {stat && stat.avg !== null ? (
                                                            <div>
                                                                <div className="flex items-center justify-end gap-1 text-xs font-extrabold text-[#005757] dark:text-emerald-300">
                                                                    <span>
                                                                        {new Intl.NumberFormat(
                                                                            'id-ID'
                                                                        ).format(
                                                                            stat.avg
                                                                        )}
                                                                    </span>
                                                                    {diff !==
                                                                        null &&
                                                                        diff >
                                                                            0 && (
                                                                            <ArrowUp className="size-3.5 shrink-0 text-rose-600" />
                                                                        )}
                                                                    {diff !==
                                                                        null &&
                                                                        diff <
                                                                            0 && (
                                                                            <ArrowDown className="size-3.5 shrink-0 text-emerald-600" />
                                                                        )}
                                                                    {diff !==
                                                                        null &&
                                                                        diff ===
                                                                            0 && (
                                                                            <Minus className="size-3 shrink-0 text-neutral-400" />
                                                                        )}
                                                                </div>
                                                                <div className="mt-0.5 flex items-center justify-end gap-1 text-[9.5px] font-normal">
                                                                    {diff !==
                                                                        null &&
                                                                        diff !==
                                                                            0 && (
                                                                            <span
                                                                                className={
                                                                                    diff >
                                                                                    0
                                                                                        ? 'font-bold text-rose-600'
                                                                                        : 'font-bold text-emerald-600'
                                                                                }
                                                                            >
                                                                                {diff >
                                                                                0
                                                                                    ? '+'
                                                                                    : ''}
                                                                                {new Intl.NumberFormat(
                                                                                    'id-ID'
                                                                                ).format(
                                                                                    diff
                                                                                )}
                                                                            </span>
                                                                        )}
                                                                    <span className="text-teal-700/80 dark:text-teal-300/70">
                                                                        ({stat.count} pdg)
                                                                    </span>
                                                                </div>
                                                            </div>
                                                        ) : (
                                                            <span className="font-normal text-neutral-400">
                                                                -
                                                            </span>
                                                        )}
                                                    </td>
                                                );
                                            })}
                                            <td className="px-2 py-2 text-center text-[10px] font-normal text-teal-700/70">
                                                Avg
                                            </td>
                                        </tr>
                                    </tfoot>
                                </table>
                            </div>
                        )}
                    </CardContent>
                </Card>

                {/* DIALOG SALIN DATA DARI TANGGAL LAIN */}
                <Dialog open={copyModalOpen} onOpenChange={setCopyModalOpen}>
                    <DialogContent className="sm:max-w-md">
                        <DialogHeader>
                            <DialogTitle className="flex items-center gap-2 text-[#006565]">
                                <Copy className="size-5" />
                                Salin Data Harga Pangan
                            </DialogTitle>
                            <DialogDescription>
                                Salin daftar pedagang &amp; harga dari tanggal sebelumnya ke tanggal{' '}
                                <strong>{selectedDate}</strong>. Status kirim otomatis di-reset menjadi <strong>Belum</strong>.
                            </DialogDescription>
                        </DialogHeader>

                        <div className="space-y-4">
                            <div className="space-y-1.5">
                                <Label className="text-xs font-bold">
                                    Pilih Tanggal Sumber
                                </Label>
                                <Select
                                    value={copySourceDate}
                                    onValueChange={setCopySourceDate}
                                >
                                    <SelectTrigger className="h-9 text-xs">
                                        <SelectValue placeholder="Pilih tanggal sumber..." />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {availableDates
                                            .filter(
                                                (d) => d.date !== selectedDate
                                            )
                                            .map((d) => (
                                                <SelectItem
                                                    key={d.date}
                                                    value={d.date}
                                                >
                                                    {d.date} ({d.total_rows}{' '}
                                                    pedagang)
                                                </SelectItem>
                                            ))}
                                    </SelectContent>
                                </Select>
                            </div>

                            {rows.length > 0 && (
                                <label className="flex cursor-pointer items-start gap-2.5 rounded-lg border border-amber-200 bg-amber-50/70 p-3 text-xs">
                                    <Checkbox
                                        checked={copyReplaceExisting}
                                        onCheckedChange={(c) =>
                                            setCopyReplaceExisting(Boolean(c))
                                        }
                                        className="mt-0.5"
                                    />
                                    <span>
                                        <strong>
                                            Timpa data yang sudah ada di tanggal{' '}
                                            {selectedDate}
                                        </strong>
                                        <br />
                                        <span className="text-neutral-600">
                                            Jika tidak dicentang, data salinan akan ditambahkan di bawah baris yang sudah ada.
                                        </span>
                                    </span>
                                </label>
                            )}
                        </div>

                        <DialogFooter>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setCopyModalOpen(false)}
                                className="text-xs"
                            >
                                Batal
                            </Button>
                            <Button
                                type="button"
                                disabled={isCopying || !copySourceDate}
                                onClick={() =>
                                    executeCopy(
                                        copySourceDate,
                                        copyReplaceExisting
                                    )
                                }
                                className="bg-[#006565] text-xs font-bold text-white hover:bg-[#005252]"
                            >
                                {isCopying && (
                                    <Loader2 className="mr-1.5 size-3.5 animate-spin" />
                                )}
                                Salin Data Sekarang
                            </Button>
                        </DialogFooter>
                    </DialogContent>
                </Dialog>

                {/* DIALOG KELOLA JADWAL AUTO SALIN HARIAN */}
                <Dialog
                    open={autoCopyModalOpen}
                    onOpenChange={setAutoCopyModalOpen}
                >
                    <DialogContent className="sm:max-w-md rounded-2xl">
                        <DialogHeader>
                            <DialogTitle className="flex items-center gap-2 text-base font-extrabold">
                                <Clock className="size-4 text-[#006565]" />
                                Kelola Jam Auto Salin Harian
                            </DialogTitle>
                            <DialogDescription className="text-xs">
                                Sistem akan otomatis menyalin data dari tanggal terakhir sebelumnya ke hari ini jika tabel hari ini masih kosong.
                            </DialogDescription>
                        </DialogHeader>

                        <div className="space-y-4 py-2">
                            <label className="flex items-start gap-2.5 rounded-xl border border-slate-200 bg-slate-50/70 p-3 cursor-pointer dark:border-slate-800 dark:bg-slate-900/50">
                                <input
                                    type="checkbox"
                                    checked={autoCopyEnabled}
                                    onChange={(e) =>
                                        setAutoCopyEnabled(e.target.checked)
                                    }
                                    className="mt-0.5 rounded border-neutral-300 text-[#006565]"
                                />
                                <div>
                                    <span className="block text-xs font-bold text-slate-800 dark:text-slate-200">
                                        Aktifkan Auto Salin Harian
                                    </span>
                                    <span className="block text-[11px] text-slate-500">
                                        Jika diaktifkan, data hari sebelumnya otomatis disalin setiap hari pada jam yang ditentukan.
                                    </span>
                                </div>
                            </label>

                            <div className="space-y-1.5">
                                <Label className="text-xs font-bold">
                                    Target Tanggal Salin
                                </Label>
                                <Select
                                    value={autoCopyTarget}
                                    onValueChange={(val) =>
                                        setAutoCopyTarget(
                                            val === 'today' ? 'today' : 'tomorrow'
                                        )
                                    }
                                    disabled={!autoCopyEnabled}
                                >
                                    <SelectTrigger className="h-9 text-xs font-semibold">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="tomorrow">
                                            Salin data hari ini untuk Besok (H+1)
                                        </SelectItem>
                                        <SelectItem value="today">
                                            Salin data sebelumnya untuk Hari Ini (H)
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                                <p className="text-[11px] text-slate-500">
                                    Pilih <strong>Untuk Besok (H+1)</strong> jika ingin menyalin data hari ini (misal jam 13:05 WIB) agar siap dikirim besok pagi.
                                </p>
                            </div>

                            <div className="space-y-1.5">
                                <Label className="text-xs font-bold">
                                    Jam Auto Salin (WIB)
                                </Label>
                                <Input
                                    type="time"
                                    value={autoCopyTime}
                                    onChange={(e) =>
                                        setAutoCopyTime(e.target.value)
                                    }
                                    disabled={!autoCopyEnabled}
                                    className="h-9 text-xs font-semibold"
                                />
                            </div>

                            {autoCopySetting.last_at && (
                                <div className="rounded-xl border border-emerald-200 bg-emerald-50/60 p-3 text-[11px] text-emerald-900 dark:border-emerald-900/60 dark:bg-emerald-950/30 dark:text-emerald-200">
                                    <div className="font-bold">
                                        Eksekusi Terakhir: {autoCopySetting.last_at}
                                    </div>
                                    {autoCopySetting.last_summary && (
                                        <div className="mt-0.5 text-emerald-700 dark:text-emerald-300">
                                            {autoCopySetting.last_summary}
                                        </div>
                                    )}
                                </div>
                            )}
                        </div>

                        <DialogFooter>
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                onClick={() => setAutoCopyModalOpen(false)}
                                className="text-xs font-bold"
                            >
                                Batal
                            </Button>
                            <Button
                                type="button"
                                size="sm"
                                disabled={isSavingAutoCopy || !autoCopyTime}
                                onClick={handleSaveAutoCopySchedule}
                                className="bg-[#006565] text-xs font-bold text-white hover:bg-[#005252]"
                            >
                                {isSavingAutoCopy && (
                                    <Loader2 className="mr-1.5 size-3.5 animate-spin" />
                                )}
                                Simpan Jadwal
                            </Button>
                        </DialogFooter>
                    </DialogContent>
                </Dialog>
            </div>
        </>
    );
}

HargaPanganIndex.layout = {
    breadcrumbs: [
        {
            title: 'Dashboard',
            href: dashboard(),
        },
        {
            title: 'Harga Pangan Harian',
            href: '/harga-pangan',
        },
    ] satisfies BreadcrumbItem[],
};
