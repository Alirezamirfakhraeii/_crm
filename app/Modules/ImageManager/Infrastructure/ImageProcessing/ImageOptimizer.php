<?php

declare(strict_types=1);

namespace App\Modules\ImageManager\Infrastructure\ImageProcessing;

use App\Modules\ImageManager\Application\DTOs\OptimizedImageData;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\ImageManager;
use RuntimeException;

final class ImageOptimizer
{
    private ImageManager $manager;

    public function __construct()
    {
        $this->manager = ImageManager::gd(
            autoOrientation: true,
            decodeAnimation: false,
            strip: true,
        );
    }

    public function optimize(string $sourcePath): OptimizedImageData
    {
        if (! is_file($sourcePath) || ! is_readable($sourcePath)) {
            throw new RuntimeException('فایل تصویر قابل خواندن نیست.');
        }

        if (! function_exists('imagewebp')) {
            throw new RuntimeException('WebP توسط GD پشتیبانی نمی‌شود.');
        }

        $originalSize = filesize($sourcePath);

        if ($originalSize === false || $originalSize <= 0) {
            throw new RuntimeException('حجم تصویر معتبر نیست.');
        }

        $maxBytes = (int) config(
            'image-manager.upload.max_file_size',
            20480
        ) * 1024;

        if ($originalSize > $maxBytes) {
            throw new RuntimeException('حجم تصویر بیش از حد مجاز است.');
        }

        $imageInfo = @getimagesize($sourcePath);

        if ($imageInfo === false) {
            throw new RuntimeException('فایل انتخاب‌شده تصویر معتبر نیست.');
        }

        $mimeType = $imageInfo['mime'] ?? '';

        $allowedMimes = config(
            'image-manager.upload.allowed_mimes',
            []
        );

        if (! in_array($mimeType, $allowedMimes, true)) {
            throw new RuntimeException('فرمت تصویر پشتیبانی نمی‌شود.');
        }

        $width = (int) $imageInfo[0];
        $height = (int) $imageInfo[1];

        $maxPixels = (int) config(
            'image-manager.optimization.max_pixels',
            24000000
        );

        if (
            $width <= 0
            || $height <= 0
            || $width * $height > $maxPixels
        ) {
            throw new RuntimeException('ابعاد تصویر بیش از حد مجاز است.');
        }

        $quality = max(
            1,
            min(
                100,
                (int) config(
                    'image-manager.optimization.quality',
                    92
                )
            )
        );

        $image = $this->manager->read($sourcePath);

        $encoded = $image->toWebp(
            quality: $quality,
            strip: true,
        );

        $contents = (string) $encoded;

        if ($contents === '') {
            throw new RuntimeException('تبدیل تصویر ناموفق بود.');
        }

        $outputPath = 'optimized/'.Str::uuid().'.webp';

        $disk = Storage::disk(
            config('image-manager.storage.staging_disk')
        );

        if (! $disk->put($outputPath, $contents)) {
            throw new RuntimeException('ذخیره تصویر ناموفق بود.');
        }

        return new OptimizedImageData(
            path: $outputPath,
            originalSize: $originalSize,
            optimizedSize: strlen($contents),
            width: $image->width(),
            height: $image->height(),
            checksum: hash('sha256', $contents),
        );
    }
}
