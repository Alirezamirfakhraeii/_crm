<?php

declare(strict_types=1);

namespace App\Modules\ImageManager\Presentation\Http\Controllers;

use Inertia\Inertia;
use Inertia\Response;

final class ImageManagerPageController
{
    public function __invoke(): Response
    {
        return Inertia::render('image-manager/index', [
            'limits' => [
                'max_files' => (int) config(
                    'image-manager.upload.max_files',
                    50
                ),

                'max_file_size' => (int) config(
                        'image-manager.upload.max_file_size',
                        20480
                    ) * 1024,

                'webp_quality' => (int) config(
                    'image-manager.optimization.quality',
                    92
                ),
            ],
        ]);
    }
}
