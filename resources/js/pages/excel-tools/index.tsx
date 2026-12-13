import { Head } from '@inertiajs/react';
import {
    AlertCircle,
    Download,
    FileSpreadsheet,
    Info,
    LoaderCircle,
    RotateCcw,
} from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';

import { ExcelFileInput } from '@/components/excel-tools/excel-file-input';
import {
    Alert,
    AlertDescription,
    AlertTitle,
} from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';

type FileKey = 'file1' | 'file2' | 'file3';

type ExcelFiles = Record<FileKey, File | null>;

type ValidationErrors = Partial<Record<FileKey, string[]>>;

const initialFiles: ExcelFiles = {
    file1: null,
    file2: null,
    file3: null,
};

const fields: {
    key: FileKey;
    title: string;
    description: string;
}[] = [
    {
        key: 'file1',
        title: 'فایل اصلی محصولات',
        description: 'فایل اصلی شامل اطلاعات و تصاویر محصولات.',
    },
    {
        key: 'file2',
        title: 'فایل مرجع اول',
        description: 'فایل حاوی کد محصولات و قیمت‌های جدید.',
    },
    {
        key: 'file3',
        title: 'فایل مرجع دوم',
        description: 'فایل تکمیلی قیمت‌ها با اولویت بالاتر.',
    },
];

function getCsrfHeaders(): Record<string, string> {
    const cookie = document.cookie
        .split('; ')
        .find((item) => item.startsWith('XSRF-TOKEN='));

    if (cookie) {
        return {
            'X-XSRF-TOKEN': decodeURIComponent(
                cookie.slice('XSRF-TOKEN='.length),
            ),
        };
    }

    const token = document.querySelector<HTMLMetaElement>(
        'meta[name="csrf-token"]',
    )?.content;

    return token ? { 'X-CSRF-TOKEN': token } : {};
}

