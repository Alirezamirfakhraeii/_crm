<?php

declare(strict_types=1);

namespace App\Modules\Customers\Domain\Enums;

enum CustomerLifecycleStatus: string
{
    case Unknown = 'unknown';
    case Lead = 'lead';
    case Prospect = 'prospect';
    case New = 'new';
    case Active = 'active';
    case Inactive = 'inactive';
    case Lost = 'lost';

    public function label(): string
    {
        return match ($this) {
            self::Unknown => 'نامشخص',
            self::Lead => 'سرنخ فروش',
            self::Prospect => 'مشتری بالقوه',
            self::New => 'مشتری جدید',
            self::Active => 'مشتری فعال',
            self::Inactive => 'مشتری غیرفعال',
            self::Lost => 'مشتری ازدست‌رفته',
        };
    }
}
