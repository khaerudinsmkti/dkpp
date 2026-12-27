import { router } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';

interface PortalPageShimmerProps {
    pageKey: string;
}

export default function PortalPageShimmer({ pageKey }: PortalPageShimmerProps) {
    const [visible, setVisible] = useState(true);
    const [fading, setFading] = useState(false);
    const fadeTimerRef = useRef<number | null>(null);
    const hideTimerRef = useRef<number | null>(null);

    const clearTimers = () => {
        if (fadeTimerRef.current !== null) {
            window.clearTimeout(fadeTimerRef.current);
            fadeTimerRef.current = null;
        }
        if (hideTimerRef.current !== null) {
            window.clearTimeout(hideTimerRef.current);
            hideTimerRef.current = null;
        }
    };

    const startRevealCycle = (holdMs = 380) => {
        clearTimers();
        setVisible(true);
        setFading(false);

        fadeTimerRef.current = window.setTimeout(() => {
            setFading(true);
            hideTimerRef.current = window.setTimeout(() => {
                setVisible(false);
            }, 280);
        }, holdMs);
    };

    // Shimmer on initial page load & when switching public page
    useEffect(() => {
        startRevealCycle(380);
        return () => clearTimers();
    }, [pageKey]);

    // Also show shimmer while navigating to another public page via Inertia
    useEffect(() => {
        const offStart = router.on('start', (event) => {
            const visit = event.detail?.visit as
                | { method?: string; only?: string[]; prefetch?: boolean }
                | undefined;
            if (!visit || visit.prefetch) return;
            if (visit.method && visit.method !== 'get') return;
            if (Array.isArray(visit.only) && visit.only.length > 0) return;

            clearTimers();
            setVisible(true);
            setFading(false);
        });

        const offFinish = router.on('finish', () => {
            if (!visible) return;
            fadeTimerRef.current = window.setTimeout(() => {
                setFading(true);
                hideTimerRef.current = window.setTimeout(() => {
                    setVisible(false);
                }, 280);
            }, 140);
        });

        return () => {
            offStart();
            offFinish();
        };
    }, [visible]);

    if (!visible) return null;

    return (
        <div
            aria-hidden="true"
            className={`fixed inset-x-0 top-[74px] bottom-0 z-40 overflow-hidden bg-[#eef3f6] transition-opacity duration-300 dark:bg-slate-950 ${
                fading ? 'pointer-events-none opacity-0' : 'opacity-100'
            }`}
        >
            <div className="mx-auto flex w-full max-w-7xl flex-col gap-6 px-4 py-6 sm:px-6 lg:px-8">
                {/* Hero Banner Shimmer */}
                <div className="rounded-3xl border border-slate-200/80 bg-white p-6 shadow-xs sm:p-8 dark:border-slate-800 dark:bg-slate-900">
                    <div className="flex flex-col gap-5 lg:flex-row lg:items-center lg:justify-between">
                        <div className="w-full max-w-xl space-y-3">
                            <div className="gpm-shimmer h-5 w-44 rounded-full" />
                            <div className="gpm-shimmer h-8 w-4/5 rounded-xl" />
                            <div className="gpm-shimmer h-4 w-full rounded-lg" />
                            <div className="gpm-shimmer h-4 w-2/3 rounded-lg" />
                        </div>
                        <div className="flex flex-wrap items-center gap-2.5">
                            <div className="gpm-shimmer h-10 w-36 rounded-xl" />
                            <div className="gpm-shimmer h-10 w-32 rounded-xl" />
                        </div>
                    </div>
                </div>

                {/* 4 KPI Cards Shimmer */}
                <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    {[0, 1, 2, 3].map((i) => (
                        <div
                            key={i}
                            className="flex items-center gap-3.5 rounded-2xl border border-slate-200/80 bg-white p-4 shadow-xs dark:border-slate-800 dark:bg-slate-900"
                        >
                            <div className="gpm-shimmer size-12 shrink-0 rounded-2xl" />
                            <div className="min-w-0 flex-1 space-y-2">
                                <div className="gpm-shimmer h-3 w-24 rounded-md" />
                                <div className="gpm-shimmer h-6 w-28 rounded-lg" />
                                <div className="gpm-shimmer h-3 w-32 rounded-md" />
                            </div>
                        </div>
                    ))}
                </div>

                {/* Main Content / Map / Chart Shimmer */}
                <div className="overflow-hidden rounded-2xl border border-slate-200/80 bg-white shadow-xs dark:border-slate-800 dark:bg-slate-900">
                    <div className="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-5 py-4 dark:border-slate-800">
                        <div className="flex items-center gap-3">
                            <div className="gpm-shimmer size-9 rounded-xl" />
                            <div className="space-y-1.5">
                                <div className="gpm-shimmer h-4 w-56 rounded-md" />
                                <div className="gpm-shimmer h-3 w-72 rounded-md" />
                            </div>
                        </div>
                        <div className="flex items-center gap-2">
                            <div className="gpm-shimmer h-8 w-24 rounded-lg" />
                            <div className="gpm-shimmer h-8 w-20 rounded-lg" />
                        </div>
                    </div>
                    <div className="p-5">
                        <div className="gpm-shimmer h-[280px] w-full rounded-2xl sm:h-[340px]" />
                    </div>
                </div>

                {/* Table / Cards List Shimmer */}
                <div className="overflow-hidden rounded-2xl border border-slate-200/80 bg-white p-5 shadow-xs dark:border-slate-800 dark:bg-slate-900">
                    <div className="mb-4 flex items-center justify-between gap-3">
                        <div className="gpm-shimmer h-5 w-48 rounded-lg" />
                        <div className="gpm-shimmer h-8 w-44 rounded-lg" />
                    </div>
                    <div className="space-y-3">
                        {[0, 1, 2, 3].map((row) => (
                            <div
                                key={row}
                                className="grid grid-cols-12 items-center gap-3"
                            >
                                <div className="gpm-shimmer col-span-2 h-4 rounded-md" />
                                <div className="gpm-shimmer col-span-4 h-4 rounded-md" />
                                <div className="gpm-shimmer col-span-3 h-4 rounded-md" />
                                <div className="gpm-shimmer col-span-3 h-4 rounded-md" />
                            </div>
                        ))}
                    </div>
                </div>
            </div>
        </div>
    );
}
