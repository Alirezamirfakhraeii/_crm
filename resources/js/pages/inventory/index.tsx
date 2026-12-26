import { Head, Link, router } from '@inertiajs/react';
import { AlertCircle, CalendarClock, Search, Warehouse } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import type { InventoryPageProps, InventoryStock } from '@/types/inventory';

const numberFormat = new Intl.NumberFormat('fa-IR', { maximumFractionDigits: 4 });
const translateDigits = (text: string) => text.replace(/\d/g, (digit) => '۰۱۲۳۴۵۶۷۸۹'[Number(digit)]);
const groupDigits = (text: string) => translateDigits(text.replace(/\B(?=(\d{3})+(?!\d))/g, '٬'));

// Keep decimal text exact (including money beyond JavaScript Number safe integers).
function formatDecimal(value: string | null, toman = false): string {
    if (value === null) return '—';
    const match = /^(-?)(\d+)(?:\.(\d+))?$/.exec(value);
    if (!match) return '—';
    const [, sign, whole, decimals = ''] = match;
    const integer = toman ? whole.slice(0, -1) || '0' : whole;
    const fraction = (toman ? whole.slice(-1) + decimals : decimals).replace(/0+$/, '');
    return (sign ? '−' : '') + groupDigits(integer) + (fraction ? '٫' + translateDigits(fraction) : '');
}

const stockLabels = {
    missing: 'ثبت نشده',
    duplicate: 'کد تکراری',
    inactive: 'غیرفعال',
    unknown: 'نامشخص',
} as const;

function StockCell({ stock, showPrice = true }: { stock: InventoryStock | undefined; showPrice?: boolean }) {
    if (!stock) return <span className="text-muted-foreground">—</span>;
    if (stock.status !== 'known') {
        return (
            <span className={stock.status === 'duplicate' ? 'text-amber-700 dark:text-amber-400' : 'text-muted-foreground'}>
                {stockLabels[stock.status]}
                {showPrice && stock.price !== null && <span className="block text-xs text-muted-foreground">{formatDecimal(stock.price, true)} تومان</span>}
            </span>
        );
    }
    return (
        <div className="space-y-1">
            <div className="font-semibold tabular-nums">
                {formatDecimal(stock.quantity)} <span className="text-xs font-normal text-muted-foreground">{stock.unit}</span>
            </div>
            {showPrice && <div className="whitespace-nowrap text-xs text-muted-foreground">
                {stock.price === null ? 'قیمت نامشخص' : formatDecimal(stock.price, true) + ' تومان'}
            </div>}
        </div>
    );
}

