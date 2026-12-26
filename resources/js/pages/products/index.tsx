import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft, Image, ImageOff, Package, Search } from 'lucide-react';
import { useState } from 'react';
import { decimal, formatCount, ProductPhoto, SnapshotStamp, StockBadge } from '@/components/catalog/presentation';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import type { CatalogFilters, CatalogPageProps } from '@/types/products';

const selectClass = 'h-9 w-full rounded-md border border-input bg-background px-2 text-sm';

function FilterForm({ connections, filters }: Pick<CatalogPageProps, 'connections' | 'filters'>) {
    const [draft, setDraft] = useState<CatalogFilters>(filters);
    function submit(next: CatalogFilters) {
        const params = {
            ...(next.connection !== null ? { connection: next.connection } : {}),
            ...(next.q.trim() ? { q: next.q.trim() } : {}),
            ...(next.stock ? { stock: next.stock } : {}),
            ...(next.image ? { image: next.image } : {}),
        };
        router.get('/products', params, { preserveScroll: true });
    }
    return (
        <form onSubmit={(event) => { event.preventDefault(); submit(draft); }} className="grid items-end gap-3 rounded-xl border bg-card p-4 sm:grid-cols-2 xl:grid-cols-[2fr_1.2fr_1fr_1fr_auto]">
            <label className="grid gap-1.5 text-sm">
                کد یا نام محصول
                <Input value={draft.q} onChange={(event) => setDraft({ ...draft, q: event.target.value })} placeholder="جستجوی کد یا نام" maxLength={100} />
            </label>
            <label className="grid gap-1.5 text-sm">
                منبع داده
                <select className={selectClass} value={draft.connection ?? ''} onChange={(event) => {
                    const next = { ...draft, connection: Number(event.target.value) || null };
                    setDraft(next);
                    submit(next);
                }}>
                    {!connections.length && <option value="">بدون منبع</option>}
                    {connections.map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}
                </select>
            </label>
            <label className="grid gap-1.5 text-sm">
                موجودی
                <select className={selectClass} value={draft.stock} onChange={(event) => setDraft({ ...draft, stock: event.target.value })}>
                    <option value="">همه</option><option value="available">موجود</option><option value="unavailable">صفر یا منفی</option><option value="unknown">نامشخص</option>
                </select>
            </label>
            <label className="grid gap-1.5 text-sm">
                ثبت تصویر در CRM
                <select className={selectClass} value={draft.image} onChange={(event) => setDraft({ ...draft, image: event.target.value })}>
                    <option value="">همه</option><option value="registered">منتشرشده در CRM</option><option value="missing">ثبت‌نشده / منتشرنشده</option>
                </select>
            </label>
            <div className="flex gap-2">
                <Button type="submit" className="bg-[#00518C] text-white"><Search className="size-4" /> جستجو</Button>
                <Button type="button" variant="outline" onClick={() => submit({ connection: draft.connection, q: '', stock: '', image: '' })}>پاک کردن</Button>
            </div>
        </form>
    );
}

