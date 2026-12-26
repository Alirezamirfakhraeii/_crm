<?php

declare(strict_types=1);

return [
    // قالب گالری، فونت و URL فعلی دست نخورده‌اند؛ فقط فایل داده تولید می‌شود.
    'manifest_path' => public_path('product-gallery/manifest.json'),
    'metadata_path' => storage_path('app/private/gallery-categories.json'),
    'auto_sync' => (bool) env('PRODUCT_GALLERY_AUTO_SYNC', false),
    'site' => [
        'enabled' => (bool) env('GALLERY_SITE_DB_ENABLED', false),
    ],
];
