<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Domain\Enums;

enum ProductPriceType: string
{
    case Sell1 = 'sell_1';
    case Sell2 = 'sell_2';
    case Sell3 = 'sell_3';
    case Sell4 = 'sell_4';
    case Sell5 = 'sell_5';
    case Sell6 = 'sell_6';
    case Sell7 = 'sell_7';
    case Sell8 = 'sell_8';
    case Sell9 = 'sell_9';
    case Sell10 = 'sell_10';
    case Buy = 'buy';
    case LastBuy = 'last_buy';
    case CartonSell = 'carton_sell';
}
