import { Head, router } from '@inertiajs/react';
import {
    AlertTriangle,
    Calendar,
    CheckCircle2,
    ChevronDown,
    ChevronRight,
    Clock,
    Download,
    Eye,
    FileSpreadsheet,
    KeyRound,
    Loader2,
    RefreshCw,
    Search,
    Send,
    ShieldCheck,
    Square,
    Trash2,
    Upload,
    XCircle,
} from 'lucide-react';
import React, { useEffect, useMemo, useRef, useState } from 'react';
import { toast } from 'sonner';

import { AdminMiniHero } from '@/components/admin-mini-hero';
import { TablePagination } from '@/components/sppd/table-pagination';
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

interface MarketOption {
    id: number;
    name: string;
    is_active: boolean;
}

interface SettingInfo {
    api_url: string;
    has_token: boolean;
    token_masked: string | null;
    token_expires_at: string | null;
    token_is_expired: boolean;
    token_subject: string | null;
    auto_send_enabled: boolean;
    auto_send_start_time: string;
    auto_send_end_time: string;
    auto_copy_if_empty: boolean;
    next_auto_send_at: string | null;
    last_auto_send_at: string | null;
    last_auto_send_summary: string | null;
    auto_sync_consumer_enabled: boolean;
    auto_sync_consumer_time: string;
    auto_sync_market_id: number | null;
    auto_sync_province_id: string;
    last_auto_sync_at: string | null;
    last_auto_sync_summary: string | null;
    updated_by_name: string | null;
    updated_at: string | null;
}

interface PanelHargaLogItem {
    id: number;
    batch_code: string;
    user_name: string;
    nama_usaha: string;
    location_name: string | null;
    location: string | null;
    responden_name: string | null;
    responden_phone: string | null;
    alasan_laporan: string | null;
    filled_commodities_count: number;
    status: 'success' | 'failed';
    http_status: number | null;
    response_message: string | null;
    payload: Record<string, unknown> | null;
    response_body: Record<string, unknown> | null;
    sent_at: string | null;
}

interface ParsedRow {
    uid: string;
    row_number: number;
    nama_usaha: string;
    location_name: string;
    location: string;
    responden_name: string;
    responden_phone: string;
    alasan_laporan: string;
    prices: Record<string, string>;
    filled_count: number;
    selected: boolean;
    sendStatus: 'pending' | 'sending' | 'success' | 'failed';
    sendMessage: string;
    httpStatus: number | null;
}

interface SyncedConsumerPriceRow {
    id: number;
    recorded_date: string;
    commodity_name: string;
    unit: string;
    market_name: string;
    price: number;
    updated_at: string;
}

interface PaginatedSyncedConsumerPrices {
    data: SyncedConsumerPriceRow[];
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    from: number | null;
    to: number | null;
}

interface BapanasHolidayItem {
    id: number;
    holiday_date: string;
    name: string;
    is_active: boolean;
}

interface HolidayStatusInfo {
    is_holiday: boolean;
    type: string | null;
    reason: string | null;
}

interface PageProps {
    setting: SettingInfo;
    markets?: MarketOption[];
    masterKomoditas: KomoditasMaster[];
    logs: PanelHargaLogItem[];
    availableLogMonths?: string[];
    syncedConsumerPrices?: PaginatedSyncedConsumerPrices;
    consumerPerPage?: number;
    holidays?: BapanasHolidayItem[];
    todayHolidayStatus?: HolidayStatusInfo;
    statistics: {
        total_logs: number;
        today_count: number;
        success_count: number;
        failed_count: number;
    };
}

function getXsrfToken(): string {
    const match = document.cookie
        .split('; ')
        .find((row) => row.startsWith('XSRF-TOKEN='));
    return match ? decodeURIComponent(match.split('=')[1] || '') : '';
}

function formatRupiah(val: string | number): string {
    const n = Number(val) || 0;
    return new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        maximumFractionDigits: 0,
    }).format(n);
}

const delay = (ms: number) => new Promise((resolve) => setTimeout(resolve, ms));

function formatMonthYearId(ym: string): string {
    const [y, m] = ym.split('-');
    const bulan = [
        'Januari',
        'Februari',
        'Maret',
        'April',
        'Mei',
        'Juni',
        'Juli',
        'Agustus',
        'September',
        'Oktober',
        'November',
        'Desember',
    ];
    const idx = Number(m) - 1;
    return `${bulan[idx] || m} ${y}`;
}

