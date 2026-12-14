<?php

declare(strict_types=1);

namespace App\Modules\ImageManager\Domain\Enums;

enum ProductImageStatus: string
{
    case Pending = 'pending';
    case Published = 'published';
    case Updating = 'updating';
    case Deleting = 'deleting';
    case Deleted = 'deleted';
    case Missing = 'missing';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'در انتظار انتشار',
            self::Published => 'منتشر شده',
            self::Updating => 'در حال ویرایش',
            self::Deleting => 'در حال حذف',
            self::Deleted => 'حذف شده',
            self::Missing => 'فایل یافت نشد',
            self::Failed => 'ناموفق',
        };
    }

    public function canEdit(): bool
    {
        return $this === self::Published;
    }

    public function canDelete(): bool
    {
        return in_array($this, [
            self::Published,
            self::Missing,
        ], true);
    }

    public function canRestore(): bool
    {
        return $this === self::Deleted;
    }
}
