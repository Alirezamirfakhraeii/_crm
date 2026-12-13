import { useState } from 'react';
import { Images, Loader2 } from 'lucide-react';
import { useImageLibrary } from '@/hooks/image-manager/use-image-library';
import type { ProductImage } from '@/types/image-manager';
import { LibraryToolbar } from './library-toolbar';
import { LibraryPagination } from './library-pagination';
import { LibraryImageCard } from './library-image-card';
import type { LibraryOperation } from './library-image-card';
import { RenameImageDialog } from './rename-image-dialog';
import { ReplaceImageDialog } from './replace-image-dialog';
import { DeleteImageDialog } from './delete-image-dialog';
import { RestoreImageDialog } from './restore-image-dialog';
import { ImageActivityDialog } from './image-activity-dialog';
export function ImageLibrary({status='published'}:{status?:'published'|'deleted'}) {
    const library=useImageLibrary(status);const [selection,setSelection]=useState<{operation:LibraryOperation;image:ProductImage}|null>(null);
    const dialogs={rename:RenameImageDialog,replace:ReplaceImageDialog,delete:DeleteImageDialog,restore:RestoreImageDialog};
    const Operation=selection&&selection.operation!=='history'?dialogs[selection.operation]:null;
    return <section className="space-y-4"><LibraryToolbar filters={library.filters} onChange={library.updateFilters} onRefresh={library.refresh}/>
    {library.loading?<div role="status" className="flex min-h-64 items-center justify-center gap-2"><Loader2 className="size-5 animate-spin"/> در حال دریافت تصاویر...</div>:library.error?<p role="alert" className="rounded-xl border p-4 text-red-600">{library.error}</p>:!library.result?.data.length?<div className="flex min-h-64 flex-col items-center justify-center gap-3 rounded-xl border bg-card"><Images className="size-10 text-muted-foreground"/>تصویری یافت نشد.</div>:<><div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3 2xl:grid-cols-4">{library.result.data.map(image=><LibraryImageCard key={image.uuid} image={image} onAction={(operation,item)=>setSelection({operation,image:item})}/>)}</div><LibraryPagination meta={library.result.meta} disabled={library.loading} onPage={page=>library.updateFilters({page})}/></>}
    {selection?.operation==='history'&&<ImageActivityDialog key={selection.image.uuid} image={selection.image} onClose={()=>setSelection(null)}/>}
    {selection&&Operation&&<Operation key={`${selection.image.uuid}:${selection.operation}`} image={selection.image} onClose={()=>setSelection(null)} onSuccess={library.refresh}/>}</section>;
}
