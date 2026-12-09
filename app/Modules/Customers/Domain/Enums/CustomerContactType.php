<?php

declare(strict_types=1);

namespace App\Modules\Customers\Domain\Enums;

enum CustomerContactType: string
{
    case Mobile = 'mobile';
    case Phone = 'phone';
    case Email = 'email';
    case WhatsApp = 'whatsapp';
    case Telegram = 'telegram';
    case Instagram = 'instagram';
    case Rubika = 'rubika';
    case Fax = 'fax';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Mobile => 'موبایل',
            self::Phone => 'تلفن ثابت',
            self::Email => 'ایمیل',
            self::WhatsApp => 'واتساپ',
            self::Telegram => 'تلگرام',
            self::Instagram => 'اینستاگرام',
            self::Rubika => 'روبیکا',
            self::Fax => 'فکس',
            self::Other => 'سایر',
        };
    }
}
