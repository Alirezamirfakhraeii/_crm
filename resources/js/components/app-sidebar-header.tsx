import { usePage } from '@inertiajs/react';
import { CalendarDays } from 'lucide-react';
import { Breadcrumbs } from '@/components/breadcrumbs';
import { SidebarTrigger } from '@/components/ui/sidebar';
import type { BreadcrumbItem } from '@/types';

export function AppSidebarHeader({
    breadcrumbs = [],
}: {
    breadcrumbs?: BreadcrumbItem[];
}) {
    const { auth } = usePage().props;
    const date = new Intl.DateTimeFormat('fa-IR-u-ca-persian', {
        dateStyle: 'full',
        timeZone: 'Asia/Tehran',
    }).format(new Date());
    return (
        <header className="flex min-h-16 shrink-0 items-center justify-between gap-3 border-b bg-card px-4 md:px-6">
            <div className="flex min-w-0 items-center gap-3">
                <SidebarTrigger />
                <Breadcrumbs breadcrumbs={breadcrumbs} />
            </div>
            <div className="flex items-center gap-4 text-xs text-muted-foreground">
                <span className="hidden items-center gap-2 sm:flex">
                    <CalendarDays className="size-4" />
                    {date}
                </span>
                <span className="font-medium text-foreground">
                    {auth.user?.name}
                </span>
            </div>
        </header>
    );
}
