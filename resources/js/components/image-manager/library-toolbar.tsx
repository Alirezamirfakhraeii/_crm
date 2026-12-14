import { RefreshCw, Search } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import type { ImageLibraryFilters, ImageLibrarySort } from '@/types/image-manager';
export function LibraryToolbar({ filters, onChange, onRefresh }: { filters: ImageLibraryFilters; onChange: (changes: Partial<ImageLibraryFilters>) => void; onRefresh: () => void }) {
    return <div className="flex flex-wrap items-center gap-3 rounded-xl border bg-card p-4">
        <div className="relative min-w-48 flex-1"><Search className="absolute start-3 top-3 size-4 text-muted-foreground"/><Input className="ps-9" aria-label="جستجوی تصاویر" placeholder="جستجوی کد یا نام تصویر" value={filters.search} maxLength={100} onChange={(e) => onChange({search:e.target.value})}/></div>
        <select aria-label="مرتب‌سازی" className="h-10 rounded-md border bg-background px-3 text-sm" value={filters.sort} onChange={(e) => onChange({sort:e.target.value as ImageLibrarySort})}>
            <option value="newest">جدیدترین</option><option value="oldest">قدیمی‌ترین</option><option value="code_asc">کد صعودی</option><option value="code_desc">کد نزولی</option><option value="size_asc">کم‌حجم‌ترین</option><option value="size_desc">پرحجم‌ترین</option>
        </select>
        <select aria-label="تعداد در صفحه" className="h-10 rounded-md border bg-background px-3 text-sm" value={filters.per_page} onChange={(e) => onChange({per_page:Number(e.target.value) as ImageLibraryFilters['per_page']})}>{[12,24,48,96].map(n=><option key={n} value={n}>{n} تصویر</option>)}</select>
        <Button variant="outline" onClick={onRefresh} aria-label="تازه‌سازی"><RefreshCw className="size-4"/></Button>
    </div>;
}
