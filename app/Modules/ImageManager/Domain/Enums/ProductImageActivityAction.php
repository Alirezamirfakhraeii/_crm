<?php

declare(strict_types=1);

namespace App\Modules\ImageManager\Domain\Enums;

enum ProductImageActivityAction: string
{
    case Created = 'created';
    case CodeChanged = 'code_changed';
    case ImageReplaced = 'image_replaced';
    case Deleted = 'deleted';
    case Restored = 'restored';
    case Imported = 'imported';
    case PermanentlyDeleted = 'permanently_deleted';

    public function label(): string
    {
        return match ($this) {
            self::Created => 'ایجاد تصویر',
            self::CodeChanged => 'تغییر کد تصویر',
            self::ImageReplaced => 'جایگزینی تصویر',
            self::Deleted => 'حذف تصویر',
            self::Restored => 'بازیابی تصویر',
            self::Imported => 'ورود از هاست دانلود',
            self::PermanentlyDeleted => 'حذف دائمی تصویر',
        };
    }
}
