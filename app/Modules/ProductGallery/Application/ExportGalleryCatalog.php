<?php

declare(strict_types=1);

namespace App\Modules\ProductGallery\Application;

use App\Modules\ProductGallery\Infrastructure\GalleryFiles;
use App\Modules\ProductGallery\Infrastructure\WebsiteCatalogReader;
use Illuminate\Support\Facades\Cache;
use RuntimeException;

/** فقط خروجی خصوصی کد، نام و دسته از سایت اصلی؛ بدون تغییر جداول یا داده‌های عملیاتی. */
final class ExportGalleryCatalog
{
    public function __construct(
        private readonly WebsiteCatalogReader $reader,
        private readonly GalleryFiles $files,
    ) {}

    public function execute(array $options, bool $dryRun): array
    {
        // همان قفل Sync تضمین می‌کند همزمان با خواندن متادیتا، فایل عوض نشود.
        $lock = Cache::lock('asa:gallery:sync', 900);
        if (!$lock->get()) {
            throw new RuntimeException('Another gallery operation is running.');
        }
        try {
            $result = $this->reader->read($options);
            if (!$dryRun) {
                $this->files->replace((string) config('product-gallery.metadata_path'), $result['rows'], 0600);
            }
            return ['codes' => count($result['rows']), 'conflicting' => $result['conflicting'], 'invalid' => $result['invalid']];
        } finally {
            $lock->release();
        }
    }
}
