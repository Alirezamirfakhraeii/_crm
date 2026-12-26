import { CalendarClock, ImageOff } from 'lucide-react';
import { useState } from 'react';
import type { CatalogProduct } from '@/types/products';

export const formatCount = new Intl.NumberFormat('fa-IR');
const persianDigits = (value: string) => value.replace(/\d/g, (digit) => '۰۱۲۳۴۵۶۷۸۹'[Number(digit)]);

// Never coerce money to Number; the DB result is exact decimal text in IRR.
export function decimal(value: string | null, toman = false): string {
    if (value === null) return '—';
    const match = /^(-?)(\d+)(?:\.(\d+))?$/.exec(value);
    if (!match) return '—';
    const [, sign, whole, fraction = ''] = match;
    const integer = toman ? whole.slice(0, -1) || '0' : whole;
    const decimals = (toman ? whole.slice(-1) + fraction : fraction).replace(/0+$/, '');
    return (sign ? '−' : '') + persianDigits(integer.replace(/\B(?=(\d{3})+(?!\d))/g, '٬')) + (decimals ? '٫' + persianDigits(decimals) : '');
}

export function dateLabel(value: string | null): string {
    return value ? new Date(value).toLocaleString('fa-IR', { timeZone: 'Asia/Tehran', dateStyle: 'medium', timeStyle: 'medium' }) : '—';
}

export function ProductPhoto({ product, large = false }: { product: CatalogProduct; large?: boolean }) {
    const [failedUrls, setFailedUrls] = useState<string[]>([]);
    const url = [product.image_url, product.image_fallback_url]
        .find((candidate): candidate is string => typeof candidate === 'string' && candidate.length > 0 && !failedUrls.includes(candidate)) ?? null;
    return (
        <div className={`flex shrink-0 items-center justify-center overflow-hidden rounded-lg border bg-muted/40 ${large ? 'aspect-square w-full max-w-72' : 'size-16'}`}>
            {url !== null ? (
                <img key={url} src={url} alt={product.name} loading={large ? 'eager' : 'lazy'} decoding="async" referrerPolicy="no-referrer" onError={() => setFailedUrls((previous) => previous.includes(url) ? previous : [...previous, url])} className="size-full object-contain" />
            ) : (
                <div className="flex flex-col items-center gap-1 p-1 text-muted-foreground">
                    <ImageOff className={large ? 'size-10' : 'size-5'} />
                    {large && <span className="text-xs">تصویر در دسترس نیست</span>}
                </div>
            )}
        </div>
    );
}

export function StockBadge({ value }: { value: string | null }) {
    // Sign/zero checks on exact decimals rather than floating-point conversion.
    const available = value !== null && !value.startsWith('-') && /[1-9]/.test(value);
    const tone = value === null ? 'bg-amber-500/10 text-amber-700 dark:text-amber-300' : available ? 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-300' : 'bg-muted text-muted-foreground';
    return <span className={`inline-flex rounded-full px-2.5 py-1 text-xs font-medium ${tone}`}>{value === null ? 'نامشخص' : available ? 'موجود' : 'صفر یا منفی'}</span>;
}

export function SnapshotStamp({ value, stale }: { value: string | null; stale: boolean }) {
    return (
        <div className="flex flex-wrap items-center gap-2 rounded-lg border bg-card px-3 py-2 text-xs">
            <CalendarClock className="size-4 text-muted-foreground" />
            <span>{value ? 'آخرین دریافت: ' + dateLabel(value) : 'هنوز داده دریافت نشده'}</span>
            <span className={stale ? 'text-amber-700 dark:text-amber-400' : 'text-emerald-700 dark:text-emerald-400'}>{stale ? 'نیاز به به‌روزرسانی' : 'داده اخیر'}</span>
        </div>
    );
}
