import { router, usePage } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';

export default function AppPageShimmer() {
    const { url } = usePage();
    const pathname = url.split('?')[0];

    const [visible, setVisible] = useState(true);
    const [fading, setFading] = useState(false);
    const visibleRef = useRef(true);
    const fadeTimerRef = useRef<number | null>(null);
    const hideTimerRef = useRef<number | null>(null);

    const setVisibleSync = (val: boolean) => {
        visibleRef.current = val;
        setVisible(val);
    };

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

    const startRevealCycle = (holdMs = 340) => {
        clearTimers();
        setVisibleSync(true);
        setFading(false);

        fadeTimerRef.current = window.setTimeout(() => {
            setFading(true);
            hideTimerRef.current = window.setTimeout(() => {
                setVisibleSync(false);
            }, 260);
        }, holdMs);
    };

    // Trigger shimmer on first load after login and whenever switching sidebar route
    useEffect(() => {
        startRevealCycle(340);
        return () => clearTimers();
    }, [pathname]);

    // Show shimmer immediately while Inertia fetches a new sidebar menu page
    useEffect(() => {
        const offStart = router.on('start', (event) => {
            const visit = event.detail?.visit as
                | {
                      method?: string;
                      only?: string[];
                      prefetch?: boolean;
                      url?: URL | string;
                  }
                | undefined;

            if (!visit || visit.prefetch) return;
            if (visit.method && visit.method !== 'get') return;
            if (Array.isArray(visit.only) && visit.only.length > 0) return;

            clearTimers();
            setVisibleSync(true);
            setFading(false);
        });

        const offFinish = router.on('finish', () => {
            if (!visibleRef.current) return;
            clearTimers();
            fadeTimerRef.current = window.setTimeout(() => {
                setFading(true);
                hideTimerRef.current = window.setTimeout(() => {
                    setVisibleSync(false);
                }, 260);
            }, 140);
        });

        return () => {
            offStart();
            offFinish();
        };
    }, []);

    if (!visible) return null;

    return (
        <div
            aria-hidden="true"
            className={`absolute inset-0 z-30 overflow-hidden bg-background transition-opacity duration-300 ${
                fading ? 'pointer-events-none opacity-0' : 'opacity-100'
            }`}
        >
            <div className="flex flex-col gap-5 p-4 md:p-6">
                {/* Page Header Shimmer */}
                <div className="flex flex-col gap-3 rounded-2xl border border-slate-200/80 bg-white p-5 shadow-xs sm:flex-row sm:items-center sm:justify-between dark:border-slate-800 dark:bg-slate-900">
                    <div className="space-y-2.5">
                        <div className="gpm-shimmer h-6 w-56 rounded-lg" />
                        <div className="gpm-shimmer h-3.5 w-80 max-w-full rounded-md" />
                    </div>
                    <div className="flex items-center gap-2">
                        <div className="gpm-shimmer h-9 w-28 rounded-xl" />
                        <div className="gpm-shimmer h-9 w-36 rounded-xl" />
                    </div>
                </div>

                {/* 4 KPI Summary Cards Shimmer */}
                <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    {[0, 1, 2, 3].map((i) => (
                        <div
                            key={i}
                            className="flex items-center gap-3.5 rounded-2xl border border-slate-200/80 bg-white p-4 shadow-xs dark:border-slate-800 dark:bg-slate-900"
                        >
                            <div className="gpm-shimmer size-11 shrink-0 rounded-xl" />
                            <div className="min-w-0 flex-1 space-y-2">
                                <div className="gpm-shimmer h-3 w-24 rounded-md" />
                                <div className="gpm-shimmer h-6 w-20 rounded-lg" />
                                <div className="gpm-shimmer h-2.5 w-28 rounded-md" />
                            </div>
                        </div>
                    ))}
                </div>

                {/* Main Table / Data Card Shimmer */}
                <div className="overflow-hidden rounded-2xl border border-slate-200/80 bg-white shadow-xs dark:border-slate-800 dark:bg-slate-900">
                    <div className="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-5 py-4 dark:border-slate-800">
                        <div className="space-y-1.5">
                            <div className="gpm-shimmer h-4 w-48 rounded-md" />
                            <div className="gpm-shimmer h-3 w-64 rounded-md" />
                        </div>
                        <div className="flex items-center gap-2">
                            <div className="gpm-shimmer h-9 w-32 rounded-lg" />
                            <div className="gpm-shimmer h-9 w-48 rounded-lg" />
                        </div>
                    </div>

                    <div className="divide-y divide-slate-100 p-5 dark:divide-slate-800">
                        {[0, 1, 2, 3, 4, 5].map((row) => (
                            <div
                                key={row}
                                className="grid grid-cols-12 items-center gap-3 py-3 first:pt-0 last:pb-0"
                            >
                                <div className="gpm-shimmer col-span-1 h-4 rounded-md" />
                                <div className="gpm-shimmer col-span-3 h-4 rounded-md" />
                                <div className="gpm-shimmer col-span-3 h-4 rounded-md" />
                                <div className="gpm-shimmer col-span-3 h-4 rounded-md" />
                                <div className="gpm-shimmer col-span-2 h-6 rounded-lg" />
                            </div>
                        ))}
                    </div>
                </div>
            </div>
        </div>
    );
}
