/**
 * فهرست مشتریان و عملیات Sync. جست‌وجو و صفحه‌بندی سمت سرور است،
 * تنها هنگام Job معلق/در حال اجرا وضعیت صف از CRM خوانده می‌شود، نه هلو.
 */
import { Head, Link, router, useForm } from '@inertiajs/react';
import { Plus, RefreshCw, Search, Users } from 'lucide-react';
import { useEffect, useState } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { ChoiceSelect, Field, FormErrors, selectClass } from '@/components/customers/customer-fields';
import { dateFa, moneyFa, numberFa, operationLabels } from '@/components/customers/customer-format';
import type { CustomerListProps } from '@/types/customers';

export default function CustomerIndex({ customers, filters, options, provinces, cities, stats, sync, financial, money_unit }: CustomerListProps) {
    const [filter, setFilter] = useState({
        q: String(filters.q ?? ''), province: String(filters.province ?? ''), city: String(filters.city ?? ''),
        type: String(filters.type ?? ''), owner: String(filters.owner ?? ''), lifecycle: String(filters.lifecycle ?? ''),
        source: String(filters.source ?? ''), blacklist: String(filters.blacklist ?? ''), followup: String(filters.followup ?? ''),
    });
    const [showNew, setShowNew] = useState(false);
    const [submitting, setSubmitting] = useState(false);
    const lead = useForm({ display_name: '', mobile: '' });
    const queued = sync.state?.state === 'queued' || sync.state?.state === 'running';
    useEffect(() => {
        if (!queued || submitting) return;
        const timer = window.setInterval(() => {
            if (document.visibilityState === 'visible') router.reload({ only: ['sync', 'customers', 'stats', 'provinces', 'cities'] });
        }, 5000);
        return () => window.clearInterval(timer);
    }, [queued, submitting]);
    const updateFilter = (key: keyof typeof filter, value: string) => setFilter((old) => ({ ...old, [key]: value, ...(key === 'province' ? { city: '' } : {}) }));
    const search = () => router.get('/customers', Object.fromEntries(Object.entries(filter).filter(([, value]) => value !== '')), { preserveScroll: true });
    const syncNow = () => {
        if (!sync.enabled || queued || submitting) return;
        if (!window.confirm('طرف‌حساب‌های خریدار از هلو خوانده و در CRM به‌روزرسانی شوند؟')) return;
        router.post('/customers/sync', {}, { preserveScroll: true, onStart: () => setSubmitting(true), onFinish: () => setSubmitting(false) });
    };

    return <>
        <Head title="مشتریان" />
        <main dir="rtl" className="flex min-w-0 flex-col gap-5 p-4 md:p-6">
            <header className="flex flex-wrap items-center justify-between gap-4">
                <div className="flex items-center gap-3">
                    <div className="rounded-xl bg-[#00518C] p-3 text-white"><Users className="size-6" /></div>
                    <div><h1 className="text-2xl font-bold">مشتریان</h1><p className="mt-1 text-sm text-muted-foreground">طرف‌حساب‌های هلو و پرونده‌های فروش CRM</p></div>
                </div>
                <div className="flex flex-wrap gap-2">
                    <Button variant="outline" onClick={() => setShowNew(!showNew)}><Plus className="size-4"/> سرنخ جدید</Button>
                    <Button className="bg-[#00518C] text-white hover:bg-[#004578]" onClick={syncNow} disabled={!sync.enabled || submitting || queued}><RefreshCw className={queued ? 'size-4 animate-spin' : 'size-4'}/> همگام‌سازی هلو</Button>
                </div>
            </header>
            <section className="grid grid-cols-2 gap-3 lg:grid-cols-4">
                {[
                    ['کل پرونده‌ها',stats.all],['متصل به هلو',stats.holoo],['بدون مسئول فروش',stats.unassigned],['پیگیری عقب‌افتاده',stats.overdue],
                ].map(([label, value]) => <article key={label} className="rounded-xl border bg-card p-4"><p className="text-xs text-muted-foreground">{label}</p><p className="mt-2 text-2xl font-semibold tabular-nums">{numberFa.format(Number(value))}</p></article>)}
            </section>
            <section className="flex flex-wrap items-center justify-between gap-2 rounded-xl border bg-card px-4 py-3 text-sm">
                <div><span className="text-muted-foreground">آخرین دریافت موفق: </span><span className="font-medium">{dateFa(sync.last_success)}</span><span className="ms-3 text-muted-foreground">{numberFa.format(sync.rows)} طرف حساب</span></div>
                <div className="flex items-center gap-2">
                    {sync.state && <span className="rounded-md bg-muted px-2 py-1 text-xs">{operationLabels[sync.state.state] ?? sync.state.state}</span>}
                    {sync.message && <span dir="ltr" className="break-all text-xs text-red-600">{sync.message}</span>}
                    <Link href="/integrations/holoo" className="text-xs text-[#00518C] underline dark:text-sky-400">مرکز ارتباط</Link>
                </div>
            </section>
            {showNew && <form className="grid gap-3 rounded-xl border bg-card p-4 sm:grid-cols-2" onSubmit={(e) => { e.preventDefault(); lead.post('/customers'); }}>
                <Field label="نام سرنخ"><Input required value={lead.data.display_name} onChange={(e)=>lead.setData('display_name',e.target.value)} maxLength={250}/></Field>
                <Field label="موبایل (اختیاری)"><Input dir="ltr" value={lead.data.mobile} onChange={(e)=>lead.setData('mobile',e.target.value)}/></Field>
                <div className="sm:col-span-2"><FormErrors errors={lead.errors}/><Button type="submit" disabled={lead.processing}>ثبت در CRM</Button></div>
                <p className="text-xs text-muted-foreground sm:col-span-2">سرنخ محلی است و به هلو ارسال یا به‌صورت خودکار با طرف حساب ادغام نمی‌شود.</p>
            </form>}
            <form onSubmit={(e)=>{e.preventDefault(); search();}} className="grid gap-3 rounded-xl border bg-card p-4 sm:grid-cols-2 xl:grid-cols-4">
                <Field label="جست‌وجو"><div className="relative"><Search className="absolute start-3 top-3 size-4 text-muted-foreground"/><Input className="ps-9" value={filter.q} onChange={(e)=>updateFilter('q',e.target.value)} placeholder="نام، کد، تلفن یا موبایل"/></div></Field>
                <Field label="استان هلو"><select className={selectClass} value={filter.province} onChange={(e)=>updateFilter('province', e.target.value)}><option value="">همه استان‌ها</option>{provinces.map((p)=><option key={p}>{p}</option>)}</select></Field>
                <Field label="شهر هلو"><select className={selectClass} value={filter.city} onChange={(e)=>updateFilter('city', e.target.value)}><option value="">همه شهرها</option>{cities.map((p)=><option key={p}>{p}</option>)}</select></Field>
                <Field label="مسئول فروش"><ChoiceSelect options={options.users} value={filter.owner} empty="همه کاربران" onChange={(v)=>updateFilter('owner',v)}/></Field>
                <Field label="دسته مشتری"><ChoiceSelect options={options.types} value={filter.type} empty="همه دسته‌ها" onChange={(v)=>updateFilter('type',v)}/></Field>
                <Field label="وضعیت ارتباط"><select className={selectClass} value={filter.lifecycle} onChange={(e)=>updateFilter('lifecycle',e.target.value)}><option value="">همه وضعیت‌ها</option>{options.lifecycles.map((o)=><option value={o.value} key={o.value}>{o.name}</option>)}</select></Field>
                <Field label="منبع"><select className={selectClass} value={filter.source} onChange={(e)=>updateFilter('source',e.target.value)}><option value="">همه</option><option value="holoo">هلو</option><option value="crm">فقط CRM</option></select></Field>
                <Field label="لیست سیاه هلو"><select className={selectClass} value={filter.blacklist} onChange={(e)=>updateFilter('blacklist',e.target.value)}><option value="">همه</option><option value="yes">در لیست سیاه</option><option value="no">خارج از لیست سیاه</option></select></Field>
                <Field label="پیگیری"><select className={selectClass} value={filter.followup} onChange={(e)=>updateFilter('followup',e.target.value)}><option value="">همه</option><option value="pending">در انتظار انجام</option><option value="overdue">عقب‌افتاده</option></select></Field>
                <div className="flex gap-2 sm:col-span-2 xl:col-span-3 items-end"><Button type="submit">اعمال فیلتر</Button><Button asChild variant="outline"><Link href="/customers">پاک کردن</Link></Button></div>
            </form>
            <section className="overflow-hidden rounded-xl border bg-card">
                <div className="flex items-center justify-between border-b px-4 py-3"><h2 className="font-semibold">فهرست مشتریان</h2><span className="text-xs text-muted-foreground">{numberFa.format(customers.total)} نتیجه</span></div>
                <div className="overflow-x-auto"><table className="w-full text-right text-sm">
                    <thead className="bg-muted/50 text-xs text-muted-foreground"><tr>
                        {['نام و کد','شماره تماس','شهر','دسته / وضعیت','مسئول فروش',...(financial?['مانده هلو']:[]),''].map((label,i)=><th key={i} className="whitespace-nowrap px-4 py-3 font-medium">{label}</th>)}
                    </tr></thead>
                    <tbody className="divide-y">{customers.data.map((row)=><tr key={row.uuid} className="hover:bg-muted/20">
                        <td className="min-w-48 px-4 py-3"><Link href={'/customers/'+row.uuid} className="font-semibold text-[#00518C] hover:underline dark:text-sky-400">{row.name}</Link><div className="mt-1 flex flex-wrap items-center gap-2 text-xs text-muted-foreground"><span dir="ltr">{row.code}</span>{row.synced_at ? <span>هلو</span>:<span>CRM</span>}{row.blacklisted && <span className="rounded bg-red-100 px-1.5 text-red-700 dark:bg-red-950 dark:text-red-300">لیست سیاه</span>}</div>{row.holoo_name && row.holoo_name!==row.name && <div className="text-xs text-muted-foreground">{row.holoo_name}</div>}</td>
                        <td dir="ltr" className="whitespace-nowrap px-4 py-3 text-right tabular-nums">{row.mobile || row.phone || '—'}</td>
                        <td className="px-4 py-3">{[row.province,row.city].filter(Boolean).join(' / ') || '—'}</td>
                        <td className="px-4 py-3"><div>{row.type ?? '—'}</div><div className="text-xs text-muted-foreground">{options.lifecycles.find((o)=>o.value===row.lifecycle)?.name ?? row.lifecycle}</div></td>
                        <td className="px-4 py-3">{row.owner ?? 'بدون مسئول'}</td>
                        {financial && <td className="whitespace-nowrap px-4 py-3 font-medium tabular-nums">{moneyFa(row.balance,money_unit)}</td>}
                        <td className="px-4 py-3"><Button asChild variant="outline" size="sm"><Link href={'/customers/'+row.uuid}>پرونده</Link></Button></td>
                    </tr>)}</tbody>
                </table>{!customers.data.length && <div className="p-10 text-center text-sm text-muted-foreground">مشتری مطابق این فیلتر یافت نشد. برای بار اول از همگام‌سازی هلو استفاده کنید.</div>}</div>
                <footer className="flex items-center justify-between border-t p-4 text-sm"><span>صفحه {numberFa.format(customers.current_page)} از {numberFa.format(customers.last_page)}</span><div className="flex gap-2">{customers.prev_page_url && <Button asChild size="sm" variant="outline"><Link preserveScroll href={customers.prev_page_url}>قبلی</Link></Button>}{customers.next_page_url && <Button asChild size="sm" variant="outline"><Link preserveScroll href={customers.next_page_url}>بعدی</Link></Button>}</div></footer>
            </section>
        </main>
    </>;
}
