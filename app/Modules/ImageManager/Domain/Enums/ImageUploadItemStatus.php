<?php

declare(strict_types=1);

namespace App\Modules\ImageManager\Domain\Enums;

enum ImageUploadItemStatus: string
{
    case Uploaded = 'uploaded';
    case Processing = 'processing';
    case Ready = 'ready';
    case Publishing = 'publishing';
    case Published = 'published';
    case Failed = 'failed';
    case Cancelled = 'cancelled';
    case Expired = 'expired';

    public function label(): string
    {
        return match ($this) {
            self::Uploaded => 'آپلود شده',
            self::Processing => 'در حال بهینه‌سازی',
            self::Ready => 'آماده دریافت کد',
            self::Publishing => 'در حال انتقال',
            self::Published => 'منتشر شده',
            self::Failed => 'ناموفق',
            self::Cancelled => 'لغو شده',
            self::Expired => 'منقضی شده',
        };
    }

    public function canAssignCode(): bool
    {
        return $this === self::Ready;
    }

    public function canRetry(): bool
    {
        return $this === self::Failed;
    }

    public function canCancel(): bool
    {
        return in_array($this, [
            self::Uploaded,
            self::Ready,
            self::Failed,
        ], true);
    }
}
