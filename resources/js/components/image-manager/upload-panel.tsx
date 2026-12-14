import {Button} from '@/components/ui/button';
import {Input} from '@/components/ui/input';
import {ImageDropzone} from './image-dropzone';
import {formatFileSize, normalizeImageCode} from '@/lib/image-manager/utils';
import type {useImageUpload} from '@/hooks/image-manager/use-image-upload';

export function UploadPanel({limits, upload}: {
    limits: { max_files: number; max_file_size: number; webp_quality: number };
    upload: ReturnType<typeof useImageUpload>
}) {
    const {batch, busy, processing, recovering, connectionError} = upload;
    const disabled = busy || recovering;
    return <section className="space-y-5">
        {recovering && <p role="status">در حال بازیابی گروه...</p>}
        {connectionError &&
            <div role="alert" className="rounded-xl border p-4 text-red-600">{connectionError}<Button variant="outline"
                                                                                                      disabled={disabled}
                                                                                                      onClick={() => void upload.refreshBatch().catch(() => undefined)}>تازه‌سازی
                وضعیت</Button></div>}
        {(!batch || (!batch.is_expired && ['draft', 'processing', 'ready', 'failed'].includes(batch.status) && batch.total_items < limits.max_files)) &&
            <ImageDropzone disabled={disabled || processing || !!connectionError}
                           maxFiles={limits.max_files - (batch?.total_items ?? 0)} maxFileSize={limits.max_file_size}
                           onFilesSelected={files => void upload.uploadFiles(files)}/>}
        {upload.files.filter(f => f.status !== 'uploaded').map(f => <div key={f.id} className="rounded-xl border p-3"><p
            dir="auto">{f.file.name}</p>
            <progress className="w-full" max={100} value={f.progress}/>
            <p className="text-xs text-red-600">{f.error}</p>{f.status === 'failed' &&
                <p className="text-xs">ابتدا وضعیت گروه را بررسی کنید؛ ارسال مجدد فایل ممکن است تصویر تکراری بسازد.</p>}
        </div>)}
        {batch && <>
            <div className="rounded-xl border bg-card p-4"><p>{batch.status_label} — {batch.total_items} تصویر</p>
                <progress className="w-full" max={100} value={batch.progress}/>
                <p className="text-xs text-muted-foreground">کیفیت WebP: {limits.webp_quality}</p></div>
            <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3 2xl:grid-cols-4">{batch.items.map(item => {
                const code = upload.drafts[item.uuid] ?? item.code ?? '';
                const saved = !!item.code && normalizeImageCode(code) === item.code;
                return <article key={item.uuid} className="overflow-hidden rounded-xl border bg-card">
                    <div
                        className="flex aspect-square items-center justify-center bg-white text-slate-500">{item.preview_url ?
                        <img src={item.preview_url} alt={item.original_name}
                             className="h-full w-full object-contain p-3" loading="lazy"/> : item.status_label}</div>
                    <div className="space-y-3 p-4"><p dir="auto" className="truncate text-sm">{item.original_name}</p><p
                        className="text-xs">{item.status_label} · {formatFileSize(item.original_size)} ← {formatFileSize(item.optimized_size)}</p>{item.can_assign_code && <>
                        <label htmlFor={`code-${item.uuid}`} className="text-xs">کد محصول</label><Input
                        id={`code-${item.uuid}`} dir="ltr" value={code} disabled={disabled}
                        onChange={e => upload.setDraft(item.uuid, e.target.value)} onKeyDown={e => {
                        if (e.key === 'Enter' && !disabled && !saved) {
                            e.preventDefault();
                            void upload.assignCode(item.uuid, code);
                        }
                    }}/><Button disabled={disabled || saved || !code.trim()}
                                onClick={() => void upload.assignCode(item.uuid, code)}>{saved ? 'ذخیره شده' : 'ذخیره کد'}</Button></>}{item.status === 'published' &&
                        <p dir="ltr">{item.code}.webp</p>}
                        <div className="flex flex-wrap gap-2">{item.can_retry &&
                            <Button variant="outline" disabled={disabled}
                                    onClick={() => void upload.itemOperation(item.uuid, 'retry')}>پردازش
                                مجدد</Button>}{['ready', 'failed'].includes(item.status) &&
                            <Button variant="outline" disabled={disabled} onClick={() => {
                                if (window.confirm('این تصویر از گروه انتشار حذف شود؟')) void upload.itemOperation(item.uuid, 'cancel');
                            }}>لغو تصویر</Button>}</div>
                        <p role="alert"
                           className="text-xs text-red-600">{upload.errors[item.uuid] || item.error_message}</p></div>
                </article>;
            })}</div>
        </>}
        <div className="sticky bottom-4 flex flex-wrap gap-2 rounded-xl border bg-card p-4 shadow"><Button
            variant="outline" disabled={disabled || processing} onClick={() => {
            if (window.confirm('گروه فعلی در سرور باقی می‌ماند. گروه جدید شروع شود؟')) upload.resetBatch();
        }}>گروه جدید</Button><Button disabled={!upload.canPublish} className="bg-[#00518C] text-white" onClick={() => {
            if (window.confirm('تصاویر با کدهای ذخیره‌شده منتشر شوند؟')) void upload.publishBatch();
        }}>{upload.publishing ? 'در حال انتشار...' : 'انتشار تصاویر'}</Button></div>
    </section>;
}
