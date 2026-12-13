import { Button } from '@/components/ui/button';
import type { PaginationMeta } from '@/types/image-manager';
export function LibraryPagination({meta,onPage,disabled}: {meta:PaginationMeta;onPage:(page:number)=>void;disabled:boolean}) {
    return <div className="flex flex-wrap items-center justify-between gap-3 rounded-xl border bg-card p-3 text-sm"><span>{meta.from ?? 0} تا {meta.to ?? 0} از {meta.total} تصویر</span><div className="flex items-center gap-3"><Button variant="outline" disabled={disabled || meta.current_page<=1} onClick={()=>onPage(meta.current_page-1)}>قبلی</Button><span>{meta.current_page} / {meta.last_page}</span><Button variant="outline" disabled={disabled || meta.current_page>=meta.last_page} onClick={()=>onPage(meta.current_page+1)}>بعدی</Button></div></div>;
}
