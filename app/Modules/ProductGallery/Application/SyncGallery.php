<?php

declare(strict_types=1);

namespace App\Modules\ProductGallery\Application;

use App\Modules\ProductGallery\Infrastructure\FtpsImageListing;
use App\Modules\ProductGallery\Infrastructure\GalleryFiles;
use DirectoryIterator;
use Illuminate\Support\Facades\Cache;
use RuntimeException;

/** هماهنگ‌کننده عملیات: دریافت فهرست، ادغام متادیتا، سپس جایگزینی یک‌مرحله‌ای JSON. */
final class SyncGallery
{
    public function __construct(
        private readonly GalleryFiles $files,
        private readonly FtpsImageListing $ftps,
        private readonly GalleryManifestBuilder $builder,
    ) {}

    public function execute(?string $fromFile, ?string $fromDir, bool $fromManifest, ?string $categoriesFile, bool $dryRun): array
    {
        if ((int) ($fromFile !== null) + (int) ($fromDir !== null) + (int) $fromManifest > 1) {
            throw new RuntimeException('Choose only one local source.');
        }

        // جلوگیری از اجرای همزمان فرمان دستی و Scheduler.
        $lock = Cache::lock('asa:gallery:sync', 900);
        if (!$lock->get()) {
            throw new RuntimeException('Another gallery sync is running.');
        }
        try {
            $path = (string) config('product-gallery.manifest_path');
            $old = is_file($path) ? $this->files->json($path, 50 * 1024 * 1024) : null;
            if ($fromManifest) {
                if ($old === null) {
                    throw new RuntimeException('Existing manifest not found.');
                }
                $lines = $this->builder->filenames($old);
            } elseif ($fromFile !== null) {
                $lines = preg_split('/\r\n|\n|\r/', $this->files->read($fromFile, 10 * 1024 * 1024)) ?: [];
            } elseif ($fromDir !== null) {
                if (!is_dir($fromDir)) {
                    throw new RuntimeException('Image directory not found.');
                }
                $lines = $this->directoryNames($fromDir);
            } else {
                $lines = $this->ftps->read();
            }

            $metadataPath = $categoriesFile ?? (string) config('product-gallery.metadata_path');
            $metadata = $categoriesFile !== null || is_file($metadataPath)
                ? $this->files->json($metadataPath, 20 * 1024 * 1024)
                : ($old === null ? [] : $this->builder->previousMetadata($old));

            $manifest = $this->builder->build($lines, $metadata);
            if (!$dryRun) {
                $this->files->replace($path, $manifest, 0644);
            }
            return [
                'images' => count($manifest['items']),
                'named' => count(array_filter($manifest['items'], static fn (array $item): bool => $item['name'] !== null)),
                'categorized' => count(array_filter($manifest['items'], static fn (array $item): bool => $item['categories'] !== [])),
            ];
        } finally {
            $lock->release();
        }
    }

    /** فقط نام فایل‌های واقعی پوشه؛ بدون پیمایش بازگشتی یا دنبال‌کردن symlink. */
    private function directoryNames(string $path): iterable
    {
        foreach (new DirectoryIterator($path) as $entry) {
            if ($entry->isFile() && !$entry->isLink()) {
                yield $entry->getFilename();
            }
        }
    }
}