export default function ExcelPriceUpdater() {
    const [files, setFiles] = useState<ExcelFiles>(initialFiles);
    const [errors, setErrors] = useState<ValidationErrors>({});
    const [processing, setProcessing] = useState(false);
    const [generalError, setGeneralError] = useState('');

    const selectedCount = Object.values(files).filter(Boolean).length;
    const ready = selectedCount === 3;

    function updateFile(key: FileKey, file: File | null) {
        setFiles((previous) => ({
            ...previous,
            [key]: file,
        }));

        setErrors((previous) => ({
            ...previous,
            [key]: undefined,
        }));

        setGeneralError('');
    }

    function resetFiles() {
        setFiles({ ...initialFiles });
        setErrors({});
        setGeneralError('');
    }

    async function processFiles() {
        if (!ready || processing) {
            return;
        }

        setProcessing(true);
        setErrors({});
        setGeneralError('');

        try {
            const formData = new FormData();

            for (const field of fields) {
                const file = files[field.key];

                if (file) {
                    formData.append(field.key, file);
                }
            }

            const response = await fetch(
                '/tools/excel-prices/process',
                {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        Accept: 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        ...getCsrfHeaders(),
                    },
                    body: formData,
                },
            );

            if (response.status === 422) {
                const data = await response.json();

                setErrors(data.errors ?? {});
                setGeneralError(
                    data.message || 'اطلاعات فایل‌ها را بررسی کنید.',
                );

                return;
            }

            const statusMessages: Record<number, string> = {
                401: 'لطفاً مجدداً وارد حساب کاربری شوید.',
                403: 'شما مجوز دسترسی به این ابزار را ندارید.',
                413: 'حجم فایل‌ها بیشتر از محدودیت سرور است.',
                419: 'نشست شما منقضی شده است. صفحه را تازه‌سازی کنید.',
                429: 'تعداد درخواست‌ها بیش از حد مجاز است.',
            };

            if (!response.ok) {
                const data = await response.json().catch(() => null);

                throw new Error(
                    statusMessages[response.status] ||
                    data?.message ||
                    'پردازش فایل‌ها ناموفق بود.',
                );
            }

            const disposition =
                response.headers.get('content-disposition') || '';

            if (!disposition.includes('attachment')) {
                throw new Error('فایل خروجی معتبر دریافت نشد.');
            }

            const blob = await response.blob();

            const filename =
                disposition.match(/filename="?([^";]+)"?/i)?.[1] ||
                `updated_prices_${Date.now()}.xlsx`;

            const url = URL.createObjectURL(blob);
            const link = document.createElement('a');

            link.href = url;
            link.download = filename;

            document.body.appendChild(link);
            link.click();
            link.remove();

            window.setTimeout(
                () => URL.revokeObjectURL(url),
                1000,
            );

            toast.success('فایل قیمت محصولات با موفقیت آماده شد.');
        } catch (error) {
            const message =
                error instanceof Error
                    ? error.message
                    : 'خطایی در پردازش فایل‌ها رخ داد.';

            setGeneralError(message);
            toast.error(message);
        } finally {
            setProcessing(false);
        }
    }

    return (
        <>
            <Head title="بروزرسانی قیمت محصولات" />

            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                {/* Page Header */}

                <div className="flex flex-wrap items-center justify-between gap-4">
                    <div className="space-y-2">
                        <Badge variant="outline">
                            ابزارهای اختصاصی
                        </Badge>

                        <h1 className="text-2xl font-bold tracking-tight">
                            بروزرسانی قیمت محصولات
                        </h1>

                        <p className="text-sm text-muted-foreground">
                            مدیریت و بروزرسانی گروهی قیمت محصولات
                            از طریق فایل‌های اکسل
                        </p>
                    </div>

                    <div className="flex size-14 items-center justify-center rounded-2xl border bg-card text-primary">
                        <FileSpreadsheet className="size-7" />
                    </div>
                </div>

                <div className="grid items-start gap-6 xl:grid-cols-3">
                    {/* Upload Form */}

                    <Card className="xl:col-span-2">
                        <CardHeader>
                            <div className="flex items-center justify-between gap-3">
                                <div className="space-y-2">
                                    <CardTitle>
                                        بارگذاری فایل‌ها
                                    </CardTitle>

                                    <CardDescription>
                                        هر سه فایل اکسل را انتخاب کنید.
                                    </CardDescription>
                                </div>

                                <Badge variant="secondary">
                                    {selectedCount.toLocaleString('fa-IR')}
                                    {' از ۳ فایل'}
                                </Badge>
                            </div>

                            <div
                                role="progressbar"
                                aria-label="تعداد فایل‌های انتخاب‌شده"
                                aria-valuenow={selectedCount}
                                aria-valuemin={0}
                                aria-valuemax={3}
                                className="mt-3 h-2 overflow-hidden rounded-full bg-muted"
                            >
                                <div
                                    className="h-full rounded-full bg-primary transition-all duration-300"
                                    style={{
                                        width: `${(selectedCount / 3) * 100}%`,
                                    }}
                                />
                            </div>
                        </CardHeader>

                        <CardContent className="space-y-6">
                            {generalError && (
                                <Alert variant="destructive">
                                    <AlertCircle className="size-4" />

                                    <AlertTitle>
                                        خطا در پردازش
                                    </AlertTitle>

                                    <AlertDescription>
                                        {generalError}
                                    </AlertDescription>
                                </Alert>
                            )}

                            {fields.map((field) => (
                                <ExcelFileInput
                                    key={field.key}
                                    title={field.title}
                                    description={field.description}
                                    file={files[field.key]}
                                    error={errors[field.key]?.[0]}
                                    disabled={processing}
                                    onChange={(file) =>
                                        updateFile(field.key, file)
                                    }
                                />
                            ))}

                            <div className="flex flex-col gap-3 border-t pt-5 sm:flex-row">
                                <Button
                                    type="button"
                                    className="h-12 flex-1 gap-2"
                                    disabled={!ready || processing}
                                    onClick={processFiles}
                                >
                                    {processing ? (
                                        <>
                                            <LoaderCircle className="size-5 animate-spin" />

                                            در حال پردازش...
                                        </>
                                    ) : (
                                        <>
                                            <Download className="size-5" />

                                            پردازش و دانلود فایل نهایی
                                        </>
                                    )}
                                </Button>

                                <Button
                                    type="button"
                                    variant="outline"
                                    className="h-12 gap-2"
                                    disabled={
                                        processing || selectedCount === 0
                                    }
                                    onClick={resetFiles}
                                >
                                    <RotateCcw className="size-4" />

                                    پاک کردن
                                </Button>
                            </div>

                            {processing && (
                                <p
                                    aria-live="polite"
                                    className="text-center text-xs text-muted-foreground"
                                >
                                    لطفاً تا پایان پردازش صفحه را نبندید.
                                </p>
                            )}
                        </CardContent>
                    </Card>

                    {/* Instructions */}

                    <div className="space-y-4">
                        <Card>
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2 text-base">
                                    <Info className="size-5 text-primary" />

                                    راهنمای استفاده
                                </CardTitle>
                            </CardHeader>

                            <CardContent className="space-y-4 text-sm leading-7 text-muted-foreground">
                                <p>
                                    ۱. فایل اصلی محصولات را انتخاب کنید.
                                </p>

                                <p>
                                    ۲. دو فایل مرجع قیمت را بارگذاری کنید.
                                </p>

                                <p>
                                    ۳. فایل‌ها باید دارای ستون‌های
                                    <code className="mx-1 rounded bg-muted px-1.5 py-0.5">
                                        code
                                    </code>
                                    و
                                    <code className="mx-1 rounded bg-muted px-1.5 py-0.5">
                                        price
                                    </code>
                                    باشند.
                                </p>

                                <p>
                                    ۴. در صورت تکرار کد محصول، قیمت فایل
                                    مرجع دوم اولویت دارد.
                                </p>
                            </CardContent>
                        </Card>

                        <Alert>
                            <FileSpreadsheet className="size-4" />

                            <AlertTitle>
                                ساختار فایل خروجی
                            </AlertTitle>

                            <AlertDescription className="leading-7">
                                قیمت محصولات منطبق بروزرسانی می‌شود
                                و سایر قیمت‌ها بدون تغییر باقی می‌مانند.
                                خروجی با فرمت XLSX دانلود خواهد شد.
                            </AlertDescription>
                        </Alert>
                    </div>
                </div>
            </div>
        </>
    );
}
