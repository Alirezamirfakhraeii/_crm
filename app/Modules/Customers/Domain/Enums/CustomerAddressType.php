<?php


declare(strict_types=1);

namespace App\Modules\Customers\Domain\Enums;

enum CustomerAddressType: string
{
    case Billing = 'billing';
    case Shipping = 'shipping';
    case Business = 'business';
    case Home = 'home';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Billing => 'صورتحساب',
            self::Shipping => 'ارسال سفارش',
            self::Business => 'محل کسب‌وکار',
            self::Home => 'منزل',
            self::Other => 'سایر',
        };
    }
}
