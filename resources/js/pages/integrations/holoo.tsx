/**
 * داشبورد مرکز ارتباط هلو.
 * داده‌ها از HolooMonitorController و HolooMonitorReader می‌آیند.
 * Refresh فقط دیتابیس CRM را می‌خواند؛ دکمه‌های عملیات درخواست POST به صف می‌فرستند.
 * تمام زمان‌ها با ساعت تهران و ثانیه نمایش داده می‌شوند؛ ASA-017 عملیات مشتریان را در تاریخچه اضافه می‌کند.
 */
import { Head, Link, router } from '@inertiajs/react';
import { Activity, Clock3, Database, RefreshCw, Server, Webhook } from 'lucide-react';
import { useEffect, useState } from 'react';
import { Button } from '@/components/ui/button';
import type { HolooMonitor, HolooMonitorPageProps, HttpFilter } from '@/types/holoo-monitor';

const fa = new Intl.NumberFormat('fa-IR');
const formatDate = (value: string | null | undefined) =>
    value ? new Date(value).toLocaleString('fa-IR', { timeZone: 'Asia/Tehran', dateStyle: 'medium', timeStyle: 'medium' }) : '—';

const stateLabels = {
    online: 'ارتباط برقرار',
    error: 'بررسی ناموفق',
    unknown: 'هنوز بررسی نشده',
    stale: 'وضعیت قدیمی؛ نیازمند بررسی',
    disabled: 'غیرفعال',
};

const operations: Record<string, string> = {
    queued: 'در انتظار Worker',
    running: 'در حال اجرا',
    succeeded: 'موفق',
    failed: 'ناموفق',
};

const tableNames: Record<string, string> = {
    customer: 'طرف حساب‌ها', product: 'محصولات', mainGroup: 'گروه اصلی',
    sideGroup: 'گروه فرعی', resInvoice: 'فاکتور تک‌فروشی', orderDetail: 'سفارشات',
    invoice: 'فاکتورها', preInvoiceDetail: 'پیش‌فاکتورها',
};

/** وضعیت HTTP از نتیجه تجاری پاسخ مستقل است؛ 200 الزاماً موفقیت عملیات هلو نیست. */
function HttpStatus({ status }: { status: number | null }) {
    const color = status === null || status >= 400
        ? 'bg-red-100 text-red-800 dark:bg-red-950 dark:text-red-300'
        : status >= 300
            ? 'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-300'
            : 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300';
    return <span className={`inline-flex rounded-md px-2 py-1 text-xs font-medium ${color}`}>{status ?? 'بدون پاسخ'}</span>;
}

/** نمایش پیغام صف؛ با دریافت داده جدید از CRM خودکار تغییر می‌کند. */
function OperationStatus({ operation }: { operation: HolooMonitor['operations']['probe'] }) {
    return operation ? <p className="mt-1 text-xs text-muted-foreground">{operations[operation.state]} · {formatDate(operation.updated_at)}</p> : null;
}

function isBusy(operation: HolooMonitor['operations']['probe']) {
    return operation?.state === 'queued' || operation?.state === 'running';
}

