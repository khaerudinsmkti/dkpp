import { Link, usePage } from '@inertiajs/react';
import {
    ArrowLeftRight,
    Award,
    BarChart3,
    Briefcase,
    CalendarClock,
    Coins,
    Compass,
    FileCheck2,
    FileText,
    FolderKanban,
    LayoutGrid,
    MapPin,
    Receipt,
    Table2,
    Upload,
    UserCheck,
    Users,
    X,
} from 'lucide-react';
import { useState } from 'react';

import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';

interface AuthUserLite {
    is_sppd_role?: boolean;
    role_slug?: string;
    role_name?: string;
}

export function useIsSppdRole(): boolean {
    const { auth } = usePage<{ auth?: { user?: AuthUserLite } }>().props;
    const user = auth?.user;
    if (!user) return false;
    if (typeof user.is_sppd_role === 'boolean') {
        return user.is_sppd_role;
    }
    const slug = (user.role_slug || '').toLowerCase();
    const name = (user.role_name || '').toLowerCase();
    return slug.includes('sppd') || name.includes('sppd');
}

export function SppdMobileBottomNav() {
    const isSppdRole = useIsSppdRole();
    const page = usePage();
    const [sheetOpen, setSheetOpen] = useState(false);

    if (!isSppdRole) {
        return null;
    }

    let currentPath = '/';
    let currentTab: string | null = null;
    try {
        const parsed = new URL(page.url, 'http://localhost');
        currentPath = parsed.pathname;
        currentTab = parsed.searchParams.get('tab');
    } catch {
        // fallback
    }

    const isSptActive = currentPath === '/surat-tugas';
    const isDalamKotaActive =
        currentPath === '/sppd-dalam-kota' &&
        (!currentTab || currentTab === 'sppd');
    const isLuarKotaActive = currentPath === '/sppd-luar-kota';
    const isNpdActive = currentPath === '/npd';

    const isMurniActive =
        currentPath === '/realisasi-anggaran/murni' ||
        currentPath === '/realisasi-anggaran';
    const isPerubahanActive = currentPath === '/realisasi-anggaran/perubahan';
    const isMasterActive =
        currentPath === '/sppd-dalam-kota' &&
        Boolean(currentTab && currentTab !== 'sppd');

    const isOtherActive = isMurniActive || isPerubahanActive || isMasterActive;

    const primaryItems = [
        {
            label: 'SPT',
            href: '/surat-tugas',
            icon: FileText,
            isActive: isSptActive,
        },
        {
            label: 'Dalam Kota',
            href: '/sppd-dalam-kota',
            icon: Briefcase,
            isActive: isDalamKotaActive,
        },
        {
            label: 'Luar Kota',
            href: '/sppd-luar-kota',
            icon: Compass,
            isActive: isLuarKotaActive,
        },
        {
            label: 'NPD',
            href: '/npd',
            icon: Receipt,
            isActive: isNpdActive,
        },
    ];

    const murniLinks = [
        {
            title: 'Dashboard',
            href: '/realisasi-anggaran/murni?tab=dashboard',
            icon: BarChart3,
            active: isMurniActive && (!currentTab || currentTab === 'dashboard'),
        },
        {
            title: 'Input AKB',
            href: '/realisasi-anggaran/murni?tab=akb',
            icon: CalendarClock,
            active: isMurniActive && currentTab === 'akb',
        },
        {
            title: 'Realisasi',
            href: '/realisasi-anggaran/murni?tab=matrix',
            icon: Table2,
            active: isMurniActive && currentTab === 'matrix',
        },
        {
            title: 'Pergeseran',
            href: '/realisasi-anggaran/murni?tab=pergeseran',
            icon: ArrowLeftRight,
            active: isMurniActive && currentTab === 'pergeseran',
        },
        {
            title: 'Upload RKA',
            href: '/realisasi-anggaran/murni?tab=upload',
            icon: Upload,
            active: isMurniActive && currentTab === 'upload',
        },
    ];

    const perubahanLinks = [
        {
            title: 'Dashboard',
            href: '/realisasi-anggaran/perubahan?tab=dashboard',
            icon: BarChart3,
            active:
                isPerubahanActive && (!currentTab || currentTab === 'dashboard'),
        },
        {
            title: 'Input AKB',
            href: '/realisasi-anggaran/perubahan?tab=akb',
            icon: CalendarClock,
            active: isPerubahanActive && currentTab === 'akb',
        },
        {
            title: 'Realisasi',
            href: '/realisasi-anggaran/perubahan?tab=matrix',
            icon: Table2,
            active: isPerubahanActive && currentTab === 'matrix',
        },
        {
            title: 'Pergeseran',
            href: '/realisasi-anggaran/perubahan?tab=pergeseran',
            icon: ArrowLeftRight,
            active: isPerubahanActive && currentTab === 'pergeseran',
        },
        {
            title: 'Upload RKA',
            href: '/realisasi-anggaran/perubahan?tab=upload',
            icon: Upload,
            active: isPerubahanActive && currentTab === 'upload',
        },
    ];

    const masterLinks = [
        {
            title: 'Sub Kegiatan',
            href: '/sppd-dalam-kota?tab=sub_kegiatan',
            icon: FolderKanban,
            active: isMasterActive && currentTab === 'sub_kegiatan',
        },
        {
            title: 'Nomor DPA',
            href: '/sppd-dalam-kota?tab=dpa',
            icon: FileCheck2,
            active: isMasterActive && currentTab === 'dpa',
        },
        {
            title: 'Data Pegawai',
            href: '/sppd-dalam-kota?tab=pegawai',
            icon: Users,
            active: isMasterActive && currentTab === 'pegawai',
        },
        {
            title: 'Kepala Dinas',
            href: '/sppd-dalam-kota?tab=kepala_dinas',
            icon: Award,
            active: isMasterActive && currentTab === 'kepala_dinas',
        },
        {
            title: 'Data PPTK',
            href: '/sppd-dalam-kota?tab=pptk',
            icon: UserCheck,
            active: isMasterActive && currentTab === 'pptk',
        },
        {
            title: 'Bendahara',
            href: '/sppd-dalam-kota?tab=bendahara',
            icon: Coins,
            active: isMasterActive && currentTab === 'bendahara',
        },
        {
            title: 'Zonasi & Tarif',
            href: '/sppd-dalam-kota?tab=zonasi',
            icon: MapPin,
            active: isMasterActive && currentTab === 'zonasi',
        },
    ];

    return (
        <>
            <nav
                aria-label="Navigasi Bawah SPPD Mobile"
                className="fixed inset-x-0 bottom-0 z-40 block border-t border-slate-200/90 bg-white/95 shadow-[0_-4px_25px_rgba(0,0,0,0.08)] backdrop-blur-xl md:hidden dark:border-slate-800 dark:bg-slate-900/95"
                style={{
                    paddingBottom:
                        'calc(0.25rem + env(safe-area-inset-bottom, 0px))',
                }}
            >
                <div className="mx-auto flex h-16 max-w-lg items-stretch justify-around px-1.5">
                    {primaryItems.map((item) => {
                        const Icon = item.icon;
                        return (
                            <Link
                                key={item.label}
                                href={item.href}
                                className={`relative flex flex-1 flex-col items-center justify-center gap-1 py-1 transition-all duration-200 active:scale-95 ${
                                    item.isActive
                                        ? 'font-extrabold text-[#006565] dark:text-emerald-400'
                                        : 'font-medium text-slate-500 hover:text-slate-800 dark:text-slate-400 dark:hover:text-slate-200'
                                }`}
                            >
                                {item.isActive && (
                                    <span className="absolute top-0 h-1 w-8 rounded-full bg-gradient-to-r from-emerald-500 to-[#006565] shadow-xs" />
                                )}
                                <div
                                    className={`flex h-7 w-7 items-center justify-center rounded-xl transition-all ${
                                        item.isActive
                                            ? 'bg-emerald-50 text-[#006565] dark:bg-emerald-950/50 dark:text-emerald-400'
                                            : 'text-slate-500 dark:text-slate-400'
                                    }`}
                                >
                                    <Icon className="h-4.5 w-4.5" />
                                </div>
                                <span className="text-[10.5px] leading-none tracking-tight">
                                    {item.label}
                                </span>
                            </Link>
                        );
                    })}

                    <button
                        type="button"
                        onClick={() => setSheetOpen(true)}
                        aria-label="Buka menu SPPD lainnya"
                        aria-expanded={sheetOpen}
                        className={`relative flex flex-1 cursor-pointer flex-col items-center justify-center gap-1 py-1 transition-all duration-200 active:scale-95 ${
                            isOtherActive || sheetOpen
                                ? 'font-extrabold text-[#006565] dark:text-emerald-400'
                                : 'font-medium text-slate-500 hover:text-slate-800 dark:text-slate-400 dark:hover:text-slate-200'
                        }`}
                    >
                        {isOtherActive && (
                            <span className="absolute top-0 h-1 w-8 rounded-full bg-gradient-to-r from-emerald-500 to-[#006565] shadow-xs" />
                        )}
                        <div
                            className={`relative flex h-7 w-7 items-center justify-center rounded-xl transition-all ${
                                isOtherActive || sheetOpen
                                    ? 'bg-emerald-50 text-[#006565] dark:bg-emerald-950/50 dark:text-emerald-400'
                                    : 'text-slate-500 dark:text-slate-400'
                            }`}
                        >
                            <LayoutGrid className="h-4.5 w-4.5" />
                            {isOtherActive && (
                                <span className="absolute -top-0.5 -right-0.5 flex h-2.5 w-2.5">
                                    <span className="absolute inline-flex h-full w-full animate-ping rounded-full bg-emerald-400 opacity-75" />
                                    <span className="relative inline-flex h-2.5 w-2.5 rounded-full border border-white bg-emerald-600 dark:border-slate-900" />
                                </span>
                            )}
                        </div>
                        <span className="text-[10.5px] leading-none tracking-tight">
                            Lainnya
                        </span>
                    </button>
                </div>
            </nav>

            <Sheet open={sheetOpen} onOpenChange={setSheetOpen}>
                <SheetContent
                    side="bottom"
                    className="z-50 mx-auto max-h-[85vh] max-w-lg overflow-y-auto rounded-t-3xl border-t border-slate-200/90 bg-white/98 p-0 shadow-2xl backdrop-blur-2xl dark:border-slate-800 dark:bg-slate-900/98"
                    style={{
                        paddingBottom:
                            'calc(1rem + env(safe-area-inset-bottom, 0px))',
                    }}
                >
                    <div className="flex justify-center pt-3 pb-1">
                        <div className="h-1.5 w-12 rounded-full bg-slate-300 dark:bg-slate-700" />
                    </div>

                    <SheetHeader className="border-b border-slate-100 px-5 pt-2 pb-3 text-left dark:border-slate-800">
                        <div className="flex items-center justify-between">
                            <div className="flex items-center gap-2">
                                <span className="flex h-7 w-7 items-center justify-center rounded-xl bg-emerald-50 text-[#006565] dark:bg-emerald-950/60 dark:text-emerald-400">
                                    <LayoutGrid className="h-4 w-4" />
                                </span>
                                <div>
                                    <SheetTitle className="text-base font-black tracking-tight text-slate-900 dark:text-white">
                                        Menu Anggaran &amp; Master SPPD
                                    </SheetTitle>
                                    <SheetDescription className="text-xs text-slate-500 dark:text-slate-400">
                                        Akses cepat Anggaran Murni, Perubahan, &amp; Data Master
                                    </SheetDescription>
                                </div>
                            </div>

                            <button
                                type="button"
                                onClick={() => setSheetOpen(false)}
                                className="flex h-8 w-8 cursor-pointer items-center justify-center rounded-xl bg-slate-100 text-slate-500 transition-all hover:bg-slate-200 hover:text-slate-800 dark:bg-slate-800 dark:text-slate-400 dark:hover:bg-slate-700"
                                aria-label="Tutup menu"
                            >
                                <X className="h-4 w-4" />
                            </button>
                        </div>
                    </SheetHeader>

                    <div className="space-y-4 px-5 py-4">
                        {/* ANGGARAN MURNI */}
                        <div className="space-y-2">
                            <div className="flex items-center gap-1.5 text-[11px] font-extrabold tracking-wider text-[#006565] uppercase dark:text-emerald-400">
                                <Coins className="size-3.5" />
                                Anggaran Murni
                            </div>
                            <div className="grid grid-cols-2 gap-2">
                                {murniLinks.map((lnk) => {
                                    const Icon = lnk.icon;
                                    return (
                                        <Link
                                            key={lnk.href}
                                            href={lnk.href}
                                            onClick={() => setSheetOpen(false)}
                                            className={`flex items-center gap-2 rounded-xl border px-3 py-2.5 text-xs font-bold transition-all ${
                                                lnk.active
                                                    ? 'border-[#006565] bg-gradient-to-r from-[#006565] to-teal-700 text-white shadow-xs'
                                                    : 'border-slate-200 bg-white text-slate-700 hover:bg-teal-50/70 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-200'
                                            }`}
                                        >
                                            <Icon className="size-3.5 shrink-0" />
                                            <span className="truncate">
                                                {lnk.title}
                                            </span>
                                        </Link>
                                    );
                                })}
                            </div>
                        </div>

                        {/* ANGGARAN PERUBAHAN */}
                        <div className="space-y-2">
                            <div className="flex items-center gap-1.5 text-[11px] font-extrabold tracking-wider text-indigo-700 uppercase dark:text-indigo-400">
                                <ArrowLeftRight className="size-3.5" />
                                Anggaran Perubahan
                            </div>
                            <div className="grid grid-cols-2 gap-2">
                                {perubahanLinks.map((lnk) => {
                                    const Icon = lnk.icon;
                                    return (
                                        <Link
                                            key={lnk.href}
                                            href={lnk.href}
                                            onClick={() => setSheetOpen(false)}
                                            className={`flex items-center gap-2 rounded-xl border px-3 py-2.5 text-xs font-bold transition-all ${
                                                lnk.active
                                                    ? 'border-indigo-700 bg-gradient-to-r from-indigo-700 to-violet-700 text-white shadow-xs'
                                                    : 'border-slate-200 bg-white text-slate-700 hover:bg-indigo-50/70 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-200'
                                            }`}
                                        >
                                            <Icon className="size-3.5 shrink-0" />
                                            <span className="truncate">
                                                {lnk.title}
                                            </span>
                                        </Link>
                                    );
                                })}
                            </div>
                        </div>

                        {/* MASTER DATA SPPD */}
                        <div className="space-y-2">
                            <div className="flex items-center gap-1.5 text-[11px] font-extrabold tracking-wider text-slate-500 uppercase dark:text-slate-400">
                                <FolderKanban className="size-3.5" />
                                Master Data SPPD
                            </div>
                            <div className="grid grid-cols-2 gap-2">
                                {masterLinks.map((lnk) => {
                                    const Icon = lnk.icon;
                                    return (
                                        <Link
                                            key={lnk.href}
                                            href={lnk.href}
                                            onClick={() => setSheetOpen(false)}
                                            className={`flex items-center gap-2 rounded-xl border px-3 py-2.5 text-xs font-bold transition-all ${
                                                lnk.active
                                                    ? 'border-[#006565] bg-gradient-to-r from-[#006565] to-teal-700 text-white shadow-xs'
                                                    : 'border-slate-200 bg-white text-slate-700 hover:bg-teal-50/70 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-200'
                                            }`}
                                        >
                                            <Icon className="size-3.5 shrink-0" />
                                            <span className="truncate">
                                                {lnk.title}
                                            </span>
                                        </Link>
                                    );
                                })}
                            </div>
                        </div>
                    </div>
                </SheetContent>
            </Sheet>
        </>
    );
}