export default function InventoryPage({ connections, warehouses, filters, snapshot_at, stale, price_reference, products }: InventoryPageProps) {
    const [search, setSearch] = useState(filters.q);
    const [connection, setConnection] = useState(String(filters.connection ?? ''));
    const [warehouse, setWarehouse] = useState(String(filters.warehouse ?? ''));
    const activeConnection = connections.find((source) => source.id === filters.connection);
    const submit = (nextConnection = connection, nextWarehouse = warehouses.length === 1 ? '' : warehouse) => {
        router.get('/inventory', {
            ...(nextConnection ? { connection: nextConnection } : {}),
            ...(nextWarehouse ? { warehouse: nextWarehouse } : {}),
            ...(search.trim() ? { q: search.trim() } : {}),
        }, { preserveScroll: true });
    };
    const singleWarehouse = warehouses.length === 1;
    const displayedWarehouses = filters.warehouse === null
        ? warehouses
        : warehouses.filter((item) => item.id === filters.warehouse);

    return (
        <>
            <Head title="انبار و موجودی" />
            <div dir="rtl" className="flex min-w-0 flex-col gap-5 p-4 md:p-6">
                <header className="flex flex-wrap items-center justify-between gap-4">
                    <div className="flex items-center gap-3">
                        <div className="rounded-xl bg-[#00518C] p-3 text-white"><Warehouse className="size-6" /></div>
                        <div>
                            <h1 className="text-2xl font-bold">انبار و موجودی</h1>
                            <p className="mt-1 text-sm text-muted-foreground">موجودی و قیمت فروش محصولات انبار عملیاتی</p>
                        </div>
                    </div>
                    <div className="flex items-center gap-2 rounded-lg border bg-card px-3 py-2 text-sm">
                        <CalendarClock className="size-4 text-muted-foreground" />
                        {snapshot_at ? new Date(snapshot_at).toLocaleString('fa-IR', { timeZone: 'Asia/Tehran', dateStyle: 'medium', timeStyle: 'medium' }) : 'بدون داده دریافتی'}
                        <span className={stale ? 'text-amber-700 dark:text-amber-400' : 'text-emerald-700 dark:text-emerald-400'}>{stale ? 'نیاز به به‌روزرسانی' : 'داده اخیر'}</span>
                    </div>
                </header>
                {activeConnection?.system === 'demo' && (
                    <div className="rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-100">داده‌های ساختگی برای تست محلی؛ موجودی و قیمت واقعی آسا نیستند.</div>
                )}
                <div className="grid gap-3 sm:grid-cols-3">
                    {[
                        ['کدهای قابل نمایش', numberFormat.format(products.total)],
                        ['انبار عملیاتی', singleWarehouse ? warehouses[0].name : numberFormat.format(warehouses.length)],
                        ['مرجع قیمت فروش', price_reference ?? 'تعیین نشده'],
                    ].map(([label, value]) => (
                        <section key={label} className="rounded-xl border bg-card p-4">
                            <p className="text-xs text-muted-foreground">{label}</p>
                            <p className="mt-2 text-xl font-bold">{value}</p>
                        </section>
                    ))}
                </div>
                <form onSubmit={(event) => { event.preventDefault(); submit(); }} className="flex flex-wrap items-end gap-3 rounded-xl border bg-card p-4">
                    <label className="flex min-w-40 flex-1 flex-col gap-1 text-sm">
                        کد یا نام محصول
                        <Input value={search} onChange={(event) => setSearch(event.target.value)} maxLength={100} placeholder="مثلاً 11101-B" />
                    </label>
                    <label className="flex min-w-40 flex-col gap-1 text-sm">
                        منبع داده
                        <select value={connection} onChange={(event) => { setConnection(event.target.value); setWarehouse(''); submit(event.target.value, ''); }} className="h-9 rounded-md border bg-background px-2">
                            {connections.length === 0 && <option value="">منبعی ثبت نشده</option>}
                            {connections.map((source) => <option key={source.id} value={source.id}>{source.name}</option>)}
                        </select>
                    </label>
                    {!singleWarehouse && (
                        <label className="flex min-w-40 flex-col gap-1 text-sm">
                            انبار
                            <select value={warehouse} onChange={(event) => setWarehouse(event.target.value)} className="h-9 rounded-md border bg-background px-2">
                                <option value="">همه انبارها</option>
                                {warehouses.map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}
                            </select>
                        </label>
                    )}
                    <Button type="submit" className="bg-[#00518C] text-white"><Search /> جستجو</Button>
                </form>
                <section className="min-w-0 overflow-hidden rounded-xl border bg-card">
                    <div className="overflow-x-auto">
                        <table className="w-full border-collapse text-right text-sm">
                            <thead className="bg-muted/50 text-xs font-medium text-muted-foreground">
                                <tr>
                                    <th className="min-w-28 p-3">کد محصول</th>
                                    <th className="min-w-52 p-3">نام محصول</th>
                                    <th className="min-w-28 p-3">قیمت مرجع (تومان)</th>
                                    {!singleWarehouse && <th className="min-w-24 p-3">جمع موجودی منتخب</th>}
                                    {displayedWarehouses.map((item) => (
                                        <th key={item.id} className="min-w-32 p-3">
                                            {item.name}
                                            <span className="block font-normal">{singleWarehouse ? 'موجودی انبار' : item.include_in_total ? 'در جمع موجودی' : 'خارج از جمع'}</span>
                                        </th>
                                    ))}
                                </tr>
                            </thead>
                            <tbody>
                                {products.data.map((product) => (
                                    <tr key={product.id} className="border-t hover:bg-muted/30">
                                        <td className="p-3"><span dir="ltr" className="font-mono font-semibold">{product.code}</span></td>
                                        <td className="p-3">{product.name}</td>
                                        <td className="p-3 font-semibold tabular-nums">{formatDecimal(product.reference_price, true)}</td>
                                        {!singleWarehouse && <td className="p-3 font-semibold tabular-nums">{formatDecimal(product.total)}</td>}
                                        {displayedWarehouses.map((item) => <td key={item.id} className="p-3"><StockCell stock={product.stocks[String(item.id)]} showPrice={!singleWarehouse} /></td>)}
                                    </tr>
                                ))}
                                {products.data.length === 0 && (
                                    <tr><td colSpan={(singleWarehouse ? 3 : 4) + displayedWarehouses.length} className="p-12 text-center text-muted-foreground">{connections.length ? 'محصولی مطابق فیلترهای فعلی پیدا نشد.' : 'هنوز هیچ داده‌ای از هلو وارد نشده است.'}</td></tr>
                                )}
                            </tbody>
                        </table>
                    </div>
                    <div className="flex flex-wrap items-center justify-between gap-2 border-t p-3 text-sm">
                        <span>صفحه {numberFormat.format(products.current_page)} از {numberFormat.format(products.last_page)}</span>
                        <div className="flex gap-2">
                            {products.prev_page_url ? <Button asChild size="sm" variant="outline"><Link href={products.prev_page_url} preserveScroll>قبلی</Link></Button> : <Button size="sm" variant="outline" disabled>قبلی</Button>}
                            {products.next_page_url ? <Button asChild size="sm" variant="outline"><Link href={products.next_page_url} preserveScroll>بعدی</Link></Button> : <Button size="sm" variant="outline" disabled>بعدی</Button>}
                        </div>
                    </div>
                </section>
                <div className="flex items-start gap-2 text-xs leading-6 text-muted-foreground">
                    <AlertCircle className="mt-0.5 size-4 shrink-0" />
                    <p>اطلاعات آخرین ورود داده است، نه استعلام لحظه‌ای. موجودی برای رکوردهای فعال و یکتا نمایش داده می‌شود؛ در حالت چند انبار، واحد سنجش باید یکسان باشد. رکورد ثبت‌نشده یا کد تکراری صفر محسوب نمی‌شود.</p>
                </div>
            </div>
        </>
    );
}
