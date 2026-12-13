import { Link, usePage } from '@inertiajs/react';

import {
    BarChart3,
    Building2,
    Database,
    FileSpreadsheet,
    History,
    LayoutGrid,
    Package,
    Settings,
    ShieldCheck,
    ShoppingCart,
    Target,
    Users,
    Wallet,
    Warehouse,
} from 'lucide-react';

import { NavUser } from '@/components/nav-user';

import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarGroup,
    SidebarGroupLabel,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';

import { dashboard } from '@/routes';
import { edit } from '@/routes/profile';
import { useCurrentUrl } from '@/hooks/use-current-url';

type SidebarPageProps = {
    capabilities?: {
        excelPriceUpdater: boolean;
    };
};

const groups = [
    {
        title: 'بازرگانی',
        items: [
            { title: 'مشتریان', icon: Users },
            { title: 'فروش و سفارشات', icon: ShoppingCart },
            { title: 'محصولات', icon: Package },
            { title: 'انبار و موجودی', icon: Warehouse },
            { title: 'امور مالی', icon: Wallet },
        ],
    },
    {
        title: 'مدیریت سازمان',
        items: [
            { title: 'شعب', icon: Building2 },
            { title: 'کاربران و دسترسی‌ها', icon: ShieldCheck },
            { title: 'گزارش‌ها و تحلیل‌ها', icon: BarChart3 },
            { title: 'اهداف و شاخص‌ها', icon: Target },
        ],
    },
    {
        title: 'سیستم',
        items: [
            { title: 'یکپارچه‌سازی هلو', icon: Database },
            { title: 'تاریخچه فعالیت‌ها', icon: History },
        ],
    },
];

export function AppSidebar() {
    const { isCurrentUrl } = useCurrentUrl();

    const { capabilities } =
        usePage<SidebarPageProps>().props;

    const canAccessExcelPriceUpdater =
        capabilities?.excelPriceUpdater === true;

    return (
        <Sidebar
            side="right"
            collapsible="icon"
            variant="sidebar"
        >
            {/* Brand Header */}

            <SidebarHeader className="border-b border-sidebar-border p-3">
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton
                            size="lg"
                            asChild
                            tooltip="آسا"
                        >
                            <Link href={dashboard()}>
                                <span className="flex size-8 shrink-0 items-center justify-center rounded-md bg-white text-sm font-bold text-asa-navy">
                                    آ
                                </span>

                                <span className="flex min-w-0 flex-col gap-1">
                                    <span className="w-45 rounded px-2 py-1">
                                        <img
                                            src="/assets/images/brand/logo-asa.png"
                                            alt="آسا"
                                            className="h-5 w-full object-contain"
                                        />
                                    </span>

                                    <span className="block w-full text-center text-xs text-slate-300">
                                        سامانه مدیریت سازمانی
                                    </span>
                                </span>
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            <SidebarContent className="gap-1 py-2">

                {/* Overview */}

                <SidebarGroup>
                    <SidebarGroupLabel>
                        نمای کلی
                    </SidebarGroupLabel>

                    <SidebarMenu>
                        <SidebarMenuItem>
                            <SidebarMenuButton
                                asChild
                                isActive={isCurrentUrl(dashboard())}
                                tooltip="داشبورد"
                                className="h-10"
                            >
                                <Link href={dashboard()}>
                                    <LayoutGrid />
                                    <span>داشبورد</span>
                                </Link>
                            </SidebarMenuButton>
                        </SidebarMenuItem>
                    </SidebarMenu>
                </SidebarGroup>

                {/* Exclusive Tools */}

                {canAccessExcelPriceUpdater && (
                    <SidebarGroup>
                        <SidebarGroupLabel>
                            ابزارهای اختصاصی
                        </SidebarGroupLabel>

                        <SidebarMenu>
                            <SidebarMenuItem>
                                <SidebarMenuButton
                                    asChild
                                    tooltip="بروزرسانی قیمت محصولات"
                                    isActive={isCurrentUrl('/tools/excel-prices')}
                                    className="h-10"
                                >
                                    <Link href="/tools/excel-prices">
                                        <FileSpreadsheet />

                                        <span>
                            بروزرسانی قیمت محصولات
                        </span>
                                    </Link>
                                </SidebarMenuButton>
                            </SidebarMenuItem>
                        </SidebarMenu>
                    </SidebarGroup>
                )}

                {/* Organization Modules */}

                {groups.map((group) => (
                    <SidebarGroup key={group.title}>
                        <SidebarGroupLabel>
                            {group.title}
                        </SidebarGroupLabel>

                        <SidebarMenu>
                            {group.items.map((item) => (
                                <SidebarMenuItem key={item.title}>
                                    <SidebarMenuButton
                                        aria-disabled="true"
                                        tabIndex={-1}
                                        tooltip={`${item.title} — به‌زودی`}
                                        className="h-9"
                                    >
                                        <item.icon />

                                        <span className="flex flex-1 items-center justify-between gap-1">
                                            <span>
                                                {item.title}
                                            </span>

                                            <span className="text-[10px]">
                                                به‌زودی
                                            </span>
                                        </span>
                                    </SidebarMenuButton>
                                </SidebarMenuItem>
                            ))}
                        </SidebarMenu>
                    </SidebarGroup>
                ))}

                {/* Account Settings */}

                <SidebarGroup>
                    <SidebarMenu>
                        <SidebarMenuItem>
                            <SidebarMenuButton
                                asChild
                                tooltip="تنظیمات حساب"
                                isActive={isCurrentUrl(edit())}
                            >
                                <Link href={edit()}>
                                    <Settings />
                                    <span>تنظیمات حساب</span>
                                </Link>
                            </SidebarMenuButton>
                        </SidebarMenuItem>
                    </SidebarMenu>
                </SidebarGroup>

            </SidebarContent>

            <SidebarFooter className="border-t border-sidebar-border">
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
