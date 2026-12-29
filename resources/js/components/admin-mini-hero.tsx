import React from 'react';

interface AdminMiniHeroProps {
    icon: React.ReactNode;
    title: string;
    subtitle?: React.ReactNode;
    actions?: React.ReactNode;
    badge?: React.ReactNode;
}

/**
 * Reusable Mini Hero banner for admin pages with consistent emerald-teal gradient,
 * non-squishing icon badge, full-width title/subtitle, and clean bottom action bar.
 */
export function AdminMiniHero({ icon, title, subtitle, actions, badge }: AdminMiniHeroProps) {
    return (
        <div className="relative overflow-hidden rounded-3xl bg-gradient-to-r from-[#006565] via-[#00756e] to-teal-700 p-5 sm:p-6 text-white shadow-lg shadow-[#006565]/15">
            <div className="pointer-events-none absolute -right-12 -top-12 h-40 w-40 rounded-full bg-white/10 blur-2xl" />
            <div className="pointer-events-none absolute -bottom-10 left-1/3 h-28 w-28 rounded-full bg-emerald-300/15 blur-xl" />

            <div className="relative flex flex-col gap-4">
                <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3.5">
                    <div className="flex items-start sm:items-center gap-3.5 min-w-0">
                        <span className="flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl bg-white/15 border border-white/20 text-white backdrop-blur-xs shadow-sm">
                            {icon}
                        </span>
                        <div className="min-w-0 flex-1">
                            <h1 className="text-lg font-black tracking-tight text-white sm:text-2xl">
                                {title}
                            </h1>
                            {subtitle && (
                                <p className="mt-0.5 text-xs text-emerald-50/90 sm:text-sm">
                                    {subtitle}
                                </p>
                            )}
                        </div>
                    </div>
                    {badge && <div className="shrink-0 self-start sm:self-center">{badge}</div>}
                </div>

                {actions && (
                    <div className="flex flex-wrap items-center gap-2 border-t border-white/15 pt-3.5">
                        {actions}
                    </div>
                )}
            </div>
        </div>
    );
}
