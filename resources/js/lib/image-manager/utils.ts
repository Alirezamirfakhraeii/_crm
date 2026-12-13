export const MAX_IMAGE_FILES = 50;

export const MAX_IMAGE_SIZE = 20 * 1024 * 1024;

export const ALLOWED_IMAGE_TYPES = [
    'image/jpeg',
    'image/png',
    'image/webp',
];

export function formatFileSize(
    bytes: number | null | undefined,
): string {
    if (bytes === null || bytes === undefined) {
        return '—';
    }

    if (bytes < 1024) {
        return `${bytes} B`;
    }

    if (bytes < 1024 * 1024) {
        return `${(bytes / 1024).toFixed(1)} KB`;
    }

    if (bytes < 1024 * 1024 * 1024) {
        return `${(bytes / (1024 * 1024)).toFixed(2)} MB`;
    }

    return `${(bytes / (1024 * 1024 * 1024)).toFixed(2)} GB`;
}

export function formatPersianNumber(
    value: number,
): string {
    return new Intl.NumberFormat('fa-IR').format(value);
}

export function formatPersianDate(
    value: string | null | undefined,
): string {
    if (!value) {
        return '—';
    }

    const date = new Date(value);

    if (Number.isNaN(date.getTime())) {
        return '—';
    }

    return new Intl.DateTimeFormat('fa-IR', {
        dateStyle: 'medium',
        timeStyle: 'short',
        timeZone: 'Asia/Tehran',
    }).format(date);
}

export function normalizeImageCode(
    value: string,
): string {
    return value
        .trim()
        .replace(/[۰-۹]/g, (digit) =>
            String(digit.charCodeAt(0) - 1776),
        )
        .replace(/[٠-٩]/g, (digit) =>
            String(digit.charCodeAt(0) - 1632),
        )
        .toUpperCase();
}

export function validateImageCode(
    value: string,
): string | null {
    const code = normalizeImageCode(value);

    if (!code) {
        return 'کد محصول را وارد کنید.';
    }

    if (code.length > 100) {
        return 'کد محصول بیش از حد طولانی است.';
    }

    if (!/^[A-Z0-9_-]+$/.test(code)) {
        return 'کد محصول شامل کاراکتر غیرمجاز است.';
    }

    if (/^(CON|PRN|AUX|NUL|COM[1-9]|LPT[1-9])$/.test(code)) {
        return 'این کد قابل استفاده نیست.';
    }

    return null;
}

export function validateImageFile(
    file: File,
): string | null {
    if (!ALLOWED_IMAGE_TYPES.includes(file.type)) {
        return 'فرمت فایل باید JPG، PNG یا WebP باشد.';
    }

    if (file.size === 0) {
        return 'فایل انتخاب‌شده خالی است.';
    }

    if (file.size > MAX_IMAGE_SIZE) {
        return 'حجم تصویر نباید بیشتر از ۲۰ مگابایت باشد.';
    }

    return null;
}

export function getErrorMessage(
    error: unknown,
): string {
    if (error instanceof Error) {
        return error.message;
    }

    return 'خطای غیرمنتظره‌ای رخ داده است.';
}

export async function copyToClipboard(
    value: string,
): Promise<void> {
    await navigator.clipboard.writeText(value);
}
