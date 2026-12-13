import { Link } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';
import { useEffect, useState } from 'react';
import {
    SidebarGroup,
    SidebarGroupLabel,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    SidebarMenuSub,
    SidebarMenuSubButton,
    SidebarMenuSubItem,
} from '@/components/ui/sidebar';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { cn } from '@/lib/utils';
import type { NavGroup, NavItem } from '@/types';

type NavMainProps = {
    items?: NavItem[];
    groups?: NavGroup[];
};

export function NavMain({ items, groups }: NavMainProps) {
    const { isCurrentUrl } = useCurrentUrl();

    const normalizedGroups: NavGroup[] = groups ?? (items ? [{ items }] : []);

    const [openMenus, setOpenMenus] = useState<Record<string, boolean>>(() => {
        const initial: Record<string, boolean> = {};
        for (const group of normalizedGroups) {
            for (const item of group.items) {
                if (item.items && item.items.length > 0) {
                    const hasActiveChild = item.items.some(
                        (sub) =>
                            sub.isActive ??
                            (sub.href ? isCurrentUrl(sub.href) : false),
                    );
                    if (hasActiveChild) {
                        initial[item.title] = true;
                    }
                }
            }
        }
        return initial;
    });

    useEffect(() => {
        setOpenMenus((prev) => {
            let changed = false;
            const next = { ...prev };
            for (const group of normalizedGroups) {
                for (const item of group.items) {
                    if (item.items && item.items.length > 0) {
                        const hasActiveChild = item.items.some(
                            (sub) =>
                                sub.isActive ??
                                (sub.href ? isCurrentUrl(sub.href) : false),
                        );
                        if (hasActiveChild && !next[item.title]) {
                            next[item.title] = true;
                            changed = true;
                        }
                    }
                }
            }
            return changed ? next : prev;
        });
    }, [normalizedGroups, isCurrentUrl]);

    const toggleSubmenu = (title: string) => {
        setOpenMenus((prev) => ({
            ...prev,
            [title]: !prev[title],
        }));
    };

    return (
        <div className="flex flex-col gap-3 py-1">
            {normalizedGroups.map((group, groupIndex) => (
                <SidebarGroup key={group.title ?? groupIndex} className="px-3 py-0">
                    {group.title && (
                        <SidebarGroupLabel className="px-3 pb-1.5 text-[10.5px] font-extrabold tracking-wider text-teal-200/80 uppercase select-none">
                            {group.title}
                        </SidebarGroupLabel>
                    )}
                    <SidebarMenu className="gap-1">
                        {group.items.map((item) => {
                            const hasChildren =
                                Array.isArray(item.items) &&
                                item.items.length > 0;

                            if (hasChildren) {
                                const hasActiveChild = item.items!.some(
                                    (sub) =>
                                        sub.isActive ??
                                        (sub.href
                                            ? isCurrentUrl(sub.href)
                                            : false),
                                );
                                const isOpen = Boolean(openMenus[item.title]);

                                return (
                                    <SidebarMenuItem key={item.title}>
                                        <SidebarMenuButton
                                            type="button"
                                            onClick={() =>
                                                toggleSubmenu(item.title)
                                            }
                                            tooltip={{ children: item.title }}
                                            className={cn(
                                                'transition-all duration-200 rounded-xl px-3 py-2 cursor-pointer',
                                                hasActiveChild
                                                    ? 'bg-white/15 font-bold text-white ring-1 ring-white/20 hover:bg-white/20 hover:text-white'
                                                    : 'font-medium text-teal-50/90 hover:bg-white/12 hover:text-white',
                                            )}
                                        >
                                            <div className="flex min-w-0 flex-1 items-center gap-3">
                                                {item.icon && (
                                                    <item.icon
                                                        size={18}
                                                        className={cn(
                                                            'shrink-0 transition-colors',
                                                            hasActiveChild
                                                                ? 'text-white'
                                                                : 'text-teal-200/80',
                                                        )}
                                                    />
                                                )}
                                                <span className="truncate">
                                                    {item.title}
                                                </span>
                                            </div>
                                            <ChevronRight
                                                className={cn(
                                                    'ml-auto size-4 shrink-0 text-teal-200/80 transition-transform duration-200',
                                                    isOpen && 'rotate-90',
                                                )}
                                            />
                                        </SidebarMenuButton>

                                        {isOpen && (
                                            <SidebarMenuSub className="mt-1 border-l-2 border-white/20 pl-2.5">
                                                {item.items!.map((sub) => {
                                                    const subActive =
                                                        sub.isActive ??
                                                        (sub.href
                                                            ? isCurrentUrl(
                                                                  sub.href,
                                                              )
                                                            : false);

                                                    return (
                                                        <SidebarMenuSubItem
                                                            key={sub.title}
                                                        >
                                                            <SidebarMenuSubButton
                                                                asChild
                                                                isActive={
                                                                    subActive
                                                                }
                                                                className={cn(
                                                                    'h-8 rounded-lg px-2.5 transition-all duration-150',
                                                                    subActive
                                                                        ? 'bg-white font-bold !text-[#006565] shadow-md shadow-black/15 data-[active=true]:bg-white data-[active=true]:!text-[#006565] hover:bg-white hover:!text-[#006565]'
                                                                        : 'text-xs font-medium text-teal-50/85 hover:bg-white/12 hover:text-white',
                                                                )}
                                                            >
                                                                <Link
                                                                    href={
                                                                        sub.href ??
                                                                        '#'
                                                                    }
                                                                    prefetch
                                                                    className={cn(
                                                                        'flex w-full items-center gap-2',
                                                                        subActive &&
                                                                            '!text-[#006565]',
                                                                    )}
                                                                >
                                                                    {sub.icon && (
                                                                        <sub.icon
                                                                            className={cn(
                                                                                'size-3.5 shrink-0',
                                                                                subActive
                                                                                    ? '!text-[#006565]'
                                                                                    : 'text-teal-200/80',
                                                                            )}
                                                                        />
                                                                    )}
                                                                    <span
                                                                        className={cn(
                                                                            'truncate text-xs',
                                                                            subActive &&
                                                                                '!text-[#006565] font-bold',
                                                                        )}
                                                                    >
                                                                        {
                                                                            sub.title
                                                                        }
                                                                    </span>
                                                                </Link>
                                                            </SidebarMenuSubButton>
                                                        </SidebarMenuSubItem>
                                                    );
                                                })}
                                            </SidebarMenuSub>
                                        )}
                                    </SidebarMenuItem>
                                );
                            }

                            const active =
                                item.isActive ??
                                (item.href ? isCurrentUrl(item.href) : false);

                            return (
                                <SidebarMenuItem key={item.title}>
                                    <SidebarMenuButton
                                        asChild
                                        isActive={active}
                                        tooltip={{ children: item.title }}
                                        className={cn(
                                            'transition-all duration-200 rounded-xl px-3 py-2',
                                            active
                                                ? 'bg-white font-bold !text-[#006565] shadow-md shadow-black/15 data-[active=true]:bg-white data-[active=true]:!text-[#006565] hover:bg-white hover:!text-[#006565]'
                                                : 'font-medium text-teal-50/90 hover:bg-white/12 hover:text-white active:bg-white/15',
                                        )}
                                    >
                                        <Link
                                            href={item.href ?? '#'}
                                            prefetch
                                            className={cn(
                                                'flex w-full items-center',
                                                active && '!text-[#006565]',
                                            )}
                                        >
                                            <div className="flex min-w-0 items-center gap-3">
                                                {item.icon && (
                                                    <item.icon
                                                        size={18}
                                                        className={cn(
                                                            'shrink-0 transition-colors',
                                                            active
                                                                ? '!text-[#006565]'
                                                                : 'text-teal-200/80 group-hover:text-white',
                                                        )}
                                                    />
                                                )}
                                                <span
                                                    className={cn(
                                                        'truncate',
                                                        active
                                                            ? '!text-[#006565] font-bold'
                                                            : '',
                                                    )}
                                                >
                                                    {item.title}
                                                </span>
                                            </div>
                                        </Link>
                                    </SidebarMenuButton>
                                </SidebarMenuItem>
                            );
                        })}
                    </SidebarMenu>
                </SidebarGroup>
            ))}
        </div>
    );
}
