<?php

declare(strict_types=1);

namespace App\Modules\Customers\Domain\Enums;

enum CustomerIdentitySystem: string
{
    case Holoo = 'holoo';
    case Website = 'website';

    public function label(): string
    {
        return match ($this) {
            self::Holoo => 'هلو',
            self::Website => 'وب‌سایت آسا',
        };
    }
}
