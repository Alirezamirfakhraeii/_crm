<?php

declare(strict_types=1);

namespace App\Modules\Customers\Domain\Enums;

enum CustomerEntityType: string
{
    case Unknown = 'unknown';
    case Individual = 'individual';
    case Legal = 'legal';

    public function label(): string
    {
        return match ($this) {
            self::Unknown => 'نامشخص',
            self::Individual => 'حقیقی',
            self::Legal => 'حقوقی',
        };
    }
}
