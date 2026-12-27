import { AppContent } from '@/components/app-content';
import AppPageShimmer from '@/components/app-page-shimmer';
import { AppShell } from '@/components/app-shell';
import { AppSidebar } from '@/components/app-sidebar';
import { AppSidebarHeader } from '@/components/app-sidebar-header';
import {
    SppdMobileBottomNav,
    useIsSppdRole,
} from '@/components/sppd/sppd-mobile-bottom-nav';
import type { AppLayoutProps } from '@/types';

export default function AppSidebarLayout({
    children,
    breadcrumbs = [],
}: AppLayoutProps) {
    const isSppdRole = useIsSppdRole();

    return (
        <AppShell variant="sidebar">
            <AppSidebar />
            <AppContent
                variant="sidebar"
                className={`min-w-0 overflow-x-clip ${isSppdRole ? 'pb-20 md:pb-0' : ''}`}
            >
                <AppSidebarHeader breadcrumbs={breadcrumbs} />
                <div className="relative flex flex-1 flex-col">
                    {children}
                    <AppPageShimmer />
                </div>
            </AppContent>
            <SppdMobileBottomNav />
        </AppShell>
    );
}
