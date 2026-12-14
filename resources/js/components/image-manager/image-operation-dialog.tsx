import { useState } from 'react';
import { toast } from 'sonner';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { imageManagerApi } from '@/lib/image-manager/api';
import { getErrorMessage, normalizeImageCode, validateImageCode, validateImageFile } from '@/lib/image-manager/utils';
import type { ProductImage } from '@/types/image-manager';
import type { LibraryOperation } from './library-image-card';
export interface OperationProps {image:ProductImage;onClose:()=>void;onSuccess:()=>void;}
export function ImageOperationDialog({image,onClose,onSuccess,operation}:OperationProps & {operation:Exclude<LibraryOperation,'history'>}) {
    const [code,setCode]=useState(image.code); const [file,setFile]=useState<File|null>(null); const [busy,setBusy]=useState(false); const [error,setError]=useState('');
    const titles={rename:'تغییر کد تصویر',replace:'جایگزینی تصویر',delete:'حذف تصویر',restore:'بازیابی تصویر'};
    async function submit(){ if(busy)return; setError('');
        const validation=operation==='rename'?validateImageCode(code):operation==='replace'?(file?validateImageFile(file):'تصویر جدید را انتخاب کنید.'):null;
        if(validation){setError(validation);return;} setBusy(true);
        try { switch(operation){case 'rename':await imageManagerApi.renameImage(image.uuid,normalizeImageCode(code));break;case 'replace':if(!file)return;await imageManagerApi.replaceImage(image.uuid,file);break;case 'delete':await imageManagerApi.deleteImage(image.uuid);break;case 'restore':await imageManagerApi.restoreImage(image.uuid);break;} toast.success('عملیات انجام شد.');onSuccess();onClose(); } catch(e){setError(getErrorMessage(e));} finally{setBusy(false);}
    }
    return <Dialog open onOpenChange={(open)=>{if(!open&&!busy)onClose();}}><DialogContent dir="rtl" onEscapeKeyDown={(e)=>{if(busy)e.preventDefault();}} onPointerDownOutside={(e)=>{if(busy)e.preventDefault();}}><DialogHeader><DialogTitle>{titles[operation]}</DialogTitle><DialogDescription dir="ltr">{image.file_name}</DialogDescription></DialogHeader><form className="space-y-4" onSubmit={(e)=>{e.preventDefault();void submit();}}>
    {operation==='rename'&&<><label htmlFor="new-image-code">کد جدید</label><Input id="new-image-code" dir="ltr" value={code} maxLength={100} disabled={busy} onChange={e=>setCode(e.target.value)}/><p className="text-sm text-amber-600">تغییر کد، لینک قبلی تصویر را از اعتبار می‌اندازد.</p></>}
    {operation==='replace'&&<><label htmlFor="replacement-file">تصویر جدید</label><Input id="replacement-file" type="file" accept="image/jpeg,image/png,image/webp" disabled={busy} onChange={e=>setFile(e.target.files?.[0]??null)}/><p className="text-sm text-muted-foreground">تصویر جدید به WebP تبدیل می‌شود و کد فعلی حفظ خواهد شد.</p></>}
    {operation==='delete'&&<p className="text-sm text-amber-600">تصویر از کتابخانه عمومی حذف می‌شود و لینک فعلی دیگر قابل استفاده نخواهد بود. بازیابی منوط به وجود نسخه آرشیوی است.</p>}
    {operation==='restore'&&<p className="text-sm">تصویر با همان کد قبلی به کتابخانه بازگردانده شود؟</p>}
    {error&&<p role="alert" className="text-sm text-red-600">{error}</p>}<div className="flex justify-end gap-2"><Button type="button" variant="outline" disabled={busy} onClick={onClose}>انصراف</Button><Button type="submit" disabled={busy||(operation==='rename'&&normalizeImageCode(code)===image.code)} variant={operation==='delete'?'destructive':'default'}>{busy?'در حال انجام...':'تأیید'}</Button></div></form></DialogContent></Dialog>;
}