export default function HolooMonitorPage({ monitor, can_manage }: HolooMonitorPageProps) {
    const [submitting, setSubmitting] = useState(false);

    // هر 20 ثانیه فقط گزارش محلی تازه می‌شود؛ در تب مخفی یا هنگام ارسال فرم غیرفعال است.
    useEffect(() => {
        if (submitting) return;
        const timer = window.setInterval(() => {
            if (document.visibilityState === 'visible') router.reload({ only: ['monitor'] });
        }, 20000);
        return () => window.clearInterval(timer);
    }, [submitting]);

    const run = (operation: 'probe' | 'sync') => {
        if (submitting || !can_manage || !monitor.enabled || isBusy(monitor.operations[operation])) return;
        if (operation === 'sync' && !window.confirm('موجودی و قیمت انبار عدل از هلو خوانده و در CRM به‌روزرسانی شود؟')) return;
        router.post('/integrations/holoo/operations/' + operation, {}, {
            preserveScroll: true,
            onStart: () => setSubmitting(true),
            onFinish: () => setSubmitting(false),
        });
    };
    const setFilter = (value: HttpFilter) => {
        router.get('/integrations/holoo', { status: value }, { preserveScroll: true, preserveState: true });
    };

    return (
        <>
            <Head title="مرکز ارتباط هلو" />
            <main dir="rtl" className="flex min-w-0 flex-col gap-5 p-4 md:p-6">
                <header className="flex flex-wrap items-start justify-between gap-4">
                    <div className="flex items-center gap-3">
                        <div className="rounded-xl bg-[#00518C] p-3 text-white"><Activity className="size-6" /></div>
                        <div><h1 className="text-2xl font-bold">مرکز ارتباط هلو</h1>
                            <p className="mt-1 text-sm text-muted-foreground">{monitor.name} · وضعیت اتصال، وب‌هوک و همگام‌سازی</p></div>
                    </div>
                    <Button variant="outline" onClick={() => router.reload({ only: ['monitor'] })} disabled={submitting}>
                        <RefreshCw className="size-4" /> تازه‌سازی گزارش
                    </Button>
                </header>
                <section className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                    <div className="rounded-xl border bg-card p-4">
                        <div className="flex items-center gap-2 text-xs text-muted-foreground"><Server className="size-4"/> وضعیت ارتباط</div>
                        <div className={`mt-3 flex items-center gap-2 text-lg font-bold ${monitor.state === 'online' ? 'text-emerald-700 dark:text-emerald-400' : monitor.state === 'error' ? 'text-red-700 dark:text-red-400' : 'text-muted-foreground'}`}>
                            <span className={`size-2 rounded-full ${monitor.state === 'online' ? 'bg-emerald-500' : monitor.state === 'error' ? 'bg-red-500' : 'bg-amber-500'}`}/>{stateLabels[monitor.state]}
                        </div>
                        {monitor.health_error && <p dir="ltr" className="mt-2 break-all text-xs text-red-600">{monitor.health_error}</p>}
                    </div>
                    <div className="rounded-xl border bg-card p-4">
                        <p className="flex items-center gap-2 text-xs text-muted-foreground"><Clock3 className="size-4"/> آخرین بررسی سلامت</p>
                        <p className="mt-3 font-semibold tabular-nums">{formatDate(monitor.last_check_at)}</p>
                        <p className="mt-2 text-xs text-muted-foreground">آخرین موفقیت: {formatDate(monitor.last_success_at)}</p>
                    </div>
                    <div className="rounded-xl border bg-card p-4">
                        <p className="text-xs text-muted-foreground">آخرین پاسخ HTTP</p>
                        <div className="mt-3 flex items-center gap-2">{monitor.last_http ? <HttpStatus status={monitor.last_http.status}/> : '—'}<span className="text-xs">{formatDate(monitor.last_http?.at)}</span></div>
                        {monitor.last_request && <p className="mt-2 text-xs text-muted-foreground">آخرین تلاش: {formatDate(monitor.last_request.at)} · {monitor.last_request.status ?? 'بدون پاسخ'}</p>}
                    </div>
                    <div className="rounded-xl border bg-card p-4">
                        <p className="text-xs text-muted-foreground">میانگین زمان درخواست (۲۴ ساعت)</p>
                        <p className="mt-3 text-2xl font-bold tabular-nums">{monitor.http.avg_ms === null ? '—' : fa.format(monitor.http.avg_ms)} <span className="text-xs font-normal">ms</span></p>
                        <p className="mt-2 text-xs text-muted-foreground">{fa.format(monitor.http.total)} درخواست ثبت‌شده</p>
                    </div>
                </section>

                <section className="grid gap-4 lg:grid-cols-2">
                    <article className="rounded-xl border bg-card p-4">
                        <h2 className="flex items-center gap-2 font-semibold"><Database className="size-5 text-muted-foreground"/> همگام‌سازی موجودی و قیمت</h2>
                        <dl className="mt-4 grid grid-cols-2 gap-3 text-sm">
                            <dt className="text-muted-foreground">انبار مرجع</dt><dd className="font-medium">{monitor.inventory.warehouse}</dd>
                            <dt className="text-muted-foreground">آخرین داده ذخیره‌شده</dt><dd>{formatDate(monitor.inventory.last_synced_at)}</dd>
                            <dt className="text-muted-foreground">آخرین تلاش ثبت‌شده</dt><dd>{formatDate(monitor.inventory.last_attempt_at)}</dd>
                            <dt className="text-muted-foreground">نتیجه اجرا</dt><dd>{operations[monitor.inventory.status ?? ''] ?? '—'}</dd>
                            <dt className="text-muted-foreground">ردیف پردازش‌شده</dt><dd>{fa.format(monitor.inventory.rows)}</dd>
                        </dl>
                        {monitor.inventory.error && <p dir="ltr" className="mt-3 break-all text-xs text-red-600">{monitor.inventory.error}</p>}
                        {can_manage && <div className="mt-4 border-t pt-4">
                            <Button disabled={!monitor.enabled || submitting || isBusy(monitor.operations.sync)} onClick={() => run('sync')} className="bg-[#00518C] text-white hover:bg-[#004578]"><RefreshCw className="size-4"/> به‌روزرسانی انبار عدل</Button>
                            <OperationStatus operation={monitor.operations.sync}/>
                        </div>}
                    </article>
                    <article className="rounded-xl border bg-card p-4">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <h2 className="flex items-center gap-2 font-semibold"><Webhook className="size-5 text-muted-foreground"/> وضعیت وب‌هوک در هلو</h2>
                            <span className={`rounded-md px-2 py-1 text-xs ${monitor.webhook.fresh && monitor.webhook.running === true ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300' : 'bg-muted text-muted-foreground'}`}>
                                {!monitor.webhook.fresh || monitor.webhook.running === null ? 'نامشخص' : monitor.webhook.running ? 'در حال اجرا' : 'متوقف'}
                            </span>
                        </div>
                        <p className="mt-2 text-xs text-muted-foreground">آخرین دریافت وضعیت: {formatDate(monitor.webhook.checked_at)}</p>
                        <div className="mt-3 grid gap-2 sm:grid-cols-2">
                            {monitor.webhook.tables.map((table) => <div key={table.name} className="flex items-center justify-between gap-2 rounded-lg border px-2.5 py-2 text-xs">
                                <span>{tableNames[table.name] ?? table.name}</span>
                                <span className={monitor.webhook.fresh && table.subscribed === true ? 'text-emerald-700 dark:text-emerald-400' : 'text-muted-foreground'}>{!monitor.webhook.fresh || table.subscribed === null ? 'نامشخص' : table.subscribed ? 'ثبت‌شده در هلو' : 'ثبت‌نشده'}</span>
                            </div>)}
                        </div>
                        <p className="mt-3 text-xs leading-relaxed text-muted-foreground">ثبت جدول در هلو به معنی دریافت رویداد توسط CRM نیست. دریافت و مدیریت وب‌هوک CRM هنوز فعال نشده است.</p>
                        {monitor.webhook.fresh && [monitor.webhook.error, monitor.webhook.subscription_error].filter(Boolean).map((error, i) =>
                            <p dir="ltr" key={i} className="mt-1 break-all text-xs text-amber-700 dark:text-amber-400">{error}</p>)}
                        {can_manage && <div className="mt-4 border-t pt-4">
                            <Button variant="outline" disabled={!monitor.enabled || submitting || isBusy(monitor.operations.probe)} onClick={() => run('probe')}><Activity className="size-4"/> بررسی اتصال و وب‌هوک</Button>
                            <OperationStatus operation={monitor.operations.probe}/>
                        </div>}
                    </article>
                </section>

                <section className="rounded-xl border bg-card">
                    <div className="flex flex-wrap items-center justify-between gap-2 border-b p-4">
                        <div><h2 className="font-semibold">درخواست‌های API</h2><p className="mt-1 text-xs text-muted-foreground">شمارش ۲۴ ساعت اخیر؛ جدول شامل تاریخچه نگهداری‌شده است.</p></div>
                        <select aria-label="فیلتر وضعیت HTTP" className="rounded-md border bg-background px-3 py-2 text-sm" value={monitor.filter} onChange={(event) => setFilter(event.target.value as HttpFilter)}>
                            <option value="all">همه وضعیت‌ها</option><option value="2xx">۲xx</option><option value="3xx">۳xx</option><option value="4xx">۴xx</option><option value="5xx">۵xx</option><option value="no_response">بدون پاسخ</option>
                        </select>
                    </div>
                    <div className="grid grid-cols-2 gap-3 border-b p-4 sm:grid-cols-3 xl:grid-cols-6">
                        {[
                            ['کل درخواست‌ها', monitor.http.total], ['2xx', monitor.http.ok], ['3xx', monitor.http.redirects],
                            ['4xx', monitor.http.client_errors], ['5xx', monitor.http.server_errors], ['بدون پاسخ', monitor.http.no_response],
                        ].map(([label, value]) => <div className="rounded-lg bg-muted/40 p-3" key={label}><p className="text-xs text-muted-foreground">{label}</p><p className="mt-1 text-xl font-semibold tabular-nums">{fa.format(Number(value))}</p></div>)}
                    </div>
                    <div className="overflow-x-auto">
                        <table className="w-full text-right text-sm">
                            <thead className="bg-muted/40 text-xs text-muted-foreground"><tr>{['زمان پاسخ', 'Endpoint', 'متد', 'HTTP', 'زمان (ms)'].map((name) => <th key={name} className="whitespace-nowrap px-4 py-3 font-medium">{name}</th>)}</tr></thead>
                            <tbody className="divide-y">{monitor.logs.data.map((log) => <tr key={log.id}>
                                <td className="whitespace-nowrap px-4 py-3 tabular-nums">{formatDate(log.at)}</td>
                                <td className="px-4 py-3 font-mono text-xs" dir="ltr">{log.endpoint}</td><td className="px-4 py-3 font-mono text-xs">{log.method}</td>
                                <td className="px-4 py-3"><HttpStatus status={log.status}/></td><td className="px-4 py-3 tabular-nums">{fa.format(log.duration_ms)}</td>
                            </tr>)}</tbody>
                        </table>
                        {!monitor.logs.data.length && <p className="p-7 text-center text-sm text-muted-foreground">در این فیلتر هنوز درخواستی ثبت نشده است.</p>}
                    </div>
                    <div className="flex items-center justify-between border-t p-4 text-sm">
                        <span>صفحه {fa.format(monitor.logs.current_page)}</span>
                        <div className="flex gap-2">
                            {monitor.logs.prev_page_url && <Button asChild variant="outline" size="sm"><Link preserveScroll href={monitor.logs.prev_page_url}>قبلی</Link></Button>}
                            {monitor.logs.next_page_url && <Button asChild variant="outline" size="sm"><Link preserveScroll href={monitor.logs.next_page_url}>بعدی</Link></Button>}
                        </div>
                    </div>
                </section>
                <section className="rounded-xl border bg-card">
                    <h2 className="border-b p-4 font-semibold">آخرین اجراهای ثبت‌شده</h2>
                    <div className="overflow-x-auto">
                        <table className="w-full text-right text-sm">
                            <thead className="bg-muted/40 text-xs text-muted-foreground"><tr>{['عملیات','شروع','پایان','نتیجه','ردیف','خطا'].map((name) => <th className="whitespace-nowrap px-4 py-3 font-medium" key={name}>{name}</th>)}</tr></thead>
                            <tbody className="divide-y">{monitor.history.map((run) => <tr key={run.id}>
                                <td className="whitespace-nowrap px-4 py-3">{run.resource === 'health' ? 'بررسی اتصال' : run.resource === 'customers' ? 'همگام‌سازی مشتریان' : 'همگام‌سازی موجودی'}</td>
                                <td className="whitespace-nowrap px-4 py-3">{formatDate(run.started_at)}</td><td className="whitespace-nowrap px-4 py-3">{formatDate(run.finished_at)}</td>
                                <td className="px-4 py-3">{operations[run.status] ?? run.status}</td><td className="px-4 py-3">{fa.format(run.rows)}</td>
                                <td dir="ltr" className="px-4 py-3 text-xs">{run.error ?? '—'}</td>
                            </tr>)}</tbody>
                        </table>
                        {!monitor.history.length && <p className="p-7 text-center text-sm text-muted-foreground">هنوز اجرایی ثبت نشده است.</p>}
                    </div>
                </section>
            </main>
        </>
    );
}
