import { Copy, Download, History, Image, Pencil, RefreshCw, Trash2, Undo2 } from 'lucide-react';
import { toast } from 'sonner';
import { Button } from '@/components/ui/button';
import { copyToClipboard, formatFileSize, formatPersianDate, getErrorMessage } from '@/lib/image-manager/utils';
import type { ProductImage } from '@/types/image-manager';
export type LibraryOperation = 'rename' | 'replace' | 'delete' | 'restore' | 'history';
export function LibraryImageCard({image,onAction}:{image:ProductImage;onAction:(operation:LibraryOperation,image:ProductImage)=>void}) {
    async function download() {
        if (!image.url) return;
        try {
            const response = await fetch(image.url);
            if (!response.ok) throw new Error('دانلود تصویر ناموفق بود.');
            const url = URL.createObjectURL(await response.blob());
            const anchor = document.createElement('a'); anchor.href=url; anchor.download=image.file_name; document.body.append(anchor); anchor.click(); anchor.remove(); setTimeout(()=>URL.revokeObjectURL(url),1000);
        } catch { toast.error('دانلود مستقیم ممکن نیست؛ لینک تصویر را باز کنید.'); }
    }
    return <article className="overflow-hidden rounded-2xl border bg-card shadow-sm">
        <div className="flex aspect-square items-center justify-center bg-white">{image.preview_url || image.url ? <img loading="lazy" src={image.preview_url || image.url || undefined} alt={image.code} className="size-full object-contain p-3"/> : <Image className="size-12 text-slate-300"/>}</div>
        <div className="space-y-3 p-4"><div className="flex items-center justify-between gap-2"><strong dir="ltr" className="truncate font-mono" title={image.file_name}>{image.file_name}</strong><span className="shrink-0 text-xs text-muted-foreground">{image.status_label}</span></div>
        <div className="flex justify-between text-xs text-muted-foreground"><span dir="ltr">{image.width} × {image.height}</span><span dir="ltr">{formatFileSize(image.optimized_size)}</span></div><p className="text-xs text-muted-foreground">{formatPersianDate(image.deleted_at || image.updated_at)}</p>
        <div className="flex flex-wrap gap-1 border-t pt-3">
        {image.url && <><Button size="icon" variant="outline" title="کپی لینک" aria-label="کپی لینک" onClick={()=>void copyToClipboard(image.url!).then(()=>toast.success('لینک کپی شد.')).catch((e:unknown)=>toast.error(getErrorMessage(e)))}><Copy className="size-4"/></Button><Button size="icon" variant="outline" title="دانلود" aria-label="دانلود" onClick={()=>void download()}><Download className="size-4"/></Button><a className="self-center text-xs underline" href={image.url} target="_blank" rel="noreferrer">باز کردن</a></>}
        {image.can_edit && <><Button size="icon" variant="outline" title="تغییر کد" aria-label="تغییر کد" onClick={()=>onAction('rename',image)}><Pencil className="size-4"/></Button><Button size="icon" variant="outline" title="جایگزینی" aria-label="جایگزینی" onClick={()=>onAction('replace',image)}><RefreshCw className="size-4"/></Button></>}
        {image.can_delete && <Button size="icon" variant="outline" title="حذف" aria-label="حذف" onClick={()=>onAction('delete',image)}><Trash2 className="size-4 text-red-600"/></Button>}
        {image.can_restore && <Button variant="outline" onClick={()=>onAction('restore',image)}><Undo2 className="size-4"/> بازیابی</Button>}
        <Button size="icon" variant="outline" title="تاریخچه" aria-label="تاریخچه" onClick={()=>onAction('history',image)}><History className="size-4"/></Button></div></div></article>;
}