export default function ProductCatalogPage({ connections, filters, stats, products, snapshot_at, stale, price_reference }: CatalogPageProps) {
    const source = connections.find((item) => item.id === filters.connection);
    const query = filters.connection === null ? '' : '?connection=' + filters.connection;
    return (
        <>
            <Head title="محصولات" />
            <div dir="rtl" className="flex min-w-0 flex-col gap-5 p-4 md:p-6">
                <header className="flex flex-wrap items-center justify-between gap-3">
                    <div className="flex items-center gap-3">
                        <div className="rounded-xl bg-[#00518C] p-3 text-white"><Package className="size-6" /></div>
                        <div><h1 className="text-2xl font-bold">محصولات</h1><p className="mt-1 text-sm text-muted-foreground">کاتالوگ و شناسنامه کالاهای هلو</p></div>
                    </div>
                    <SnapshotStamp value={snapshot_at} stale={stale} />
                </header>
                {source?.system === 'demo' && <div className="rounded-lg border border-amber-400 p-3 text-sm text-amber-700 dark:text-amber-300">منبع آزمایشی است؛ این اطلاعات واقعی آسا نیست.</div>}
                <div className="grid gap-3 sm:grid-cols-3">
                    {[
                        { label: 'کدهای تجاری', value: stats.total, icon: Package },
                        { label: 'تصویر منتشرشده در CRM', value: stats.with_image, icon: Image },
                        { label: 'بدون تصویر منتشرشده در CRM', value: stats.total - stats.with_image, icon: ImageOff },
                    ].map((metric) => (
                        <div key={metric.label} className="flex items-center justify-between rounded-xl border bg-card p-4">
                            <div><p className="text-xs text-muted-foreground">{metric.label}</p><p className="mt-2 text-2xl font-bold tabular-nums">{formatCount.format(metric.value)}</p></div>
                            <div className="rounded-lg bg-muted p-3 text-muted-foreground"><metric.icon className="size-5" /></div>
                        </div>
                    ))}
                </div>
                <FilterForm key={JSON.stringify(filters)} connections={connections} filters={filters} />
                <section className="min-w-0 overflow-hidden rounded-xl border bg-card">
                    <div className="flex flex-wrap items-center justify-between gap-2 border-b p-4 text-sm">
                        <span className="font-semibold">{formatCount.format(products.total)} محصول</span>
                        <span className="text-xs text-muted-foreground">مرجع قیمت و موجودی: {price_reference ?? 'تعیین نشده'}</span>
                    </div>
                    <div className="overflow-x-auto">
                        <table className="w-full border-collapse text-right text-sm">
                            <thead className="bg-muted/50 text-xs text-muted-foreground">
                            <tr>
                                <th className="min-w-24 p-3">تصویر</th><th className="min-w-32 p-3">کد محصول</th>
                                <th className="min-w-60 p-3">نام کالا</th>
                                <th className="min-w-36 p-3">قیمت مرجع (تومان)</th><th className="min-w-32 p-3">موجودی</th>
                                <th className="min-w-24 p-3">وضعیت</th><th className="p-3">جزئیات</th>
                            </tr>
                            </thead>
                            <tbody>
                            {products.data.map((product) => {
                                const href = '/products/' + product.id + query;
                                return (
                                    <tr key={product.id} className="border-t transition-colors hover:bg-muted/30">
                                        <td className="p-3"><Link href={href} aria-label={'شناسنامه ' + product.name}><ProductPhoto product={product} /></Link></td>
                                        <td className="p-3"><Link href={href} className="font-mono font-semibold text-[#00518C] hover:underline dark:text-sky-300" dir="ltr">{product.code}</Link></td>
                                        <td className="p-3"><Link href={href} className="font-medium hover:underline">{product.name}</Link></td>
                                        <td className="p-3 font-semibold tabular-nums">{decimal(product.reference_price, true)}</td>
                                        <td className="p-3 tabular-nums">{decimal(product.total)} <span className="text-xs text-muted-foreground">{product.unit}</span></td>
                                        <td className="p-3"><StockBadge value={product.total} /></td>
                                        <td className="p-3"><Button asChild variant="ghost" size="icon"><Link href={href} aria-label={'جزئیات ' + product.code}><ArrowLeft className="size-4" /></Link></Button></td>
                                    </tr>
                                );
                            })}
                            {!products.data.length && <tr><td colSpan={7} className="p-12 text-center text-muted-foreground">{connections.length ? 'محصولی مطابق فیلتر پیدا نشد.' : 'هنوز داده‌ای از هلو وارد نشده است.'}</td></tr>}
                            </tbody>
                        </table>
                    </div>
                    <div className="flex items-center justify-between border-t p-3 text-sm">
                        <span>صفحه {formatCount.format(products.current_page)} از {formatCount.format(products.last_page)}</span>
                        <div className="flex gap-2">
                            {products.prev_page_url ? <Button variant="outline" size="sm" asChild><Link href={products.prev_page_url} preserveScroll>قبلی</Link></Button> : <Button variant="outline" size="sm" disabled>قبلی</Button>}
                            {products.next_page_url ? <Button variant="outline" size="sm" asChild><Link href={products.next_page_url} preserveScroll>بعدی</Link></Button> : <Button variant="outline" size="sm" disabled>بعدی</Button>}
                        </div>
                    </div>
                </section>
                <p className="text-xs leading-6 text-muted-foreground">موجودی و قیمت از آخرین دریافت انبار مرجع هستند؛ کد تکراری یا موجودی نامعلوم به‌صورت نامشخص نمایش داده می‌شود. تصاویر ثبت‌نشده می‌توانند مستقیماً از CDN بارگذاری شوند؛ آمار و فیلتر تصویر فقط وضعیت انتشار در CRM را نشان می‌دهند.</p>
            </div>
        </>
    );
}
