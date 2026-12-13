<?php

declare(strict_types=1);

namespace App\Modules\ImageManager\Domain\Enums;

enum ImageUploadBatchStatus: string
{
    case Draft = 'draft';
    case Processing = 'processing';
    case Ready = 'ready';
    case Publishing = 'publishing';
    case PartiallyPublished = 'partially_published';
    case Completed = 'completed';
    case Failed = 'failed';
    case Cancelled = 'cancelled';
    case Expired = 'expired';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'پیش‌نویس',
            self::Processing => 'در حال پردازش',
            self::Ready => 'آماده انتشار',
            self::Publishing => 'در حال انتشار',
            self::PartiallyPublished => 'انتشار ناقص',
            self::Completed => 'تکمیل شده',
            self::Failed => 'ناموفق',
            self::Cancelled => 'لغو شده',
            self::Expired => 'منقضی شده',
        };
    }
}
