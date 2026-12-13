import { Images, ShieldCheck } from 'lucide-react';

export function ImageManagerHeader() {
    return (
        <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div className="flex items-center gap-4">
                <div className="flex size-14 shrink-0 items-center justify-center rounded-2xl bg-[#102D4F] text-white shadow-sm">
                    <Images className="size-7" />
                </div>

                <div className="space-y-1">
                    <h1 className="text-xl font-bold tracking-tight sm:text-2xl">
                        مدیریت تصاویر
                    </h1>

                    <p className="text-sm text-muted-foreground">
                        آپلود، بهینه‌سازی و مدیریت تصاویر محصولات آسا
                    </p>
                </div>
            </div>

            <div className="flex w-fit items-center gap-2 rounded-full border bg-card px-3 py-1.5 text-xs text-muted-foreground">
                <ShieldCheck className="size-4 text-emerald-600" />

                سیستم مدیریت تصاویر آسا
            </div>
        </div>
    );
}
