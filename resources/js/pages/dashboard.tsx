import { Head, usePage } from '@inertiajs/react';
import {
    Activity,
    CircleDollarSign,
    Database,
    ShoppingCart,
    Users,
    Wallet,
} from 'lucide-react';
import { StatCard } from '@/components/dashboard/stat-card';
import { dashboard } from '@/routes';

const months = ['تیر', 'مرداد', 'شهریور', 'مهر', 'آبان', 'آذر'];
const sales = [4.2, 5.1, 4.8, 6.4, 7.1, 8.2];
const format = new Intl.NumberFormat('fa-IR');

export default function Dashboard() {
    const { auth } = usePage().props;
    return (
        <>
            <Head title="داشبورد" />
            <div className="flex min-w-0 flex-1 flex-col gap-6 bg-asa-background p-4 md:p-6 dark:bg-background">
                <section className="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h1 className="text-2xl font-bold">داشبورد مدیریتی</h1>
                        <p className="mt-2 text-sm text-muted-foreground">
                            {auth.user?.name}، خوش آمدید. نمای کلی سامانه آسا
                        </p>
                    </div>
                    <span className="rounded-lg border bg-card px-3 py-2 text-xs text-muted-foreground">
                        پیش‌نمایش · داده‌های نمونه
                    </span>
                </section>
                <section className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    <StatCard
                        title="فروش ماه جاری"
                        value="۸٫۲ میلیارد"
                        detail="تومان — نمونه"
                        icon={CircleDollarSign}
                    />
                    <StatCard
                        title="مشتریان فعال"
                        value="۱۵۰"
                        detail="مشتری — نمونه"
                        icon={Users}
                    />
                    <StatCard
                        title="سفارشات امروز"
                        value="۲۴"
                        detail="سفارش — نمونه"
                        icon={ShoppingCart}
                    />
                    <StatCard
                        title="مطالبات"
                        value="۲٫۴ میلیارد"
                        detail="تومان — نمونه"
                        icon={Wallet}
                    />
                </section>
                <section className="grid gap-4 xl:grid-cols-3">
                    <article className="min-w-0 rounded-xl border bg-card p-5 shadow-sm xl:col-span-2">
                        <h2 className="font-bold">روند فروش ماهانه</h2>
                        <p className="mt-1 text-xs text-muted-foreground">
                            میلیارد تومان · داده آزمایشی
                        </p>
                        <div
                            className="mt-6 flex h-56 items-end gap-2 border-b pb-2 sm:gap-5"
                            dir="rtl"
                        >
                            {sales.map((value, i) => (
                                <div
                                    key={months[i]}
                                    className="flex h-full min-w-0 flex-1 flex-col justify-end gap-2 text-center"
                                >
                                    <span className="text-xs tabular-nums">
                                        {format.format(value)}
                                    </span>
                                    <div
                                        className="mx-auto w-full max-w-16 rounded-t-md bg-asa-primary"
                                        style={{
                                            height: `${(value / 10) * 100}%`,
                                        }}
                                    />
                                    <span className="text-[10px] text-muted-foreground sm:text-xs">
                                        {months[i]}
                                    </span>
                                </div>
                            ))}
                        </div>
                    </article>
                    <article className="rounded-xl border bg-card p-5 shadow-sm">
                        <h2 className="font-bold">فروش به تفکیک شعب</h2>
                        <p className="mt-1 text-xs text-muted-foreground">
                            توزیع فرضی فروش
                        </p>
                        <div
                            className="mx-auto my-6 flex size-36 items-center justify-center rounded-full"
                            style={{
                                background:
                                    'conic-gradient(#00518c 0% 65%, #93c5fd 65% 100%)',
                            }}
                        >
                            <div className="flex size-28 items-center justify-center rounded-full bg-card text-xl font-bold">
                                ۱۰۰٪
                            </div>
                        </div>
                        <div className="space-y-3 text-sm">
                            <div className="flex justify-between">
                                <span>شعبه مرکزی</span>
                                <span>۶۵٪</span>
                            </div>
                            <div className="flex justify-between">
                                <span>سایر شعب</span>
                                <span>۳۵٪</span>
                            </div>
                        </div>
                    </article>
                </section>
                <section className="grid gap-4 lg:grid-cols-2">
                    <article className="rounded-xl border bg-card p-5 shadow-sm">
                        <h2 className="flex items-center gap-2 font-bold">
                            <Activity className="size-5 text-asa-primary" />
                            آخرین فعالیت‌ها
                        </h2>
                        <p className="mt-6 rounded-lg border border-dashed p-6 text-center text-sm text-muted-foreground">
                            هنوز منبع فعالیت‌های سازمان متصل نشده است.
                        </p>
                    </article>
                    <article className="rounded-xl border bg-card p-5 shadow-sm">
                        <h2 className="flex items-center gap-2 font-bold">
                            <Database className="size-5 text-asa-primary" />
                            وضعیت یکپارچه‌سازی هلو
                        </h2>
                        <p className="mt-6 rounded-lg border border-dashed p-6 text-center text-sm text-muted-foreground">
                            اتصال و همگام‌سازی در مراحل بعد پیاده‌سازی می‌شود.
                        </p>
                    </article>
                </section>
            </div>
        </>
    );
}

Dashboard.layout = { breadcrumbs: [{ title: 'داشبورد', href: dashboard() }] };