export default function PanelHargaIndex({
    setting,
    markets = [],
    masterKomoditas = [],
    logs: initialLogs = [],
    availableLogMonths = [],
    syncedConsumerPrices,
    consumerPerPage = 10,
    holidays = [],
    todayHolidayStatus = { is_holiday: false, type: null, reason: null },
    statistics: initialStats,
}: PageProps) {
    // =========================================================================
    // TABULASI FITUR PANEL HARGA (BAPANAS)
    // =========================================================================
    type PanelHargaTab =
        | 'sync-consumer'
        | 'auto-send'
        | 'holidays'
        | 'upload-excel'
        | 'logs';

    const [activeTab, setActiveTab] = useState<PanelHargaTab>(() => {
        if (typeof window !== 'undefined') {
            const sp = new URLSearchParams(window.location.search);
            const t = sp.get('tab');
            if (
                t === 'sync-consumer' ||
                t === 'auto-send' ||
                t === 'holidays' ||
                t === 'upload-excel' ||
                t === 'logs'
            ) {
                return t;
            }
            if (sp.has('consumer_page') || sp.has('consumer_per_page')) {
                return 'sync-consumer';
            }
        }
        return 'sync-consumer';
    });

    const handleSelectTab = (tab: PanelHargaTab) => {
        setActiveTab(tab);
        if (typeof window !== 'undefined') {
            const url = new URL(window.location.href);
            url.searchParams.set('tab', tab);
            window.history.replaceState({}, '', url.toString());
        }
    };

    // =========================================================================
    // KALENDER TANGGAL MERAH (ATURAN HARI KERJA 2027+)
    // =========================================================================
    const [newHolidayDate, setNewHolidayDate] = useState('2027-01-01');
    const [newHolidayName, setNewHolidayName] = useState('');
    const [isSavingHoliday, setIsSavingHoliday] = useState(false);
    const [syncHolidayYear, setSyncHolidayYear] = useState<number>(2027);
    const [isSyncingHolidays, setIsSyncingHolidays] = useState(false);

    const handleSyncHolidays = () => {
        setIsSyncingHolidays(true);
        router.post(
            '/panel-harga/holidays/sync',
            { year: syncHolidayYear },
            {
                preserveScroll: true,
                onSuccess: () => {
                    toast.success(
                        `Sinkronisasi hari libur nasional tahun ${syncHolidayYear} selesai.`
                    );
                },
                onError: (errs) => {
                    toast.error(
                        (errs as Record<string, string>)?.error ||
                            `Gagal menyinkronkan hari libur tahun ${syncHolidayYear}.`
                    );
                },
                onFinish: () => setIsSyncingHolidays(false),
            }
        );
    };

    const handleAddHoliday = (e: React.FormEvent) => {
        e.preventDefault();
        if (!newHolidayDate || !newHolidayName.trim()) {
            toast.error('Tanggal dan nama hari libur wajib diisi.');
            return;
        }
        setIsSavingHoliday(true);
        router.post(
            '/panel-harga/holidays',
            {
                holiday_date: newHolidayDate,
                name: newHolidayName.trim(),
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    toast.success('Tanggal merah berhasil ditambahkan.');
                    setNewHolidayName('');
                },
                onError: () => toast.error('Gagal menyimpan tanggal merah.'),
                onFinish: () => setIsSavingHoliday(false),
            }
        );
    };

    const handleToggleHoliday = (h: BapanasHolidayItem) => {
        router.post(
            `/panel-harga/holidays/${h.id}/toggle`,
            {},
            {
                preserveScroll: true,
                onSuccess: () => toast.success('Status tanggal merah diperbarui.'),
                onError: () => toast.error('Gagal mengubah status tanggal merah.'),
            }
        );
    };

    const handleDeleteHoliday = (h: BapanasHolidayItem) => {
        if (!window.confirm(`Hapus tanggal merah ${h.holiday_date} (${h.name})?`)) {
            return;
        }
        router.delete(`/panel-harga/holidays/${h.id}`, {
            preserveScroll: true,
            onSuccess: () => toast.success('Tanggal merah dihapus.'),
            onError: () => toast.error('Gagal menghapus tanggal merah.'),
        });
    };
    // =========================================================================
    // TOKEN SETTING MODAL STATE
    // =========================================================================
    const [tokenModalOpen, setTokenModalOpen] = useState(false);
    const [apiUrlInput, setApiUrlInput] = useState(setting.api_url);
    const [tokenInput, setTokenInput] = useState('');
    const [isSavingToken, setIsSavingToken] = useState(false);

    // =========================================================================
    // AUTO-SEND SCHEDULER STATE
    // =========================================================================
    const [autoSendEnabled, setAutoSendEnabled] = useState(
        setting.auto_send_enabled
    );
    const [autoStartTime, setAutoStartTime] = useState(
        setting.auto_send_start_time || '06:00'
    );
    const [autoEndTime, setAutoEndTime] = useState(
        setting.auto_send_end_time || '07:00'
    );
    const [autoCopyIfEmpty, setAutoCopyIfEmpty] = useState(
        setting.auto_copy_if_empty
    );
    const [isSavingAutoSend, setIsSavingAutoSend] = useState(false);
    const [isRerollingSchedule, setIsRerollingSchedule] = useState(false);

    // =========================================================================
    // AUTO-SYNC BAPANAS -> HARGA KONSUMEN STATE
    // =========================================================================
    const defaultMarketId = String(
        setting.auto_sync_market_id ||
            markets.find((m) => m.is_active)?.id ||
            markets[0]?.id ||
            ''
    );
    const [autoSyncEnabled, setAutoSyncEnabled] = useState(
        setting.auto_sync_consumer_enabled
    );
    const [autoSyncTime, setAutoSyncTime] = useState(
        setting.auto_sync_consumer_time || '08:30'
    );
    const [autoSyncMarketId, setAutoSyncMarketId] = useState(defaultMarketId);
    const [autoSyncProvinceId, setAutoSyncProvinceId] = useState(
        setting.auto_sync_province_id || '12'
    );
    const [syncStartDate, setSyncStartDate] = useState(() =>
        new Intl.DateTimeFormat('en-CA', {
            timeZone: 'Asia/Jakarta',
        }).format(new Date())
    );
    const [syncEndDate, setSyncEndDate] = useState(() =>
        new Intl.DateTimeFormat('en-CA', {
            timeZone: 'Asia/Jakarta',
        }).format(new Date())
    );
    const [isSavingAutoSync, setIsSavingAutoSync] = useState(false);
    const [isSyncingNow, setIsSyncingNow] = useState(false);
    const [lastSyncResult, setLastSyncResult] = useState<{
        message: string;
        items: Array<{ name: string; price: number; matched: boolean }>;
    } | null>(null);

    // =========================================================================
    // UPLOAD & PREVIEW STATE
    // =========================================================================
    const fileInputRef = useRef<HTMLInputElement | null>(null);
    const stopSendingRef = useRef(false);

    const [isParsing, setIsParsing] = useState(false);
    const [uploadedMeta, setUploadedMeta] = useState<{
        filename: string;
        sheet_name: string;
        skipped_count: number;
    } | null>(null);
    const [previewRows, setPreviewRows] = useState<ParsedRow[]>([]);
    const [expandedPreview, setExpandedPreview] = useState<
        Record<string, boolean>
    >({});

    const [isSending, setIsSending] = useState(false);
    const [sendProgress, setSendProgress] = useState<{
        current: number;
        total: number;
        currentName: string;
        success: number;
        failed: number;
    } | null>(null);

    // =========================================================================
    // LOGS STATE
    // =========================================================================
    const [logs, setLogs] = useState<PanelHargaLogItem[]>(initialLogs);
    const [stats, setStats] = useState(initialStats);
    const [logSearch, setLogSearch] = useState('');
    const [logStatusFilter, setLogStatusFilter] = useState<string>('ALL');
    const [logPage, setLogPage] = useState(1);
    const [logPerPage, setLogPerPage] = useState(10);
    const [detailLog, setDetailLog] = useState<PanelHargaLogItem | null>(null);
    const [retryingLogId, setRetryingLogId] = useState<number | null>(null);

    useEffect(() => {
        setLogs(initialLogs);
    }, [initialLogs]);

    useEffect(() => {
        setStats(initialStats);
    }, [initialStats]);

    useEffect(() => {
        setApiUrlInput(setting.api_url);
        setAutoSendEnabled(setting.auto_send_enabled);
        setAutoStartTime(setting.auto_send_start_time || '06:00');
        setAutoEndTime(setting.auto_send_end_time || '07:00');
        setAutoCopyIfEmpty(setting.auto_copy_if_empty);
        setAutoSyncEnabled(setting.auto_sync_consumer_enabled);
        setAutoSyncTime(setting.auto_sync_consumer_time || '08:30');
        if (setting.auto_sync_market_id) {
            setAutoSyncMarketId(String(setting.auto_sync_market_id));
        }
        setAutoSyncProvinceId(setting.auto_sync_province_id || '12');
    }, [setting]);

    useEffect(() => {
        setLogPage(1);
    }, [logSearch, logStatusFilter]);

    const filteredLogs = useMemo(() => {
        const q = logSearch.trim().toLowerCase();
        return logs.filter((l) => {
            if (logStatusFilter !== 'ALL' && l.status !== logStatusFilter) {
                return false;
            }
            if (!q) return true;
            return (
                l.nama_usaha.toLowerCase().includes(q) ||
                (l.location_name || '').toLowerCase().includes(q) ||
                l.batch_code.toLowerCase().includes(q) ||
                (l.response_message || '').toLowerCase().includes(q) ||
                l.user_name.toLowerCase().includes(q)
            );
        });
    }, [logs, logSearch, logStatusFilter]);

    const safeLogPage = Math.min(
        logPage,
        Math.max(1, Math.ceil(filteredLogs.length / logPerPage))
    );

    const paginatedLogs = useMemo(() => {
        const start = (safeLogPage - 1) * logPerPage;
        return filteredLogs.slice(start, start + logPerPage);
    }, [filteredLogs, safeLogPage, logPerPage]);

    const selectedPreviewRows = useMemo(
        () =>
            previewRows.filter(
                (r) => r.selected && r.sendStatus !== 'success'
            ),
        [previewRows]
    );

    const failedPreviewRows = useMemo(
        () => previewRows.filter((r) => r.sendStatus === 'failed'),
        [previewRows]
    );

    // =========================================================================
    // HANDLERS: TOKEN
    // =========================================================================
    const handleSaveToken = (e: React.FormEvent) => {
        e.preventDefault();
        if (!setting.has_token && !tokenInput.trim()) {
            toast.error('Silakan tempel Bearer Token terlebih dahulu.');
            return;
        }
        setIsSavingToken(true);
        router.post(
            '/panel-harga/token',
            {
                api_url: apiUrlInput.trim(),
                token: tokenInput.trim() || null,
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    toast.success(
                        'Token Panel Harga berhasil disimpan secara terenkripsi.'
                    );
                    setTokenInput('');
                    setTokenModalOpen(false);
                },
                onError: (errors) => {
                    const first = Object.values(errors)[0];
                    toast.error(
                        first ? String(first) : 'Gagal menyimpan pengaturan token.'
                    );
                },
                onFinish: () => setIsSavingToken(false),
            }
        );
    };

    const handleClearToken = () => {
        if (!window.confirm('Hapus token Bearer Panel Harga yang tersimpan?')) {
            return;
        }
        router.delete('/panel-harga/token', {
            preserveScroll: true,
            onSuccess: () => {
                toast.success('Token Panel Harga berhasil dihapus.');
                setTokenModalOpen(false);
            },
        });
    };

    const handleSaveAutoSend = (e: React.FormEvent) => {
        e.preventDefault();
        setIsSavingAutoSend(true);
        router.post(
            '/panel-harga/auto-send',
            {
                auto_send_enabled: autoSendEnabled,
                auto_send_start_time: autoStartTime,
                auto_send_end_time: autoEndTime,
                auto_copy_if_empty: autoCopyIfEmpty,
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    toast.success(
                        autoSendEnabled
                            ? 'Pengaturan kirim otomatis harian berhasil disimpan.'
                            : 'Kirim otomatis harian dinonaktifkan.'
                    );
                },
                onError: (errors) => {
                    const first = Object.values(errors)[0];
                    toast.error(
                        first
                            ? String(first)
                            : 'Gagal menyimpan pengaturan kirim otomatis.'
                    );
                },
                onFinish: () => setIsSavingAutoSend(false),
            }
        );
    };

    const handleRerollAutoSend = () => {
        setIsRerollingSchedule(true);
        router.post(
            '/panel-harga/auto-send/reroll',
            {},
            {
                preserveScroll: true,
                onSuccess: () => {
                    toast.success('Menit jadwal kirim otomatis berhasil diacak ulang.');
                },
                onError: (errors) => {
                    const first = Object.values(errors)[0];
                    toast.error(
                        first ? String(first) : 'Gagal mengacak ulang jadwal.'
                    );
                },
                onFinish: () => setIsRerollingSchedule(false),
            }
        );
    };

    const handleSaveAutoSyncConsumer = (e: React.FormEvent) => {
        e.preventDefault();
        setIsSavingAutoSync(true);
        router.post(
            '/panel-harga/auto-sync-consumer',
            {
                auto_sync_consumer_enabled: autoSyncEnabled,
                auto_sync_consumer_time: autoSyncTime,
                auto_sync_market_id: autoSyncMarketId
                    ? Number(autoSyncMarketId)
                    : null,
                auto_sync_province_id: autoSyncProvinceId.trim() || '12',
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    toast.success(
                        autoSyncEnabled
                            ? `Tarik otomatis ke Harga Konsumen aktif setiap hari pukul ${autoSyncTime} WIB.`
                            : 'Tarik otomatis ke Harga Konsumen dinonaktifkan.'
                    );
                },
                onError: (errors) => {
                    const first = Object.values(errors)[0];
                    toast.error(
                        first
                            ? String(first)
                            : 'Gagal menyimpan pengaturan tarik otomatis.'
                    );
                },
                onFinish: () => setIsSavingAutoSync(false),
            }
        );
    };

    const handleSyncConsumerNow = async () => {
        if (!setting.has_token) {
            toast.error('Atur Token Bearer terlebih dahulu.');
            setTokenModalOpen(true);
            return;
        }
        setIsSyncingNow(true);
        try {
            const res = await fetch('/panel-harga/sync-consumer-now', {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-XSRF-TOKEN': getXsrfToken(),
                },
                body: JSON.stringify({
                    start_date: syncStartDate,
                    end_date: syncEndDate,
                    market_id: autoSyncMarketId
                        ? Number(autoSyncMarketId)
                        : null,
                    province_id: autoSyncProvinceId.trim() || '12',
                }),
            });
            const data = await res.json();
            if (res.ok && data.ok) {
                toast.success(data.message);
                setLastSyncResult({
                    message: data.message,
                    items: data.items || [],
                });
                router.reload({ only: ['setting', 'syncedConsumerPrices'] });
            } else {
                toast.error(
                    data.message || 'Gagal menarik data dari API Bapanas.'
                );
            }
        } catch {
            toast.error('Kesalahan jaringan saat menarik data dari Bapanas.');
        } finally {
            setIsSyncingNow(false);
        }
    };

    // =========================================================================
    // HANDLERS: UPLOAD & PARSE EXCEL
    // =========================================================================
    const handleExcelUpload = async (
        e: React.ChangeEvent<HTMLInputElement>
    ) => {
        const file = e.target.files?.[0];
        if (!file) return;
        e.target.value = '';

        setIsParsing(true);
        const formData = new FormData();
        formData.append('file', file);

        try {
            const res = await fetch('/panel-harga/parse-excel', {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'X-XSRF-TOKEN': getXsrfToken(),
                },
                body: formData,
            });
            const data = await res.json();

            if (!res.ok) {
                toast.error(data.message || 'Gagal membaca file Excel.');
                return;
            }

            const rows: ParsedRow[] = (data.rows || []).map(
                (r: Omit<ParsedRow, 'uid' | 'selected' | 'sendStatus' | 'sendMessage' | 'httpStatus'>, idx: number) => ({
                    ...r,
                    uid: `row-${Date.now()}-${idx}`,
                    selected: true,
                    sendStatus: 'pending',
                    sendMessage: '',
                    httpStatus: null,
                })
            );

            setUploadedMeta({
                filename: data.filename,
                sheet_name: data.sheet_name,
                skipped_count: data.skipped_count || 0,
            });
            setPreviewRows(rows);
            setExpandedPreview({});
            setSendProgress(null);
            toast.success(
                `Berhasil memuat ${rows.length} baris pedagang dari ${data.filename}.`
            );
        } catch {
            toast.error('Terjadi kesalahan jaringan saat membaca file Excel.');
        } finally {
            setIsParsing(false);
        }
    };

    // =========================================================================
    // HANDLERS: KIRIM PER BARIS DENGAN PROGRESS & JEDA 1.5 DETIK
    // =========================================================================
    const runSendBatch = async (targetRows: ParsedRow[]) => {
        if (!setting.has_token) {
            toast.error(
                'Token Bearer belum diatur. Silakan buka Pengaturan Token terlebih dahulu.'
            );
            setTokenModalOpen(true);
            return;
        }
        if (targetRows.length === 0) {
            toast.error('Tidak ada baris yang dipilih untuk dikirim.');
            return;
        }

        if (
            !window.confirm(
                `Siap mengirim ${targetRows.length} data pedagang ke API Panel Harga Bapanas (jeda 1,5 detik/baris)?`
            )
        ) {
            return;
        }

        stopSendingRef.current = false;
        setIsSending(true);
        const batchCode = `PH-${new Date().toISOString().slice(0, 10).replace(/-/g, '')}-${String(Date.now()).slice(-4)}`;

        let successCount = 0;
        let failedCount = 0;

        for (let i = 0; i < targetRows.length; i++) {
            if (stopSendingRef.current) {
                toast.info(
                    `Pengiriman dihentikan di baris ${i + 1}/${targetRows.length}.`
                );
                break;
            }

            const row = targetRows[i];
            setSendProgress({
                current: i + 1,
                total: targetRows.length,
                currentName: row.nama_usaha,
                success: successCount,
                failed: failedCount,
            });

            setPreviewRows((prev) =>
                prev.map((item) =>
                    item.uid === row.uid
                        ? { ...item, sendStatus: 'sending', sendMessage: 'Mengirim...' }
                        : item
                )
            );

            try {
                const res = await fetch('/panel-harga/send-row', {
                    method: 'POST',
                    headers: {
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                        'X-XSRF-TOKEN': getXsrfToken(),
                    },
                    body: JSON.stringify({
                        batch_code: batchCode,
                        nama_usaha: row.nama_usaha,
                        location_name: row.location_name,
                        location: row.location,
                        responden_name: row.responden_name,
                        responden_phone: row.responden_phone,
                        alasan_laporan: row.alasan_laporan,
                        prices: row.prices,
                    }),
                });

                const data = await res.json();
                const isOk = Boolean(res.ok && data.ok);

                if (isOk) {
                    successCount++;
                } else {
                    failedCount++;
                }

                setPreviewRows((prev) =>
                    prev.map((item) =>
                        item.uid === row.uid
                            ? {
                                  ...item,
                                  sendStatus: isOk ? 'success' : 'failed',
                                  sendMessage:
                                      data.message ||
                                      (isOk ? 'Terkirim' : 'Gagal mengirim'),
                                  httpStatus: data.http_status ?? res.status,
                              }
                            : item
                    )
                );

                if (data.log) {
                    setLogs((prev) => [data.log, ...prev]);
                    setStats((prev) => ({
                        total_logs: prev.total_logs + 1,
                        today_count: prev.today_count + 1,
                        success_count: prev.success_count + (isOk ? 1 : 0),
                        failed_count: prev.failed_count + (isOk ? 0 : 1),
                    }));
                }
            } catch {
                failedCount++;
                setPreviewRows((prev) =>
                    prev.map((item) =>
                        item.uid === row.uid
                            ? {
                                  ...item,
                                  sendStatus: 'failed',
                                  sendMessage: 'Gagal terhubung ke server Laravel.',
                                  httpStatus: null,
                              }
                            : item
                    )
                );
            }

            setSendProgress({
                current: i + 1,
                total: targetRows.length,
                currentName: row.nama_usaha,
                success: successCount,
                failed: failedCount,
            });

            if (i < targetRows.length - 1 && !stopSendingRef.current) {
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
    // HANDLERS: RETRY & DELETE LOG
    // =========================================================================
    const handleRetryLog = async (log: PanelHargaLogItem) => {
        setRetryingLogId(log.id);
        try {
            const res = await fetch(`/panel-harga/logs/${log.id}/retry`, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'X-XSRF-TOKEN': getXsrfToken(),
                },
            });
            const data = await res.json();
            if (data.log) {
                setLogs((prev) =>
                    prev.map((item) => (item.id === log.id ? data.log : item))
                );
            }
            if (res.ok && data.ok) {
                toast.success(`Kirim ulang "${log.nama_usaha}" berhasil!`);
                if (log.status === 'failed') {
                    setStats((prev) => ({
                        ...prev,
                        success_count: prev.success_count + 1,
                        failed_count: Math.max(0, prev.failed_count - 1),
                    }));
                }
            } else {
                toast.error(
                    data.message || `Kirim ulang "${log.nama_usaha}" gagal.`
                );
            }
        } catch {
            toast.error('Gagal melakukan kirim ulang.');
        } finally {
            setRetryingLogId(null);
        }
    };

    const handleDeleteLog = (log: PanelHargaLogItem) => {
        if (
            !window.confirm(
                `Hapus riwayat log pengiriman "${log.nama_usaha}" (${log.batch_code})?`
            )
        ) {
            return;
        }
        router.delete(`/panel-harga/logs/${log.id}`, {
            preserveScroll: true,
            onSuccess: () => {
                toast.success('Riwayat log berhasil dihapus.');
            },
        });
    };

    const [bulkDeleteModalOpen, setBulkDeleteModalOpen] = useState(false);
    const [bulkDeleteMonth, setBulkDeleteMonth] = useState<string>(
        availableLogMonths[0] || new Date().toISOString().slice(0, 7)
    );
    const [bulkDeleteStatus, setBulkDeleteStatus] = useState<
        'ALL' | 'success' | 'failed'
    >('ALL');
    const [isDeletingBulk, setIsDeletingBulk] = useState(false);

    const handleOpenBulkDeleteModal = () => {
        if (availableLogMonths.length > 0 && !availableLogMonths.includes(bulkDeleteMonth)) {
            setBulkDeleteMonth(availableLogMonths[0]);
        }
        setBulkDeleteStatus('ALL');
        setBulkDeleteModalOpen(true);
    };

    const handleConfirmBulkDeleteMonthly = () => {
        if (!bulkDeleteMonth) {
            toast.error('Silakan pilih bulan yang akan dihapus.');
            return;
        }
        setIsDeletingBulk(true);
        router.delete('/panel-harga/logs-bulk/monthly', {
            data: {
                month: bulkDeleteMonth,
                status: bulkDeleteStatus,
            },
            preserveScroll: true,
            onSuccess: () => {
                toast.success(
                    `Riwayat log bulan ${formatMonthYearId(bulkDeleteMonth)} berhasil dihapus.`
                );
                setBulkDeleteModalOpen(false);
            },
            onError: (errors) => {
                const firstErr = Object.values(errors)[0];
                toast.error(
                    firstErr
                        ? String(firstErr)
                        : 'Gagal menghapus riwayat log bulanan.'
                );
            },
            onFinish: () => setIsDeletingBulk(false),
        });
    };

    const allSelected =
        previewRows.length > 0 &&
        previewRows.every((r) => r.selected || r.sendStatus === 'success');

    return (
        <>
            <Head title="Panel Harga Pangan (Bapanas) - DKPP Indramayu" />

            <div className="flex flex-1 flex-col gap-5 p-4 md:p-6">
                {/* HEADER */}
                <AdminMiniHero
                    icon={<FileSpreadsheet className="h-5 w-5" />}
                    title="Panel Harga Pangan (Bapanas)"
                    subtitle="Import Excel, preview data pedagang, kirim per baris ke API Panel Harga Badan Pangan Nasional, dan pantau riwayat log."
                    actions={
                        <>
                            <Button
                                type="button"
                                variant="outline"
                                asChild
                                className="h-9 gap-1.5 rounded-xl px-3.5 text-xs font-bold border-white/25 bg-white/10 text-white hover:bg-white/20 hover:text-white"
                            >
                                <a href="/panel-harga/template">
                                    <Download className="size-4" />
                                    Download Template Excel
                                </a>
                            </Button>
                            <Button
                                type="button"
                                onClick={() => setTokenModalOpen(true)}
                                className="h-9 gap-1.5 rounded-xl px-4 bg-white text-[#006565] text-xs font-extrabold shadow-sm hover:bg-emerald-50 cursor-pointer sm:ml-auto"
                            >
                                <KeyRound className="size-4" />
                                Pengaturan Token
                            </Button>
                        </>
                    }
                />

                {/* KPI CARDS */}
                <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    <div className="rounded-2xl border border-teal-200/70 bg-gradient-to-br from-white via-teal-50/30 to-emerald-50/40 px-4 py-3 shadow-2xs dark:border-teal-900/60 dark:from-neutral-900">
                        <div className="flex items-center gap-3">
                            <div className="flex size-10 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-[#006565] to-teal-600 text-white shadow-xs">
                                <ShieldCheck className="size-4.5" />
                            </div>
                            <div className="min-w-0 flex-1">
                                <div className="text-[10.5px] font-bold tracking-wider text-teal-700/80 uppercase">
                                    Status Token Bearer
                                </div>
                                <div className="mt-0.5 flex items-center gap-1.5">
                                    {!setting.has_token ? (
                                        <Badge className="bg-amber-100 text-[11px] font-bold text-amber-800">
                                            Belum Diatur
                                        </Badge>
                                    ) : setting.token_is_expired ? (
                                        <Badge className="bg-red-100 text-[11px] font-bold text-red-800">
                                            Kedaluwarsa
                                        </Badge>
                                    ) : (
                                        <Badge className="bg-emerald-100 text-[11px] font-bold text-emerald-800">
                                            Terenkripsi &amp; Aktif
                                        </Badge>
                                    )}
                                </div>
                                <p className="mt-1 truncate text-[11px] text-neutral-500">
                                    {setting.token_expires_at
                                        ? `Berlaku s/d ${setting.token_expires_at}`
                                        : setting.has_token
                                          ? setting.token_masked
                                          : 'Klik Pengaturan Token'}
                                </p>
                            </div>
                        </div>
                    </div>

                    <div className="rounded-2xl border border-sky-200/70 bg-gradient-to-br from-white via-sky-50/30 to-blue-50/30 px-4 py-3 shadow-2xs dark:border-sky-900/60 dark:from-neutral-900">
                        <div className="flex items-center gap-3">
                            <div className="flex size-10 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-sky-600 to-blue-600 text-white shadow-xs">
                                <Clock className="size-4.5" />
                            </div>
                            <div className="min-w-0 flex-1">
                                <div className="text-[10.5px] font-bold tracking-wider text-sky-700/80 uppercase">
                                    Dikirim Hari Ini
                                </div>
                                <div className="mt-0.5 text-lg font-extrabold text-sky-800 dark:text-sky-300">
                                    {stats.today_count} Pedagang
                                </div>
                                <p className="mt-0.5 truncate text-[11px] text-neutral-500">
                                    Total riwayat: {stats.total_logs} log
                                </p>
                            </div>
                        </div>
                    </div>

                    <div className="rounded-2xl border border-emerald-200/70 bg-gradient-to-br from-white via-emerald-50/30 to-teal-50/30 px-4 py-3 shadow-2xs dark:border-emerald-900/60 dark:from-neutral-900">
                        <div className="flex items-center gap-3">
                            <div className="flex size-10 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-emerald-600 to-teal-500 text-white shadow-xs">
                                <CheckCircle2 className="size-4.5" />
                            </div>
                            <div className="min-w-0 flex-1">
                                <div className="text-[10.5px] font-bold tracking-wider text-emerald-700/80 uppercase">
                                    Pengiriman Sukses
                                </div>
                                <div className="mt-0.5 text-lg font-extrabold text-emerald-800 dark:text-emerald-300">
                                    {stats.success_count} Data
                                </div>
                                <p className="mt-0.5 truncate text-[11px] text-neutral-500">
                                    Diterima API Panel Harga
                                </p>
                            </div>
                        </div>
                    </div>

                    <div className="rounded-2xl border border-rose-200/70 bg-gradient-to-br from-white via-rose-50/30 to-red-50/30 px-4 py-3 shadow-2xs dark:border-rose-900/60 dark:from-neutral-900">
                        <div className="flex items-center gap-3">
                            <div className="flex size-10 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-rose-600 to-red-500 text-white shadow-xs">
                                <XCircle className="size-4.5" />
                            </div>
                            <div className="min-w-0 flex-1">
                                <div className="text-[10.5px] font-bold tracking-wider text-rose-700/80 uppercase">
                                    Pengiriman Gagal
                                </div>
                                <div className="mt-0.5 text-lg font-extrabold text-rose-800 dark:text-rose-300">
                                    {stats.failed_count} Data
                                </div>
                                <p className="mt-0.5 truncate text-[11px] text-neutral-500">
                                    Dapat dikirim ulang dari log
                                </p>
                            </div>
                        </div>
                    </div>
                </div>

                {/* ALERT TOKEN BELUM DIATUR / EXPIRED */}
                {(!setting.has_token || setting.token_is_expired) && (
                    <div className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-amber-300 bg-amber-50 px-4 py-3 text-xs text-amber-900 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-200">
                        <div className="flex items-center gap-2.5">
                            <AlertTriangle className="size-4 shrink-0 text-amber-600" />
                            <span>
                                {!setting.has_token
                                    ? 'Token Bearer Panel Harga belum disimpan. Simpan token terlebih dahulu agar pengiriman ke API Bapanas dapat berjalan.'
                                    : `Token Bearer yang tersimpan sudah melewati masa berlaku (${setting.token_expires_at}). Silakan perbarui token.`}
                            </span>
                        </div>
                        <Button
                            type="button"
                            size="sm"
                            onClick={() => setTokenModalOpen(true)}
                            className="h-8 bg-amber-600 text-xs font-bold text-white hover:bg-amber-700"
                        >
                            Atur Token Sekarang
                        </Button>
                    </div>
                )}

                {/* TABULASI FITUR PANEL HARGA PANGAN (BAPANAS) */}
                <div className="flex items-center gap-1.5 overflow-x-auto rounded-2xl border border-slate-200/90 bg-white p-1.5 shadow-2xs dark:border-neutral-800 dark:bg-neutral-900">
                    {(
                        [
                            {
                                id: 'sync-consumer' as const,
                                label: 'Sync Harga Konsumen',
                                icon: Download,
                                dot: setting.auto_sync_consumer_enabled,
                                count: null as number | null,
                            },
                            {
                                id: 'auto-send' as const,
                                label: 'Kirim Otomatis Harian',
                                icon: Clock,
                                dot: setting.auto_send_enabled,
                                count: null as number | null,
                            },
                            {
                                id: 'holidays' as const,
                                label: 'Tanggal Merah (2027+)',
                                icon: Calendar,
                                dot: todayHolidayStatus.is_holiday,
                                count: holidays.filter((h) => h.is_active).length,
                            },
                            {
                                id: 'upload-excel' as const,
                                label: 'Upload & Kirim Excel',
                                icon: FileSpreadsheet,
                                dot: false,
                                count: null as number | null,
                            },
                            {
                                id: 'logs' as const,
                                label: 'Riwayat Log',
                                icon: Send,
                                dot: false,
                                count: logs.length,
                            },
                        ] as const
                    ).map((tab) => {
                        const Icon = tab.icon;
                        const isActive = activeTab === tab.id;
                        return (
                            <button
                                key={tab.id}
                                type="button"
                                onClick={() => handleSelectTab(tab.id)}
                                className={`inline-flex shrink-0 items-center gap-2 rounded-xl px-3.5 py-2 text-xs font-bold transition-all cursor-pointer ${
                                    isActive
                                        ? 'bg-[#006565] text-white shadow-xs'
                                        : 'text-neutral-600 hover:bg-neutral-100 hover:text-neutral-900 dark:text-neutral-300 dark:hover:bg-neutral-800'
                                }`}
                            >
                                <Icon className="size-3.5 shrink-0" />
                                <span className="whitespace-nowrap">{tab.label}</span>
                                {tab.dot && (
                                    <span
                                        className={`size-2 rounded-full ${
                                            isActive
                                                ? 'bg-emerald-300'
                                                : tab.id === 'holidays'
                                                  ? 'bg-rose-500'
                                                  : 'bg-emerald-500'
                                        }`}
                                    />
                                )}
                                {tab.count !== null && (
                                    <span
                                        className={`rounded-full px-1.5 py-0.5 text-[10px] font-extrabold ${
                                            isActive
                                                ? 'bg-white/20 text-white'
                                                : 'bg-neutral-100 text-neutral-700 dark:bg-neutral-800 dark:text-neutral-300'
                                        }`}
                                    >
                                        {tab.count}
                                    </span>
                                )}
                            </button>
                        );
                    })}
                </div>

                {/* CARD 0: KIRIM OTOMATIS HARIAN (RANDOM 06:00-07:00 WIB) */}
                {activeTab === 'auto-send' && (
                <Card className="border-teal-200/80 bg-gradient-to-br from-white via-teal-50/20 to-sky-50/20 shadow-xs dark:border-teal-900/60 dark:from-neutral-900">
                    <CardHeader className="border-b border-neutral-100 pb-3 dark:border-neutral-800">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <div className="flex items-center gap-2.5">
                                <div className="flex size-8 items-center justify-center rounded-lg bg-[#006565] text-white">
                                    <Clock className="size-4" />
                                </div>
                                <div>
                                    <CardTitle className="text-sm font-extrabold text-[#006565] dark:text-teal-300">
                                        Kirim Otomatis Harian (Menit Acak WIB)
                                    </CardTitle>
                                    <p className="text-[11px] text-neutral-500">
                                        Otomatis mengirim data dari tabel <strong>Harga Pangan</strong> ke API Bapanas tiap hari pada menit acak (dengan jeda adaptif 30 detik–2 menit/pedagang sesuai jumlah komoditi).
                                    </p>
                                </div>
                            </div>
                            <Badge
                                className={
                                    setting.auto_send_enabled
                                        ? 'bg-emerald-100 text-xs font-bold text-emerald-800'
                                        : 'bg-neutral-100 text-xs font-bold text-neutral-600'
                                }
                            >
                                {setting.auto_send_enabled
                                    ? 'Aktif'
                                    : 'Nonaktif'}
                            </Badge>
                        </div>
                    </CardHeader>

                    <CardContent className="p-4">
                        <form
                            onSubmit={handleSaveAutoSend}
                            className="flex flex-col gap-4"
                        >
                            <div className="grid gap-3 md:grid-cols-12 md:items-end">
                                <div className="md:col-span-3">
                                    <label className="flex cursor-pointer items-center gap-2.5 rounded-lg border bg-white px-3 py-2 text-xs font-bold dark:bg-neutral-900">
                                        <Checkbox
                                            checked={autoSendEnabled}
                                            onCheckedChange={(c) =>
                                                setAutoSendEnabled(Boolean(c))
                                            }
                                        />
                                        <span>Aktifkan Kirim Otomatis</span>
                                    </label>
                                </div>

                                <div className="grid grid-cols-2 gap-2 md:col-span-4">
                                    <div className="space-y-1">
                                        <Label className="text-[11px] font-bold">
                                            Jam Mulai (WIB)
                                        </Label>
                                        <Input
                                            type="time"
                                            value={autoStartTime}
                                            onChange={(e) =>
                                                setAutoStartTime(e.target.value)
                                            }
                                            className="h-9 bg-white text-xs dark:bg-neutral-900"
                                        />
                                    </div>
                                    <div className="space-y-1">
                                        <Label className="text-[11px] font-bold">
                                            Jam Selesai (WIB)
                                        </Label>
                                        <Input
                                            type="time"
                                            value={autoEndTime}
                                            onChange={(e) =>
                                                setAutoEndTime(e.target.value)
                                            }
                                            className="h-9 bg-white text-xs dark:bg-neutral-900"
                                        />
                                    </div>
                                </div>

                                <div className="md:col-span-3">
                                    <label className="flex cursor-pointer items-center gap-2 rounded-lg border bg-white px-3 py-2 text-[11px] font-medium dark:bg-neutral-900">
                                        <Checkbox
                                            checked={autoCopyIfEmpty}
                                            onCheckedChange={(c) =>
                                                setAutoCopyIfEmpty(Boolean(c))
                                            }
                                        />
                                        <span>
                                            Auto-salin hari sebelumnya jika kosong
                                        </span>
                                    </label>
                                </div>

                                <div className="md:col-span-2">
                                    <Button
                                        type="submit"
                                        disabled={isSavingAutoSend}
                                        className="h-9 w-full bg-[#006565] text-xs font-bold text-white hover:bg-[#005252]"
                                    >
                                        {isSavingAutoSend && (
                                            <Loader2 className="mr-1.5 size-3.5 animate-spin" />
                                        )}
                                        Simpan Jadwal
                                    </Button>
                                </div>
                            </div>

                            <div className="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-teal-200/70 bg-white/80 px-3.5 py-2.5 text-xs dark:border-neutral-800 dark:bg-neutral-900/70">
                                <div className="space-y-0.5">
                                    <div>
                                        <span className="text-neutral-500">
                                            Jadwal acak berikutnya:
                                        </span>{' '}
                                        <strong className="font-mono text-[#006565] dark:text-teal-300">
                                            {setting.auto_send_enabled &&
                                            setting.next_auto_send_at
                                                ? setting.next_auto_send_at
                                                : 'Tidak terjadwal (nonaktif)'}
                                        </strong>
                                    </div>
                                    {setting.last_auto_send_summary && (
                                        <div className="text-[11px] text-neutral-500">
                                            Eksekusi terakhir (
                                            {setting.last_auto_send_at}):{' '}
                                            <span className="font-medium text-neutral-700 dark:text-neutral-300">
                                                {setting.last_auto_send_summary}
                                            </span>
                                        </div>
                                    )}
                                </div>

                                {setting.auto_send_enabled && (
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="outline"
                                        disabled={isRerollingSchedule}
                                        onClick={handleRerollAutoSend}
                                        className="h-8 gap-1.5 border-teal-300 text-xs font-bold text-[#006565] hover:bg-teal-50"
                                    >
                                        {isRerollingSchedule ? (
                                            <Loader2 className="size-3.5 animate-spin" />
                                        ) : (
                                            <RefreshCw className="size-3.5" />
                                        )}
                                        Acak Ulang Menit
                                    </Button>
                                )}
                            </div>

                            <div className="text-[11px] text-neutral-500">
                                Pastikan cron server aktif menjalankan{' '}
                                <code className="rounded bg-neutral-100 px-1.5 py-0.5 font-mono text-[10.5px] text-neutral-800 dark:bg-neutral-800 dark:text-neutral-200">
                                    * * * * * php artisan schedule:run
                                </code>{' '}
                                setiap menit agar jadwal otomatis dieksekusi tepat waktu.
                            </div>
                        </form>
                    </CardContent>
                </Card>
                )}

                {/* CARD 0A2: KALENDER TANGGAL MERAH & ATURAN HARI KERJA 2027+ */}
                {activeTab === 'holidays' && (
                <Card className="border-rose-200/80 bg-gradient-to-br from-white via-rose-50/20 to-amber-50/20 shadow-xs dark:border-rose-900/60 dark:from-neutral-900">
                    <CardHeader className="border-b border-neutral-100 pb-3 dark:border-neutral-800">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <div className="flex items-center gap-2.5">
                                <div className="flex size-8 items-center justify-center rounded-lg bg-rose-700 text-white">
                                    <Calendar className="size-4" />
                                </div>
                                <div>
                                    <CardTitle className="text-sm font-extrabold text-rose-900 dark:text-rose-300">
                                        Kalender Tanggal Merah &amp; Hari Libur Bapanas (Mulai 2027)
                                    </CardTitle>
                                    <p className="text-[11px] text-neutral-500">
                                        Mulai tahun 2027, pengiriman ke API Bapanas hanya dilakukan pada <strong>hari kerja (Senin&ndash;Jumat)</strong>. Pada <strong>Sabtu, Minggu, dan Tanggal Merah</strong>, pengiriman otomatis &amp; manual diblokir penuh dan harga komoditas tetap dibiarkan mengikuti hari kerja sebelumnya.
                                    </p>
                                </div>
                            </div>
                            <Badge
                                className={
                                    todayHolidayStatus.is_holiday
                                        ? 'bg-rose-100 text-xs font-bold text-rose-800'
                                        : 'bg-emerald-100 text-xs font-bold text-emerald-800'
                                }
                            >
                                {todayHolidayStatus.is_holiday
                                    ? `Hari Ini Libur: ${todayHolidayStatus.reason}`
                                    : 'Hari Ini: Hari Kerja (Boleh Kirim)'}
                            </Badge>
                        </div>
                    </CardHeader>

                    <CardContent className="space-y-4 p-4">
                        {/* Bar Sinkronisasi Otomatis Hari Libur Nasional (SKB 3 Menteri) */}
                        <div className="flex flex-wrap items-center justify-between gap-2.5 rounded-xl border border-rose-200/80 bg-white/90 px-3.5 py-2.5 dark:border-rose-900/50 dark:bg-neutral-900/80">
                            <div className="text-[11px] text-neutral-600 dark:text-neutral-300">
                                <strong className="text-rose-900 dark:text-rose-300">
                                    Sinkron Otomatis Libur Nasional &amp; Cuti Bersama (SKB 3 Menteri):
                                </strong>{' '}
                                Tarik daftar tanggal merah berdasarkan tahun tanpa menghapus tanggal manual yang sudah ditambahkan.
                            </div>
                            <div className="flex items-center gap-2">
                                <select
                                    value={syncHolidayYear}
                                    onChange={(e) => setSyncHolidayYear(Number(e.target.value))}
                                    disabled={isSyncingHolidays}
                                    className="h-8 rounded-lg border border-neutral-200 bg-white px-2.5 text-xs font-bold text-neutral-800 dark:border-neutral-700 dark:bg-neutral-900 dark:text-neutral-100"
                                >
                                    {[2026, 2027, 2028, 2029, 2030].map((yr) => (
                                        <option key={yr} value={yr}>
                                            Tahun {yr}
                                        </option>
                                    ))}
                                </select>
                                <Button
                                    type="button"
                                    size="sm"
                                    disabled={isSyncingHolidays}
                                    onClick={handleSyncHolidays}
                                    className="h-8 gap-1.5 bg-[#006565] text-xs font-bold text-white hover:bg-[#005252]"
                                >
                                    {isSyncingHolidays ? (
                                        <Loader2 className="size-3.5 animate-spin" />
                                    ) : (
                                        <RefreshCw className="size-3.5" />
                                    )}
                                    Sinkron Libur Nasional
                                </Button>
                            </div>
                        </div>

                        <form
                            onSubmit={handleAddHoliday}
                            className="grid gap-2.5 sm:grid-cols-12 sm:items-end"
                        >
                            <div className="space-y-1 sm:col-span-3">
                                <Label className="text-[11px] font-bold">
                                    Tanggal Merah
                                </Label>
                                <Input
                                    type="date"
                                    value={newHolidayDate}
                                    onChange={(e) => setNewHolidayDate(e.target.value)}
                                    required
                                    className="h-9 bg-white text-xs dark:bg-neutral-900"
                                />
                            </div>
                            <div className="space-y-1 sm:col-span-6">
                                <Label className="text-[11px] font-bold">
                                    Keterangan Hari Libur / Cuti Bersama
                                </Label>
                                <Input
                                    type="text"
                                    placeholder="Contoh: Cuti Bersama Idul Fitri 1448 H"
                                    value={newHolidayName}
                                    onChange={(e) => setNewHolidayName(e.target.value)}
                                    required
                                    className="h-9 bg-white text-xs dark:bg-neutral-900"
                                />
                            </div>
                            <div className="sm:col-span-3">
                                <Button
                                    type="submit"
                                    disabled={isSavingHoliday}
                                    className="h-9 w-full bg-rose-700 text-xs font-bold text-white hover:bg-rose-800"
                                >
                                    {isSavingHoliday && (
                                        <Loader2 className="mr-1.5 size-3.5 animate-spin" />
                                    )}
                                    Tambah Tanggal Merah
                                </Button>
                            </div>
                        </form>

                        <div className="max-h-56 overflow-y-auto rounded-lg border border-neutral-200 bg-white dark:border-neutral-800 dark:bg-neutral-900">
                            <table className="w-full text-left text-xs">
                                <thead className="sticky top-0 bg-neutral-50 text-[11px] font-bold text-neutral-600 dark:bg-neutral-800 dark:text-neutral-300">
                                    <tr className="border-b">
                                        <th className="px-3 py-2">Tanggal</th>
                                        <th className="px-3 py-2">Keterangan Hari Libur</th>
                                        <th className="px-3 py-2 text-center">Status</th>
                                        <th className="px-3 py-2 text-right">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-neutral-100 dark:divide-neutral-800">
                                    {holidays.length === 0 ? (
                                        <tr>
                                            <td
                                                colSpan={4}
                                                className="px-3 py-4 text-center text-neutral-400"
                                            >
                                                Belum ada daftar tanggal merah.
                                            </td>
                                        </tr>
                                    ) : (
                                        holidays.map((h) => (
                                            <tr key={h.id} className="hover:bg-neutral-50/70 dark:hover:bg-neutral-800/40">
                                                <td className="px-3 py-1.5 font-mono font-bold text-neutral-800 dark:text-neutral-200 whitespace-nowrap">
                                                    {h.holiday_date}
                                                </td>
                                                <td className="px-3 py-1.5 text-neutral-700 dark:text-neutral-300">
                                                    {h.name}
                                                </td>
                                                <td className="px-3 py-1.5 text-center">
                                                    <button
                                                        type="button"
                                                        onClick={() => handleToggleHoliday(h)}
                                                        className={`rounded-full px-2 py-0.5 text-[10px] font-bold cursor-pointer ${
                                                            h.is_active
                                                                ? 'bg-rose-100 text-rose-800 hover:bg-rose-200'
                                                                : 'bg-neutral-100 text-neutral-500 hover:bg-neutral-200'
                                                        }`}
                                                    >
                                                        {h.is_active ? 'Aktif' : 'Nonaktif'}
                                                    </button>
                                                </td>
                                                <td className="px-3 py-1.5 text-right">
                                                    <Button
                                                        type="button"
                                                        size="sm"
                                                        variant="ghost"
                                                        onClick={() => handleDeleteHoliday(h)}
                                                        className="h-7 px-2 text-rose-600 hover:bg-rose-50 hover:text-rose-700"
                                                    >
                                                        <Trash2 className="size-3.5" />
                                                    </Button>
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

                {/* CARD 0B: TARIK & SINKRONKAN RATA-RATA BAPANAS -> HARGA KONSUMEN */}
                {activeTab === 'sync-consumer' && (
                <Card className="border-sky-200/80 bg-gradient-to-br from-white via-sky-50/20 to-teal-50/20 shadow-xs dark:border-sky-900/60 dark:from-neutral-900">
                    <CardHeader className="border-b border-neutral-100 pb-3 dark:border-neutral-800">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <div className="flex items-center gap-2.5">
                                <div className="flex size-8 items-center justify-center rounded-lg bg-sky-700 text-white">
                                    <Download className="size-4" />
                                </div>
                                <div>
                                    <CardTitle className="text-sm font-extrabold text-sky-900 dark:text-sky-300">
                                        Tarik Rata-Rata Bapanas &rarr; Database Harga Konsumen
                                    </CardTitle>
                                    <p className="text-[11px] text-neutral-500">
                                        Menarik <code>data_rata_rata</code> dari API Panel Harga Bapanas dan otomatis menyimpannya ke tabel <strong>Harga Konsumen</strong> DKPP.
                                    </p>
                                </div>
                            </div>
                            <Badge
                                className={
                                    setting.auto_sync_consumer_enabled
                                        ? 'bg-emerald-100 text-xs font-bold text-emerald-800'
                                        : 'bg-neutral-100 text-xs font-bold text-neutral-600'
                                }
                            >
                                {setting.auto_sync_consumer_enabled
                                    ? `Auto ${setting.auto_sync_consumer_time} WIB`
                                    : 'Auto Nonaktif'}
                            </Badge>
                        </div>
                    </CardHeader>

                    <CardContent className="space-y-4 p-4">
                        {/* Pengaturan Auto Sync Harian */}
                        <form
                            onSubmit={handleSaveAutoSyncConsumer}
                            className="grid gap-3 md:grid-cols-12 md:items-end"
                        >
                            <div className="md:col-span-3">
                                <label className="flex cursor-pointer items-center gap-2.5 rounded-lg border bg-white px-3 py-2 text-xs font-bold dark:bg-neutral-900">
                                    <Checkbox
                                        checked={autoSyncEnabled}
                                        onCheckedChange={(c) =>
                                            setAutoSyncEnabled(Boolean(c))
                                        }
                                    />
                                    <span>Tarik Otomatis Harian</span>
                                </label>
                            </div>

                            <div className="space-y-1 md:col-span-2">
                                <Label className="text-[11px] font-bold">
                                    Jam Tarik (WIB)
                                </Label>
                                <Input
                                    type="time"
                                    value={autoSyncTime}
                                    onChange={(e) =>
                                        setAutoSyncTime(e.target.value)
                                    }
                                    className="h-9 bg-white text-xs dark:bg-neutral-900"
                                />
                            </div>

                            <div className="space-y-1 md:col-span-3">
                                <Label className="text-[11px] font-bold">
                                    Pasar Tujuan (Harga Konsumen)
                                </Label>
                                <Select
                                    value={autoSyncMarketId}
                                    onValueChange={setAutoSyncMarketId}
                                >
                                    <SelectTrigger className="h-9 bg-white text-xs dark:bg-neutral-900">
                                        <SelectValue placeholder="Pilih Pasar..." />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {markets.map((m) => (
                                            <SelectItem
                                                key={m.id}
                                                value={String(m.id)}
                                            >
                                                {m.name}
                                                {m.is_active ? ' (Aktif)' : ''}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>

                            <div className="space-y-1 md:col-span-2">
                                <Label className="text-[11px] font-bold">
                                    Province ID
                                </Label>
                                <Input
                                    type="text"
                                    value={autoSyncProvinceId}
                                    onChange={(e) =>
                                        setAutoSyncProvinceId(e.target.value)
                                    }
                                    placeholder="12"
                                    className="h-9 bg-white font-mono text-xs dark:bg-neutral-900"
                                />
                            </div>

                            <div className="md:col-span-2">
                                <Button
                                    type="submit"
                                    disabled={isSavingAutoSync}
                                    className="h-9 w-full bg-sky-700 text-xs font-bold text-white hover:bg-sky-800"
                                >
                                    {isSavingAutoSync && (
                                        <Loader2 className="mr-1.5 size-3.5 animate-spin" />
                                    )}
                                    Simpan Auto
                                </Button>
                            </div>
                        </form>

                        {/* Tarik Manual 1-Klik */}
                        <div className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-sky-200/70 bg-white/80 px-3.5 py-2.5 text-xs dark:border-neutral-800 dark:bg-neutral-900/70">
                            <div className="space-y-0.5">
                                <div className="font-bold text-neutral-800 dark:text-neutral-200">
                                    Tarik Manual Sekarang (Per Tanggal)
                                </div>
                                {setting.last_auto_sync_summary ? (
                                    <div className="text-[11px] text-neutral-500">
                                        Sinkronisasi terakhir (
                                        {setting.last_auto_sync_at}):{' '}
                                        <span className="font-medium text-neutral-700 dark:text-neutral-300">
                                            {setting.last_auto_sync_summary}
                                        </span>
                                    </div>
                                ) : (
                                    <div className="text-[11px] text-neutral-500">
                                        Pilih rentang tanggal (maks. 31 hari) lalu klik tombol untuk menarik rata-rata dari Bapanas langsung ke Harga Konsumen.
                                    </div>
                                )}
                            </div>

                            <div className="flex flex-wrap items-center gap-2">
                                <Input
                                    type="date"
                                    value={syncStartDate}
                                    onChange={(e) =>
                                        setSyncStartDate(e.target.value)
                                    }
                                    className="h-8 w-36 bg-white text-xs dark:bg-neutral-900"
                                    title="Tanggal Mulai"
                                />
                                <span className="text-xs text-neutral-500">
                                    s.d.
                                </span>
                                <Input
                                    type="date"
                                    value={syncEndDate}
                                    onChange={(e) =>
                                        setSyncEndDate(e.target.value)
                                    }
                                    className="h-8 w-36 bg-white text-xs dark:bg-neutral-900"
                                    title="Tanggal Selesai"
                                />
                                <Button
                                    type="button"
                                    size="sm"
                                    disabled={isSyncingNow}
                                    onClick={handleSyncConsumerNow}
                                    className="h-8 gap-1.5 bg-[#006565] text-xs font-bold text-white hover:bg-[#005252]"
                                >
                                    {isSyncingNow ? (
                                        <Loader2 className="size-3.5 animate-spin" />
                                    ) : (
                                        <RefreshCw className="size-3.5" />
                                    )}
                                    Tarik &amp; Simpan ke Harga Konsumen
                                </Button>
                            </div>
                        </div>

                        {lastSyncResult && lastSyncResult.items.length > 0 && (
                            <div className="rounded-xl border border-emerald-200 bg-emerald-50/40 p-3 dark:border-emerald-900 dark:bg-emerald-950/20">
                                <div className="mb-2 text-xs font-bold text-emerald-800 dark:text-emerald-300">
                                    {lastSyncResult.message}
                                </div>
                                <div className="grid gap-1.5 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-4">
                                    {lastSyncResult.items
                                        .filter((it) => it.matched && it.price > 0)
                                        .map((it, idx) => (
                                            <div
                                                key={`${it.name}-${idx}`}
                                                className="flex items-center justify-between rounded-lg border border-emerald-200/70 bg-white px-2.5 py-1 text-[11px] dark:border-neutral-700 dark:bg-neutral-900"
                                            >
                                                <span className="truncate pr-2 text-neutral-700 dark:text-neutral-300">
                                                    {it.name}
                                                </span>
                                                <span className="font-mono font-bold text-[#006565]">
                                                    {formatRupiah(it.price)}
                                                </span>
                                            </div>
                                        ))}
                                </div>
                            </div>
                        )}

                        {syncedConsumerPrices && (
                            <div className="rounded-xl border border-neutral-200 bg-white p-3.5 dark:border-neutral-800 dark:bg-neutral-900">
                                <div className="mb-3 flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                                    <div>
                                        <div className="text-xs font-bold text-neutral-800 dark:text-neutral-100">
                                            Data Harga Konsumen Hasil Tarik Terbaru
                                        </div>
                                        <div className="text-[11px] text-neutral-500">
                                            Menampilkan data hasil sinkronisasi otomatis maupun manual dari Bapanas.
                                        </div>
                                    </div>
                                    <div className="flex items-center gap-2 text-xs">
                                        <span className="text-[11px] text-neutral-500">
                                            Tampilkan:
                                        </span>
                                        <Select
                                            value={String(consumerPerPage)}
                                            onValueChange={(v) =>
                                                router.get(
                                                    '/panel-harga',
                                                    {
                                                        consumer_page: 1,
                                                        consumer_per_page: Number(v),
                                                    },
                                                    {
                                                        preserveState: true,
                                                        preserveScroll: true,
                                                        only: [
                                                            'syncedConsumerPrices',
                                                            'consumerPerPage',
                                                        ],
                                                    },
                                                )
                                            }
                                        >
                                            <SelectTrigger className="h-7 w-20 text-xs">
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
                                </div>

                                {syncedConsumerPrices.data.length === 0 ? (
                                    <p className="py-6 text-center text-xs text-neutral-500">
                                        Belum ada data harga konsumen hasil sinkronisasi Bapanas.
                                    </p>
                                ) : (
                                    <>
                                        <div className="overflow-x-auto">
                                            <table className="w-full border-collapse text-xs">
                                                <thead>
                                                    <tr className="border-b bg-neutral-50 text-left text-[11px] font-semibold uppercase text-neutral-600 dark:bg-neutral-800/60 dark:text-neutral-300">
                                                        <th className="px-2.5 py-2">Tanggal</th>
                                                        <th className="px-2.5 py-2">Komoditas</th>
                                                        <th className="px-2.5 py-2">Pasar</th>
                                                        <th className="px-2.5 py-2 text-right">Harga</th>
                                                        <th className="px-2.5 py-2 text-right">Diperbarui</th>
                                                    </tr>
                                                </thead>
                                                <tbody className="divide-y dark:divide-neutral-800">
                                                    {syncedConsumerPrices.data.map((row) => (
                                                        <tr
                                                            key={row.id}
                                                            className="hover:bg-neutral-50/70 dark:hover:bg-neutral-800/40"
                                                        >
                                                            <td className="px-2.5 py-2 font-mono whitespace-nowrap">
                                                                {row.recorded_date}
                                                            </td>
                                                            <td className="px-2.5 py-2 font-medium">
                                                                {row.commodity_name}{' '}
                                                                <span className="text-[10px] text-neutral-400">
                                                                    ({row.unit})
                                                                </span>
                                                            </td>
                                                            <td className="px-2.5 py-2 text-neutral-600 dark:text-neutral-300">
                                                                {row.market_name}
                                                            </td>
                                                            <td className="px-2.5 py-2 text-right font-mono font-bold text-[#006565] tabular-nums">
                                                                {row.price > 0
                                                                    ? formatRupiah(row.price)
                                                                    : '-'}
                                                            </td>
                                                            <td className="px-2.5 py-2 text-right text-[11px] text-neutral-500 whitespace-nowrap">
                                                                {row.updated_at}
                                                            </td>
                                                        </tr>
                                                    ))}
                                                </tbody>
                                            </table>
                                        </div>

                                        <div className="mt-3 flex flex-col gap-2 border-t pt-2.5 sm:flex-row sm:items-center sm:justify-between dark:border-neutral-800">
                                            <p className="text-[11px] text-neutral-500">
                                                Menampilkan{' '}
                                                <strong>{syncedConsumerPrices.from ?? 0}</strong>–
                                                <strong>{syncedConsumerPrices.to ?? 0}</strong> dari{' '}
                                                <strong>
                                                    {syncedConsumerPrices.total.toLocaleString('id-ID')}
                                                </strong>{' '}
                                                data (Hal. {syncedConsumerPrices.current_page}/
                                                {syncedConsumerPrices.last_page})
                                            </p>
                                            <div className="flex items-center gap-1.5">
                                                <Button
                                                    type="button"
                                                    variant="outline"
                                                    size="sm"
                                                    disabled={syncedConsumerPrices.current_page <= 1}
                                                    onClick={() =>
                                                        router.get(
                                                            '/panel-harga',
                                                            {
                                                                consumer_page:
                                                                    syncedConsumerPrices.current_page -
                                                                    1,
                                                                consumer_per_page: consumerPerPage,
                                                            },
                                                            {
                                                                preserveState: true,
                                                                preserveScroll: true,
                                                                only: [
                                                                    'syncedConsumerPrices',
                                                                    'consumerPerPage',
                                                                ],
                                                            },
                                                        )
                                                    }
                                                    className="h-7 px-2.5 text-xs"
                                                >
                                                    Sebelumnya
                                                </Button>
                                                <Button
                                                    type="button"
                                                    variant="outline"
                                                    size="sm"
                                                    disabled={
                                                        syncedConsumerPrices.current_page >=
                                                        syncedConsumerPrices.last_page
                                                    }
                                                    onClick={() =>
                                                        router.get(
                                                            '/panel-harga',
                                                            {
                                                                consumer_page:
                                                                    syncedConsumerPrices.current_page +
                                                                    1,
                                                                consumer_per_page: consumerPerPage,
                                                            },
                                                            {
                                                                preserveState: true,
                                                                preserveScroll: true,
                                                                only: [
                                                                    'syncedConsumerPrices',
                                                                    'consumerPerPage',
                                                                ],
                                                            },
                                                        )
                                                    }
                                                    className="h-7 px-2.5 text-xs"
                                                >
                                                    Berikutnya
                                                </Button>
                                            </div>
                                        </div>
                                    </>
                                )}
                            </div>
                        )}
                    </CardContent>
                </Card>
                )}

                {/* CARD 1: UPLOAD EXCEL & PREVIEW */}
                {activeTab === 'upload-excel' && (
                <Card className="border-2 border-[#006565]/40 shadow-xs">
                    <CardHeader className="border-b border-neutral-100 pb-4 dark:border-neutral-800">
                        <div className="flex flex-wrap items-center justify-between gap-3">
                            <div>
                                <CardTitle className="text-base font-extrabold text-[#006565] dark:text-teal-300">
                                    1. Upload Excel &amp; Preview Data Pedagang
                                </CardTitle>
                                <p className="text-xs text-neutral-500">
                                    Unggah file Excel (.xlsx / .xls / .csv) sesuai template. Baris dengan <code>STATUS_KIRIM = Terkirim</code> otomatis dilewati.
                                </p>
                            </div>

                            <div className="flex flex-wrap items-center gap-2">
                                <input
                                    ref={fileInputRef}
                                    type="file"
                                    accept=".xlsx,.xls,.csv"
                                    onChange={handleExcelUpload}
                                    className="hidden"
                                />
                                <Button
                                    type="button"
                                    disabled={isParsing || isSending}
                                    onClick={() => fileInputRef.current?.click()}
                                    className="h-9 gap-1.5 bg-[#006565] text-xs font-bold text-white hover:bg-[#005252]"
                                >
                                    {isParsing ? (
                                        <Loader2 className="size-4 animate-spin" />
                                    ) : (
                                        <Upload className="size-4" />
                                    )}
                                    {isParsing
                                        ? 'Membaca Excel...'
                                        : 'Pilih File Excel'}
                                </Button>
                                {previewRows.length > 0 && !isSending && (
                                    <Button
                                        type="button"
                                        variant="outline"
                                        onClick={() => {
                                            setPreviewRows([]);
                                            setUploadedMeta(null);
                                            setSendProgress(null);
                                        }}
                                        className="h-9 text-xs font-bold"
                                    >
                                        Reset Preview
                                    </Button>
                                )}
                            </div>
                        </div>
                    </CardHeader>

                    <CardContent className="p-4">
                        {previewRows.length === 0 ? (
                            <div
                                role="button"
                                tabIndex={0}
                                onClick={() => fileInputRef.current?.click()}
                                onKeyDown={(e) => {
                                    if (e.key === 'Enter' || e.key === ' ') {
                                        e.preventDefault();
                                        fileInputRef.current?.click();
                                    }
                                }}
                                className="flex cursor-pointer flex-col items-center justify-center rounded-xl border-2 border-dashed border-teal-300/80 bg-teal-50/30 px-6 py-10 text-center transition hover:bg-teal-50/70 dark:border-teal-800 dark:bg-teal-950/20"
                            >
                                <FileSpreadsheet className="mb-2 size-10 text-[#006565]" />
                                <p className="text-sm font-bold text-neutral-800 dark:text-neutral-200">
                                    Klik di sini untuk memilih file Excel Panel Harga
                                </p>
                                <p className="mt-1 text-xs text-neutral-500">
                                    Mendukung format .xlsx, .xls, dan .csv (27 komoditas eceran Bapanas)
                                </p>
                            </div>
                        ) : (
                            <div className="space-y-4">
                                {/* INFO BAR & ACTION BUTTONS */}
                                <div className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-teal-200/80 bg-teal-50/40 px-4 py-3 dark:border-teal-900 dark:bg-teal-950/30">
                                    <div className="text-xs">
                                        <div className="font-bold text-neutral-900 dark:text-neutral-100">
                                            File: {uploadedMeta?.filename}{' '}
                                            <Badge
                                                variant="outline"
                                                className="ml-1 text-[10px]"
                                            >
                                                Sheet: {uploadedMeta?.sheet_name}
                                            </Badge>
                                        </div>
                                        <p className="mt-0.5 text-neutral-600 dark:text-neutral-400">
                                            {previewRows.length} baris siap diproses
                                            {uploadedMeta &&
                                            uploadedMeta.skipped_count > 0
                                                ? ` • ${uploadedMeta.skipped_count} baris sudah "Terkirim" dilewati`
                                                : ''}
                                            {' • '}
                                            <strong>
                                                {selectedPreviewRows.length}{' '}
                                                terpilih
                                            </strong>
                                        </p>
                                    </div>

                                    <div className="flex flex-wrap items-center gap-2">
                                        {isSending ? (
                                            <Button
                                                type="button"
                                                variant="destructive"
                                                size="sm"
                                                onClick={() => {
                                                    stopSendingRef.current = true;
                                                }}
                                                className="h-9 gap-1.5 text-xs font-bold"
                                            >
                                                <Square className="size-3.5 fill-current" />
                                                Hentikan Pengiriman
                                            </Button>
                                        ) : (
                                            <>
                                                {failedPreviewRows.length > 0 && (
                                                    <Button
                                                        type="button"
                                                        variant="outline"
                                                        size="sm"
                                                        onClick={() =>
                                                            runSendBatch(
                                                                failedPreviewRows
                                                            )
                                                        }
                                                        className="h-9 gap-1.5 border-amber-400 text-xs font-bold text-amber-800 hover:bg-amber-50"
                                                    >
                                                        <RefreshCw className="size-3.5" />
                                                        Kirim Ulang Gagal (
                                                        {failedPreviewRows.length})
                                                    </Button>
                                                )}
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    disabled={
                                                        selectedPreviewRows.length ===
                                                        0
                                                    }
                                                    onClick={() =>
                                                        runSendBatch(
                                                            selectedPreviewRows
                                                        )
                                                    }
                                                    className="h-9 gap-1.5 bg-[#006565] text-xs font-bold text-white hover:bg-[#005252]"
                                                >
                                                    <Send className="size-3.5" />
                                                    Kirim {selectedPreviewRows.length}{' '}
                                                    Data ke Panel Harga
                                                </Button>
                                            </>
                                        )}
                                    </div>
                                </div>

                                {/* LIVE PROGRESS BAR */}
                                {sendProgress && (
                                    <div className="rounded-xl border border-neutral-200 bg-white p-3.5 shadow-2xs dark:border-neutral-800 dark:bg-neutral-900">
                                        <div className="mb-1.5 flex flex-wrap items-center justify-between gap-2 text-xs">
                                            <span className="font-bold text-neutral-800 dark:text-neutral-200">
                                                {isSending
                                                    ? `Mengirim ${sendProgress.current}/${sendProgress.total}: ${sendProgress.currentName}...`
                                                    : `Selesai (${sendProgress.current}/${sendProgress.total})`}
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

                                {/* PREVIEW TABLE */}
                                <div className="overflow-x-auto rounded-xl border border-neutral-200 dark:border-neutral-800">
                                    <table className="w-full border-collapse text-left text-xs">
                                        <thead>
                                            <tr className="border-b border-teal-200/80 bg-teal-50/90 text-[11px] font-extrabold tracking-wider text-[#005757] uppercase">
                                                <th className="w-10 px-3 py-2.5 text-center">
                                                    <Checkbox
                                                        checked={allSelected}
                                                        disabled={isSending}
                                                        onCheckedChange={(checked) => {
                                                            const val = Boolean(checked);
                                                            setPreviewRows((prev) =>
                                                                prev.map((r) =>
                                                                    r.sendStatus ===
                                                                    'success'
                                                                        ? r
                                                                        : {
                                                                              ...r,
                                                                              selected:
                                                                                  val,
                                                                          }
                                                                )
                                                            );
                                                        }}
                                                    />
                                                </th>
                                                <th className="w-14 px-3 py-2.5">
                                                    Baris
                                                </th>
                                                <th className="px-3 py-2.5">
                                                    Nama Usaha &amp; Lokasi
                                                </th>
                                                <th className="px-3 py-2.5">
                                                    Kontak
                                                </th>
                                                <th className="px-3 py-2.5 text-center">
                                                    Komoditas Terisi
                                                </th>
                                                <th className="px-3 py-2.5">
                                                    Status Kirim
                                                </th>
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y divide-neutral-200 dark:divide-neutral-800">
                                            {previewRows.map((row) => {
                                                const isExpanded = Boolean(
                                                    expandedPreview[row.uid]
                                                );
                                                const filledItems =
                                                    masterKomoditas.filter(
                                                        (k) =>
                                                            Number(
                                                                row.prices[k.id] ||
                                                                    0
                                                            ) > 0
                                                    );
                                                return (
                                                    <React.Fragment
                                                        key={row.uid}
                                                    >
                                                        <tr className="hover:bg-neutral-50/80 dark:hover:bg-neutral-900/50">
                                                            <td className="px-3 py-2.5 text-center">
                                                                <Checkbox
                                                                    checked={
                                                                        row.selected
                                                                    }
                                                                    disabled={
                                                                        isSending ||
                                                                        row.sendStatus ===
                                                                            'success'
                                                                    }
                                                                    onCheckedChange={(
                                                                        checked
                                                                    ) => {
                                                                        setPreviewRows(
                                                                            (
                                                                                prev
                                                                            ) =>
                                                                                prev.map(
                                                                                    (
                                                                                        r
                                                                                    ) =>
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
                                                            <td className="px-3 py-2.5 font-mono text-neutral-500">
                                                                #{row.row_number}
                                                            </td>
                                                            <td className="px-3 py-2.5">
                                                                <button
                                                                    type="button"
                                                                    onClick={() =>
                                                                        setExpandedPreview(
                                                                            (
                                                                                prev
                                                                            ) => ({
                                                                                ...prev,
                                                                                [row.uid]:
                                                                                    !prev[
                                                                                        row
                                                                                            .uid
                                                                                    ],
                                                                            })
                                                                        )
                                                                    }
                                                                    className="flex items-start gap-1.5 text-left"
                                                                >
                                                                    {isExpanded ? (
                                                                        <ChevronDown className="mt-0.5 size-3.5 shrink-0 text-[#006565]" />
                                                                    ) : (
                                                                        <ChevronRight className="mt-0.5 size-3.5 shrink-0 text-neutral-400" />
                                                                    )}
                                                                    <div>
                                                                        <div className="font-bold text-neutral-900 dark:text-neutral-100">
                                                                            {
                                                                                row.nama_usaha
                                                                            }
                                                                        </div>
                                                                        <div className="text-[11px] text-neutral-500">
                                                                            {
                                                                                row.location_name
                                                                            }
                                                                            {row.location
                                                                                ? ` — ${row.location}`
                                                                                : ''}
                                                                        </div>
                                                                    </div>
                                                                </button>
                                                            </td>
                                                            <td className="px-3 py-2.5 whitespace-nowrap">
                                                                <div className="font-medium text-neutral-800 dark:text-neutral-200">
                                                                    {row.responden_name ||
                                                                        '-'}
                                                                </div>
                                                                <div className="font-mono text-[11px] text-neutral-500">
                                                                    {row.responden_phone ||
                                                                        '-'}
                                                                </div>
                                                            </td>
                                                            <td className="px-3 py-2.5 text-center">
                                                                <Badge
                                                                    variant="outline"
                                                                    className={
                                                                        row.filled_count >
                                                                        0
                                                                            ? 'border-teal-300 bg-teal-50 text-teal-800'
                                                                            : 'border-amber-300 bg-amber-50 text-amber-800'
                                                                    }
                                                                >
                                                                    {
                                                                        row.filled_count
                                                                    }{' '}
                                                                    / 27
                                                                </Badge>
                                                            </td>
                                                            <td className="px-3 py-2.5">
                                                                {row.sendStatus ===
                                                                    'pending' && (
                                                                    <Badge variant="outline">
                                                                        Menunggu
                                                                    </Badge>
                                                                )}
                                                                {row.sendStatus ===
                                                                    'sending' && (
                                                                    <Badge className="gap-1 bg-sky-100 text-sky-800">
                                                                        <Loader2 className="size-3 animate-spin" />
                                                                        Mengirim...
                                                                    </Badge>
                                                                )}
                                                                {row.sendStatus ===
                                                                    'success' && (
                                                                    <div className="space-y-0.5">
                                                                        <Badge className="bg-emerald-100 text-emerald-800">
                                                                            Berhasil
                                                                            {row.httpStatus
                                                                                ? ` (${row.httpStatus})`
                                                                                : ''}
                                                                        </Badge>
                                                                        {row.sendMessage && (
                                                                            <div className="max-w-xs truncate text-[10px] text-emerald-700">
                                                                                {
                                                                                    row.sendMessage
                                                                                }
                                                                            </div>
                                                                        )}
                                                                    </div>
                                                                )}
                                                                {row.sendStatus ===
                                                                    'failed' && (
                                                                    <div className="space-y-0.5">
                                                                        <Badge className="bg-rose-100 text-rose-800">
                                                                            Gagal
                                                                            {row.httpStatus
                                                                                ? ` (${row.httpStatus})`
                                                                                : ''}
                                                                        </Badge>
                                                                        {row.sendMessage && (
                                                                            <div className="max-w-xs text-[10px] text-rose-700">
                                                                                {
                                                                                    row.sendMessage
                                                                                }
                                                                            </div>
                                                                        )}
                                                                    </div>
                                                                )}
                                                            </td>
                                                        </tr>
                                                        {isExpanded && (
                                                            <tr className="bg-teal-50/30 dark:bg-neutral-900/70">
                                                                <td
                                                                    colSpan={6}
                                                                    className="px-6 py-3"
                                                                >
                                                                    <div className="mb-2 text-[11px] font-bold text-[#006565]">
                                                                        Rincian Harga Komoditas Terisi ({filledItems.length} komoditas):
                                                                    </div>
                                                                    {filledItems.length ===
                                                                    0 ? (
                                                                        <p className="text-[11px] text-amber-700">
                                                                            Semua harga komoditas bernilai 0.
                                                                        </p>
                                                                    ) : (
                                                                        <div className="grid gap-1.5 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-4">
                                                                            {filledItems.map(
                                                                                (
                                                                                    k
                                                                                ) => (
                                                                                    <div
                                                                                        key={
                                                                                            k.id
                                                                                        }
                                                                                        className="flex items-center justify-between rounded-lg border border-teal-200/70 bg-white px-2.5 py-1.5 text-[11px] dark:border-neutral-700 dark:bg-neutral-900"
                                                                                    >
                                                                                        <span className="truncate pr-2 text-neutral-700 dark:text-neutral-300">
                                                                                            {
                                                                                                k.nama
                                                                                            }
                                                                                        </span>
                                                                                        <span className="font-mono font-bold text-[#006565]">
                                                                                            {formatRupiah(
                                                                                                row
                                                                                                    .prices[
                                                                                                    k
                                                                                                        .id
                                                                                                ]
                                                                                            )}
                                                                                        </span>
                                                                                    </div>
                                                                                )
                                                                            )}
                                                                        </div>
                                                                    )}
                                                                </td>
                                                            </tr>
                                                        )}
                                                    </React.Fragment>
                                                );
                                            })}
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        )}
                    </CardContent>
                </Card>
                )}

                {/* CARD 2: RIWAYAT LOG PENGIRIMAN */}
                {activeTab === 'logs' && (
                <Card className="border-sidebar-border/70 shadow-xs">
                    <CardHeader className="border-b border-neutral-100 pb-4 dark:border-neutral-800">
                        <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                            <div>
                                <CardTitle className="text-base font-extrabold">
                                    2. Riwayat Pengiriman Panel Harga (
                                    {filteredLogs.length} Log)
                                </CardTitle>
                                <p className="text-xs text-neutral-500">
                                    Catat setiap transaksi ke API Bapanas. Data yang gagal dapat langsung dikirim ulang tanpa upload Excel kembali.
                                </p>
                            </div>

                            <div className="flex flex-wrap items-center gap-2">
                                <div className="w-full sm:w-36">
                                    <Select
                                        value={logStatusFilter}
                                        onValueChange={setLogStatusFilter}
                                    >
                                        <SelectTrigger className="h-9 bg-white text-xs dark:bg-neutral-900">
                                            <SelectValue placeholder="Status" />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="ALL">
                                                Semua Status
                                            </SelectItem>
                                            <SelectItem value="success">
                                                Berhasil
                                            </SelectItem>
                                            <SelectItem value="failed">
                                                Gagal
                                            </SelectItem>
                                        </SelectContent>
                                    </Select>
                                </div>
                                <div className="relative w-full sm:w-64">
                                    <Search className="pointer-events-none absolute top-2.5 left-3 size-4 text-neutral-400" />
                                    <Input
                                        placeholder="Cari usaha, pasar, batch..."
                                        value={logSearch}
                                        onChange={(e) =>
                                            setLogSearch(e.target.value)
                                        }
                                        className="h-9 pl-9 text-xs"
                                    />
                                </div>
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    onClick={handleOpenBulkDeleteModal}
                                    disabled={availableLogMonths.length === 0}
                                    className="h-9 gap-1.5 border-rose-200 text-xs font-bold text-rose-600 hover:bg-rose-50 hover:text-rose-700 dark:border-rose-900/60 dark:text-rose-400 dark:hover:bg-rose-950/40"
                                >
                                    <Trash2 className="size-3.5" />
                                    Hapus Masal Bulanan
                                </Button>
                            </div>
                        </div>
                    </CardHeader>

                    <CardContent className="p-0">
                        <div className="overflow-x-auto">
                            <table className="w-full border-collapse text-left text-xs">
                                <thead>
                                    <tr className="border-b border-teal-200/80 bg-gradient-to-r from-teal-50/95 via-emerald-50/70 to-teal-50/95 text-[11px] font-extrabold tracking-wider text-[#005757] uppercase">
                                        <th className="px-4 py-3">Waktu &amp; Batch</th>
                                        <th className="px-4 py-3">Nama Usaha &amp; Pasar</th>
                                        <th className="px-4 py-3 text-center">Komoditas</th>
                                        <th className="px-4 py-3">Status &amp; Respon API</th>
                                        <th className="px-4 py-3">Petugas</th>
                                        <th className="px-4 py-3 text-right">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-neutral-200 dark:divide-neutral-800">
                                    {paginatedLogs.length === 0 ? (
                                        <tr>
                                            <td
                                                colSpan={6}
                                                className="px-4 py-10 text-center text-neutral-400"
                                            >
                                                Belum ada riwayat pengiriman ke API Panel Harga.
                                            </td>
                                        </tr>
                                    ) : (
                                        paginatedLogs.map((log) => (
                                            <tr
                                                key={log.id}
                                                className="hover:bg-neutral-50/80 dark:hover:bg-neutral-900/50"
                                            >
                                                <td className="px-4 py-3 whitespace-nowrap">
                                                    <div className="font-mono text-[11px] font-bold text-neutral-900 dark:text-neutral-100">
                                                        {log.batch_code}
                                                    </div>
                                                    <div className="text-[10px] text-neutral-500">
                                                        {log.sent_at || '-'}
                                                    </div>
                                                </td>
                                                <td className="px-4 py-3">
                                                    <div className="font-bold text-neutral-900 dark:text-neutral-100">
                                                        {log.nama_usaha}
                                                    </div>
                                                    <div className="text-[11px] text-neutral-500">
                                                        {log.location_name || '-'}
                                                    </div>
                                                </td>
                                                <td className="px-4 py-3 text-center">
                                                    <Badge variant="outline">
                                                        {
                                                            log.filled_commodities_count
                                                        }{' '}
                                                        / 27
                                                    </Badge>
                                                </td>
                                                <td className="max-w-xs px-4 py-3">
                                                    <div className="flex items-center gap-1.5">
                                                        {log.status ===
                                                        'success' ? (
                                                            <Badge className="bg-emerald-100 text-[10px] font-bold text-emerald-800">
                                                                Berhasil
                                                            </Badge>
                                                        ) : (
                                                            <Badge className="bg-rose-100 text-[10px] font-bold text-rose-800">
                                                                Gagal
                                                            </Badge>
                                                        )}
                                                        {log.http_status && (
                                                            <span className="font-mono text-[10px] text-neutral-500">
                                                                HTTP{' '}
                                                                {log.http_status}
                                                            </span>
                                                        )}
                                                    </div>
                                                    {log.response_message && (
                                                        <div className="mt-0.5 truncate text-[11px] text-neutral-600 dark:text-neutral-400">
                                                            {
                                                                log.response_message
                                                            }
                                                        </div>
                                                    )}
                                                </td>
                                                <td className="px-4 py-3 whitespace-nowrap text-neutral-600 dark:text-neutral-300">
                                                    {log.user_name}
                                                </td>
                                                <td className="px-4 py-3 text-right whitespace-nowrap">
                                                    <div className="flex items-center justify-end gap-1.5">
                                                        <Button
                                                            type="button"
                                                            size="sm"
                                                            variant="outline"
                                                            onClick={() =>
                                                                setDetailLog(log)
                                                            }
                                                            className="h-7 gap-1 px-2 text-[11px]"
                                                        >
                                                            <Eye className="size-3.5" />
                                                            Detail
                                                        </Button>
                                                        {log.status ===
                                                            'failed' && (
                                                            <Button
                                                                type="button"
                                                                size="sm"
                                                                disabled={
                                                                    retryingLogId ===
                                                                    log.id
                                                                }
                                                                onClick={() =>
                                                                    handleRetryLog(
                                                                        log
                                                                    )
                                                                }
                                                                className="h-7 gap-1 bg-amber-600 px-2 text-[11px] font-bold text-white hover:bg-amber-700"
                                                            >
                                                                {retryingLogId ===
                                                                log.id ? (
                                                                    <Loader2 className="size-3.5 animate-spin" />
                                                                ) : (
                                                                    <RefreshCw className="size-3.5" />
                                                                )}
                                                                Retry
                                                            </Button>
                                                        )}
                                                        <Button
                                                            type="button"
                                                            size="sm"
                                                            variant="ghost"
                                                            onClick={() =>
                                                                handleDeleteLog(
                                                                    log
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
                            totalItems={filteredLogs.length}
                            currentPage={safeLogPage}
                            perPage={logPerPage}
                            onPageChange={setLogPage}
                            onPerPageChange={(n) => {
                                setLogPerPage(n);
                                setLogPage(1);
                            }}
                        />
                    </CardContent>
                </Card>
                )}

                {/* DIALOG PENGATURAN TOKEN TERENKRIPSI */}
                <Dialog open={tokenModalOpen} onOpenChange={setTokenModalOpen}>
                    <DialogContent className="sm:max-w-lg">
                        <DialogHeader>
                            <DialogTitle className="flex items-center gap-2 text-[#006565]">
                                <KeyRound className="size-5" />
                                Pengaturan Token API Panel Harga
                            </DialogTitle>
                            <DialogDescription>
                                Token Bearer disimpan di database dalam bentuk terenkripsi (AES-256) dan tidak pernah ditampilkan ulang secara terbuka.
                            </DialogDescription>
                        </DialogHeader>

                        <form onSubmit={handleSaveToken} className="space-y-4">
                            {setting.has_token && (
                                <div className="rounded-xl border border-teal-200 bg-teal-50/50 p-3 text-xs dark:border-teal-900 dark:bg-teal-950/30">
                                    <div className="flex items-center justify-between">
                                        <span className="font-bold text-teal-900 dark:text-teal-200">
                                            Token Tersimpan
                                        </span>
                                        <Badge
                                            className={
                                                setting.token_is_expired
                                                    ? 'bg-rose-100 text-rose-800'
                                                    : 'bg-emerald-100 text-emerald-800'
                                            }
                                        >
                                            {setting.token_is_expired
                                                ? 'Kedaluwarsa'
                                                : 'Aktif'}
                                        </Badge>
                                    </div>
                                    <div className="mt-1 font-mono text-[11px] text-neutral-700 dark:text-neutral-300">
                                        {setting.token_masked}
                                    </div>
                                    <div className="mt-1 text-[11px] text-neutral-500">
                                        {setting.token_expires_at && (
                                            <span>
                                                Expired:{' '}
                                                <strong>
                                                    {setting.token_expires_at}
                                                </strong>
                                                {' • '}
                                            </span>
                                        )}
                                        {setting.updated_by_name && (
                                            <span>
                                                Diperbarui oleh{' '}
                                                {setting.updated_by_name} (
                                                {setting.updated_at})
                                            </span>
                                        )}
                                    </div>
                                </div>
                            )}

                            <div className="space-y-1.5">
                                <Label
                                    htmlFor="panel-api-url"
                                    className="text-xs font-bold"
                                >
                                    Endpoint API Panel Harga
                                </Label>
                                <Input
                                    id="panel-api-url"
                                    type="url"
                                    required
                                    value={apiUrlInput}
                                    onChange={(e) =>
                                        setApiUrlInput(e.target.value)
                                    }
                                    className="font-mono text-xs"
                                />
                            </div>

                            <div className="space-y-1.5">
                                <Label
                                    htmlFor="panel-token"
                                    className="text-xs font-bold"
                                >
                                    Bearer Token Baru{' '}
                                    {setting.has_token && (
                                        <span className="font-normal text-neutral-500">
                                            (kosongkan jika tidak ingin mengganti)
                                        </span>
                                    )}
                                </Label>
                                <textarea
                                    id="panel-token"
                                    rows={4}
                                    value={tokenInput}
                                    onChange={(e) =>
                                        setTokenInput(e.target.value)
                                    }
                                    placeholder="Tempel token JWT (mulai dari eyJ0eXAi... atau Bearer eyJ...)"
                                    className="w-full rounded-md border border-input bg-background px-3 py-2 font-mono text-xs ring-offset-background focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                />
                            </div>

                            <DialogFooter className="flex flex-wrap items-center justify-between gap-2 sm:justify-between">
                                {setting.has_token ? (
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        onClick={handleClearToken}
                                        className="text-xs text-rose-600 hover:bg-rose-50 hover:text-rose-700"
                                    >
                                        <Trash2 className="mr-1 size-3.5" />
                                        Hapus Token
                                    </Button>
                                ) : (
                                    <span />
                                )}
                                <div className="flex items-center gap-2">
                                    <Button
                                        type="button"
                                        variant="outline"
                                        onClick={() => setTokenModalOpen(false)}
                                        className="text-xs"
                                    >
                                        Batal
                                    </Button>
                                    <Button
                                        type="submit"
                                        disabled={isSavingToken}
                                        className="bg-[#006565] text-xs font-bold text-white hover:bg-[#005252]"
                                    >
                                        {isSavingToken && (
                                            <Loader2 className="mr-1.5 size-3.5 animate-spin" />
                                        )}
                                        Simpan Terenkripsi
                                    </Button>
                                </div>
                            </DialogFooter>
                        </form>
                    </DialogContent>
                </Dialog>

                {/* DIALOG DETAIL LOG */}
                <Dialog
                    open={Boolean(detailLog)}
                    onOpenChange={(open) => {
                        if (!open) setDetailLog(null);
                    }}
                >
                    <DialogContent className="max-h-[85vh] overflow-y-auto sm:max-w-2xl">
                        <DialogHeader>
                            <DialogTitle className="text-base font-extrabold">
                                Detail Log: {detailLog?.nama_usaha}
                            </DialogTitle>
                            <DialogDescription>
                                Batch {detailLog?.batch_code} &bull;{' '}
                                {detailLog?.sent_at} &bull; HTTP{' '}
                                {detailLog?.http_status ?? '-'}
                            </DialogDescription>
                        </DialogHeader>

                        {detailLog && (
                            <div className="space-y-4 text-xs">
                                <div className="grid gap-2 rounded-xl border bg-neutral-50 p-3 sm:grid-cols-2 dark:bg-neutral-900">
                                    <div>
                                        <span className="text-neutral-500">
                                            Pasar / Lokasi:
                                        </span>{' '}
                                        <strong>
                                            {detailLog.location_name || '-'}
                                        </strong>
                                    </div>
                                    <div>
                                        <span className="text-neutral-500">
                                            Kontak:
                                        </span>{' '}
                                        <strong>
                                            {detailLog.responden_name || '-'} (
                                            {detailLog.responden_phone || '-'})
                                        </strong>
                                    </div>
                                    <div className="sm:col-span-2">
                                        <span className="text-neutral-500">
                                            Alamat:
                                        </span>{' '}
                                        {detailLog.location || '-'}
                                    </div>
                                    <div className="sm:col-span-2">
                                        <span className="text-neutral-500">
                                            Pesan API:
                                        </span>{' '}
                                        <span
                                            className={
                                                detailLog.status === 'success'
                                                    ? 'font-bold text-emerald-700'
                                                    : 'font-bold text-rose-700'
                                            }
                                        >
                                            {detailLog.response_message || '-'}
                                        </span>
                                    </div>
                                </div>

                                <div>
                                    <div className="mb-1 font-bold text-neutral-700 dark:text-neutral-300">
                                        Response Body API:
                                    </div>
                                    <pre className="max-h-48 overflow-auto rounded-lg bg-neutral-950 p-3 font-mono text-[11px] text-emerald-300">
                                        {JSON.stringify(
                                            detailLog.response_body,
                                            null,
                                            2
                                        )}
                                    </pre>
                                </div>

                                <div>
                                    <div className="mb-1 font-bold text-neutral-700 dark:text-neutral-300">
                                        Payload Terkirim:
                                    </div>
                                    <pre className="max-h-56 overflow-auto rounded-lg bg-neutral-950 p-3 font-mono text-[11px] text-sky-300">
                                        {JSON.stringify(
                                            detailLog.payload,
                                            null,
                                            2
                                        )}
                                    </pre>
                                </div>
                            </div>
                        )}
                    </DialogContent>
                </Dialog>

                {/* MODAL HAPUS MASAL BULANAN RIWAYAT LOG */}
                <Dialog
                    open={bulkDeleteModalOpen}
                    onOpenChange={setBulkDeleteModalOpen}
                >
                    <DialogContent className="sm:max-w-md">
                        <DialogHeader>
                            <DialogTitle className="flex items-center gap-2 text-base font-extrabold text-rose-600">
                                <Trash2 className="size-4" />
                                Hapus Masal Riwayat Bulanan
                            </DialogTitle>
                            <DialogDescription className="text-xs">
                                Hapus seluruh riwayat log pengiriman Panel Harga pada bulan tertentu secara sekaligus untuk menjaga kerapian data.
                            </DialogDescription>
                        </DialogHeader>

                        <div className="space-y-4 py-2">
                            <div className="space-y-1.5">
                                <Label className="text-xs font-bold">
                                    Pilih Bulan &amp; Tahun *
                                </Label>
                                {availableLogMonths.length > 0 ? (
                                    <Select
                                        value={bulkDeleteMonth}
                                        onValueChange={setBulkDeleteMonth}
                                    >
                                        <SelectTrigger className="h-9 bg-white text-xs dark:bg-neutral-900">
                                            <SelectValue placeholder="Pilih bulan..." />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {availableLogMonths.map((ym) => (
                                                <SelectItem key={ym} value={ym}>
                                                    {formatMonthYearId(ym)} ({ym})
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                ) : (
                                    <Input
                                        type="month"
                                        value={bulkDeleteMonth}
                                        onChange={(e) =>
                                            setBulkDeleteMonth(e.target.value)
                                        }
                                        className="h-9 text-xs"
                                    />
                                )}
                            </div>

                            <div className="space-y-1.5">
                                <Label className="text-xs font-bold">
                                    Filter Status Log yang Dihapus
                                </Label>
                                <Select
                                    value={bulkDeleteStatus}
                                    onValueChange={(v) =>
                                        setBulkDeleteStatus(
                                            v as 'ALL' | 'success' | 'failed'
                                        )
                                    }
                                >
                                    <SelectTrigger className="h-9 bg-white text-xs dark:bg-neutral-900">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="ALL">
                                            Semua Status (Berhasil &amp; Gagal)
                                        </SelectItem>
                                        <SelectItem value="failed">
                                            Hanya Log Gagal
                                        </SelectItem>
                                        <SelectItem value="success">
                                            Hanya Log Berhasil
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                            </div>

                            <div className="rounded-lg border border-rose-200 bg-rose-50/80 p-3 text-[11px] text-rose-800 dark:border-rose-900/60 dark:bg-rose-950/30 dark:text-rose-200">
                                <strong>Perhatian:</strong> Data riwayat log yang sudah dihapus tidak dapat dikembalikan. Pastikan bulan dan filter status yang dipilih sudah sesuai.
                            </div>
                        </div>

                        <DialogFooter className="gap-2">
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                onClick={() => setBulkDeleteModalOpen(false)}
                                disabled={isDeletingBulk}
                                className="text-xs"
                            >
                                Batal
                            </Button>
                            <Button
                                type="button"
                                variant="destructive"
                                size="sm"
                                onClick={handleConfirmBulkDeleteMonthly}
                                disabled={isDeletingBulk || !bulkDeleteMonth}
                                className="gap-1.5 text-xs font-bold"
                            >
                                {isDeletingBulk ? (
                                    <>
                                        <Loader2 className="size-3.5 animate-spin" />
                                        Menghapus...
                                    </>
                                ) : (
                                    <>
                                        <Trash2 className="size-3.5" />
                                        Hapus Log Bulan Ini
                                    </>
                                )}
                            </Button>
                        </DialogFooter>
                    </DialogContent>
                </Dialog>
            </div>
        </>
    );
}

PanelHargaIndex.layout = {
    breadcrumbs: [
        {
            title: 'Dashboard',
            href: dashboard(),
        },
        {
            title: 'Panel Harga Pangan (Bapanas)',
            href: '/panel-harga',
        },
    ] satisfies BreadcrumbItem[],
};
