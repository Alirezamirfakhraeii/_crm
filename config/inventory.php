<?php

declare(strict_types=1);

// Single policy source: the selected MainGroup supplies both price and stock.
$warehouseCode = (string) env('HOLOO_PRICE_REFERENCE_WAREHOUSE_CODE', 'bBAXfg==');

return [
    'stale_after_minutes' => 60,

    'stock_warehouse_codes' => [$warehouseCode],
    'price_reference_warehouse_code' => $warehouseCode,
    'auto_sync' => (bool) env('HOLOO_INVENTORY_AUTO_SYNC', false),
    'allow_demo' => false,
];
