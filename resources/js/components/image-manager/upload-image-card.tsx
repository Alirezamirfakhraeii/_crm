import {
    CheckCircle2,
    CircleAlert,
    FileImage,
    Loader2,
    Save,
} from 'lucide-react';

import { useState } from 'react';

import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

import {
    formatFileSize,
    normalizeImageCode,
} from '@/lib/image-manager/utils';

import type {
    ImageUploadItem,
} from '@/types/image-manager';

interface UploadImageCardProps {
    item: ImageUploadItem;
    saving: boolean;
    disabled: boolean;
    error?: string;

    onSaveCode: (
        uuid: string,
        code: string,
    ) => Promise<boolean>;
}

export function UploadImageCard({
                                    item,
                                    saving,
                                    disabled,
                                    error,
                                    onSaveCode,
                                }: UploadImageCardProps) {
    const [code, setCode] = useState(item.code ?? '');

    const normalizedCode = normalizeImageCode(code);

    const saved =
        Boolean(item.code) &&
        normalizedCode === item.code;

    const processing =
        item.status === 'uploaded' ||
        item.status === 'processing' ||
        item.status === 'publishing';

    const failed = item.status === 'failed';

    const published = item.status === 'published';

    async function saveCode() {
        const success = await onSaveCode(
            item.uuid,
            normalizedCode,
        );

        if (success) {
            setCode(normalizedCode);
        }
    }

    return (
        <article className="overflow-hidden rounded-2xl border bg-card shadow-sm">
            <div className="relative flex aspect-square items-center justify-center overflow-hidden bg-white">
                {item.preview_url ? (
                    <img
                        src={item.preview_url}
                        alt={item.original_name}
                        loading="lazy"
                        className="h-full w-full object-contain p-3"
                    />
                ) : processing ? (
                    <div className="flex flex-col items-center gap-3 text-slate-500">
                        <Loader2 className="size-9 animate-spin text-[#00518C]" />

                        <span className="text-xs">
                            در حال پردازش تصویر
                        </span>
                    </div>
                ) : published ? (
                    <CheckCircle2 className="size-14 text-emerald-600" />
                ) : (
                    <FileImage className="size-12 text-slate-300" />
                )}

                {item.compression_percentage !== null && (
                    <div
                        dir="ltr"
                        className="absolute left-3 top-3 rounded-lg bg-slate-900/80 px-2.5 py-1 text-xs font-medium text-white"
                    >
                        WebP
                    </div>
                )}
            </div>

            <div className="space-y-4 p-4">
                <div>
                    <p
                        dir="auto"
                        title={item.original_name}
                        className="truncate text-sm font-medium"
                    >
                        {item.original_name}
                    </p>

                    <div className="mt-1 flex items-center gap-1.5 text-xs text-muted-foreground">
                        {processing && (
                            <Loader2 className="size-3 animate-spin" />
                        )}

                        {failed && (
                            <CircleAlert className="size-3 text-red-500" />
                        )}

                        {(item.status === 'ready' ||
                            published) && (
                            <CheckCircle2 className="size-3 text-emerald-600" />
                        )}

                        {item.status_label}
                    </div>
                </div>

                <div className="grid grid-cols-2 gap-2 rounded-xl bg-muted/50 p-3 text-xs">
                    <div>
                        <p className="text-muted-foreground">
                            حجم اولیه
                        </p>

                        <p dir="ltr" className="mt-1 text-right font-medium">
                            {formatFileSize(item.original_size)}
                        </p>
                    </div>

                    <div>
                        <p className="text-muted-foreground">
                            حجم نهایی
                        </p>

                        <p dir="ltr" className="mt-1 text-right font-medium">
                            {formatFileSize(item.optimized_size)}
                        </p>
                    </div>

                    {item.width !== null &&
                        item.height !== null && (
                            <div>
                                <p className="text-muted-foreground">
                                    ابعاد تصویر
                                </p>

                                <p dir="ltr" className="mt-1 text-right">
                                    {item.width} × {item.height}
                                </p>
                            </div>
                        )}

                    {item.compression_percentage !== null && (
                        <div>
                            <p className="text-muted-foreground">
                                تغییر حجم
                            </p>

                            <p
                                dir="ltr"
                                className={
                                    item.compression_percentage >= 0
                                        ? 'mt-1 text-right font-bold text-emerald-600'
                                        : 'mt-1 text-right font-bold text-amber-600'
                                }
                            >
                                {item.compression_percentage.toFixed(1)}%
                            </p>
                        </div>
                    )}
                </div>

                {item.can_assign_code && (
                    <div className="space-y-2">
                        <label
                            htmlFor={`code-${item.uuid}`}
                            className="text-xs font-medium"
                        >
                            کد محصول
                        </label>

                        <div className="flex gap-2">
                            <Input
                                id={`code-${item.uuid}`}
                                dir="ltr"
                                value={code}
                                maxLength={100}
                                disabled={saving || disabled}
                                placeholder="12002"
                                className="font-mono"
                                onChange={(event) =>
                                    setCode(event.target.value)
                                }
                                onKeyDown={(event) => {
                                    if (
                                        event.key === 'Enter' &&
                                        !saving &&
                                        !disabled &&
                                        normalizedCode
                                    ) {
                                        event.preventDefault();
                                        void saveCode();
                                    }
                                }}
                            />

                            <Button
                                type="button"
                                variant="outline"
                                size="icon"
                                title="ذخیره کد"
                                aria-label="ذخیره کد"
                                disabled={
                                    saving ||
                                    disabled ||
                                    saved ||
                                    !normalizedCode
                                }
                                onClick={() => void saveCode()}
                            >
                                {saving ? (
                                    <Loader2 className="size-4 animate-spin" />
                                ) : saved ? (
                                    <CheckCircle2 className="size-4 text-emerald-600" />
                                ) : (
                                    <Save className="size-4" />
                                )}
                            </Button>
                        </div>

                        {normalizedCode && (
                            <p
                                dir="ltr"
                                className="truncate text-right font-mono text-xs text-muted-foreground"
                            >
                                {normalizedCode}.webp
                            </p>
                        )}

                        {saved && (
                            <p className="text-xs text-emerald-600">
                                کد محصول ذخیره شد.
                            </p>
                        )}

                        {!saved && item.code && (
                            <p className="text-xs text-amber-600">
                                تغییر کد هنوز ذخیره نشده است.
                            </p>
                        )}
                    </div>
                )}

                {published && (
                    <div className="rounded-lg bg-emerald-500/10 p-3 text-center">
                        <p className="text-xs text-emerald-600">
                            تصویر منتشر شد
                        </p>

                        <p dir="ltr" className="mt-1 font-mono text-sm">
                            {item.code}.webp
                        </p>
                    </div>
                )}

                {(error || item.error_message) && (
                    <div
                        role="alert"
                        className="rounded-lg bg-red-500/10 p-3 text-xs leading-6 text-red-600"
                    >
                        {error || item.error_message}
                    </div>
                )}
            </div>
        </article>
    );
}
