import { Breadcrumbs } from '@/components/breadcrumbs';
import { SidebarTrigger } from '@/components/ui/sidebar';
import { type BreadcrumbItem as BreadcrumbItemType, type SharedData } from '@/types';
import { Link, usePage } from '@inertiajs/react';
import { Bell } from 'lucide-react';

export function AppSidebarHeader({ breadcrumbs = [] }: { breadcrumbs?: BreadcrumbItemType[] }) {
    const { auth, unreadCount, org, companyNote } = usePage<SharedData>().props;
    return (
        <header className="bg-card sticky top-0 z-20 flex h-12 shrink-0 items-center gap-3 border-b px-4">
            <SidebarTrigger className="-ml-1" />
            <Breadcrumbs breadcrumbs={breadcrumbs} />
            <div className="ml-auto flex items-center gap-4 text-xs">
                <span className="text-muted-foreground hidden lg:inline" title={companyNote}>
                    Data s.d. <span className="text-foreground font-medium">{org?.latestDate ?? '–'}</span> · Sintetis
                </span>
                <span className="hidden items-center gap-1.5 md:flex">
                    <span className="bg-secondary text-secondary-foreground rounded px-1.5 py-0.5 font-medium">{auth.user.role_label}</span>
                    <span className="text-muted-foreground">{auth.user.scope_label}</span>
                </span>
                <Link href="/notifications" className="hover:bg-accent relative rounded p-1.5" aria-label={`Notifikasi, ${unreadCount} belum dibaca`}>
                    <Bell className="size-4" />
                    {unreadCount > 0 && (
                        <span className="bg-destructive absolute -top-0.5 -right-0.5 min-w-4 rounded-full px-1 text-center text-[10px] leading-4 font-semibold text-white">
                            {unreadCount > 99 ? '99+' : unreadCount}
                        </span>
                    )}
                </Link>
            </div>
        </header>
    );
}
