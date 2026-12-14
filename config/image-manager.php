<?php

declare(strict_types=1);

return [

    'storage' => [
        'staging_disk' => 'image_staging',
        'library_disk' => env('IMAGE_LIBRARY_DISK', 'image_library'),
        'archive_disk' => 'image_archive',
    ],

    'optimization' => [
        'driver' => 'gd',
        'format' => 'webp',
        'quality' => (int) env('IMAGE_WEBP_QUALITY', 92),
        'max_pixels' => 24000000,
        'strip_metadata' => true,
    ],

    'upload' => [
        'max_files' => 50,
        'max_file_size' => 20480,
        'allowed_mimes' => [
            'image/jpeg',
            'image/png',
            'image/webp',
        ],
        'expiration_hours' => 24,
    ],

    'code' => [
        'max_length' => 100,
        'pattern' => '/\A[A-Za-z0-9_-]+\z/',
    ],

    'queue' => [
        'name' => 'images',
        'tries' => 3,
        'timeout' => 120,
    ],

];
