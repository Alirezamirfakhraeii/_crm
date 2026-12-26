<?php

declare(strict_types=1);

namespace App\Modules\ProductGallery\Application;

use RuntimeException;

/** منطق خالص ساخت فهرست گالری؛ نه دیتابیس می‌شناسد و نه FTP. */
final class GalleryManifestBuilder
{
    private const PRIORITY = ['webp' => 0, 'avif' => 1, 'jpg' => 2, 'jpeg' => 2, 'png' => 3];

    /** کد کالا دقیق و حساس به حروف است؛ یک تصویر با بهترین فرمت برای هر کد. */
    public function build(iterable $lines, array $metadata): array
    {
        $files = [];
        foreach ($lines as $line) {
            if (!is_string($line)) {
                continue;
            }
            $name = preg_replace('/^\xEF\xBB\xBF/', '', trim($line));
            if (!is_string($name) || !preg_match('/\A([A-Za-z0-9_-]{1,100})\.(webp|avif|jpe?g|png)\z/i', $name, $match)
                || str_starts_with(strtolower($name), 'asa-tmp-')) {
                continue;
            }
            $key = 'code:'.$match[1];
            $rank = self::PRIORITY[strtolower($match[2])];
            $old = $files[$key] ?? null;
            if ($old === null || $rank < $old['rank'] || ($rank === $old['rank'] && strcmp($name, $old['file']) < 0)) {
                $files[$key] = ['file' => $name, 'rank' => $rank];
            }
            if (count($files) > 100000) {
                throw new RuntimeException('Image listing too large.');
            }
        }
        if ($files === []) {
            throw new RuntimeException('Empty valid image listing; existing manifest preserved.');
        }

        $names = array_column($files, 'file');
        usort($names, static fn (string $a, string $b): int => strnatcasecmp($a, $b) ?: strcmp($a, $b));
        $map = $this->metadataMap($metadata);
        $items = [];
        foreach ($names as $file) {
            $entry = $map['code:'.pathinfo($file, PATHINFO_FILENAME)] ?? ['name' => null, 'categories' => []];
            $items[] = ['file' => $file, 'name' => $entry['name'], 'categories' => $entry['categories']];
        }

        // فقط سه فیلد عمومی محصول منتشر می‌شوند؛ قیمت/موجودی/شناسه مشتری هرگز وارد این فایل نمی‌شوند.
        return ['schema' => 3, 'generated_at' => gmdate(DATE_ATOM), 'items' => $items];
    }

    /** ساختار داده قدیمی هم پشتیبانی می‌شود تا نصب فعلی بدون مهاجرت کار کند. */
    public function filenames(array $manifest): array
    {
        if (($manifest['schema'] ?? null) === 1 && is_array($manifest['files'] ?? null) && array_is_list($manifest['files'])) {
            return $manifest['files'];
        }
        if (in_array($manifest['schema'] ?? null, [2, 3], true)
            && is_array($manifest['items'] ?? null) && array_is_list($manifest['items'])) {
            $files = [];
            foreach ($manifest['items'] as $item) {
                if (!is_array($item) || !is_string($item['file'] ?? null)) {
                    throw new RuntimeException('Invalid existing manifest item.');
                }
                $files[] = $item['file'];
            }
            return $files;
        }
        throw new RuntimeException('Unsupported existing manifest.');
    }

    /** اگر فایل دسته‌بندی موجود نباشد، اطلاعات معتبر قبلی برای همان کد حفظ می‌شوند. */
    public function previousMetadata(array $manifest): array
    {
        $this->filenames($manifest);
        if (($manifest['schema'] ?? null) === 1) {
            return [];
        }
        $rows = [];
        foreach ($manifest['items'] as $item) {
            $rows[] = [
                'code' => pathinfo($item['file'], PATHINFO_FILENAME),
                'name' => $item['name'] ?? null,
                'categories' => $item['categories'] ?? [],
            ];
        }
        return $rows;
    }

    private function metadataMap(array $rows): array
    {
        if (!array_is_list($rows) || count($rows) > 100000) {
            throw new RuntimeException('Catalog metadata must be a bounded list.');
        }
        $map = [];
        foreach ($rows as $row) {
            if (!is_array($row) || !is_string($row['code'] ?? null)
                || !preg_match('/\A[A-Za-z0-9_-]{1,100}\z/', $row['code'])
                || !is_array($row['categories'] ?? null) || !array_is_list($row['categories'])
                || count($row['categories']) > 30) {
                throw new RuntimeException('Invalid catalog metadata row.');
            }
            $key = 'code:'.$row['code'];
            $map[$key] ??= ['name' => null, 'categories' => []];
            $name = $row['name'] ?? null;
            if ($name !== null) {
                $name = $this->label($name, 1200);
                if ($map[$key]['name'] !== null && $map[$key]['name'] !== $name) {
                    throw new RuntimeException('Conflicting product names; existing manifest preserved.');
                }
                $map[$key]['name'] = $name;
            }
            foreach ($row['categories'] as $category) {
                $category = $this->label($category, 400);
                if ($category === '__uncategorized__') {
                    throw new RuntimeException('Reserved category name.');
                }
                if (!in_array($category, $map[$key]['categories'], true)) {
                    $map[$key]['categories'][] = $category;
                }
            }
            if (count($map[$key]['categories']) > 30) {
                throw new RuntimeException('Too many categories for a product.');
            }
            sort($map[$key]['categories'], SORT_STRING);
        }
        return $map;
    }

    private function label(mixed $value, int $maxBytes): string
    {
        if (!is_string($value) || trim($value) === '' || strlen($value) > $maxBytes
            || preg_match('/[\x00-\x1f\x7f]/', $value)) {
            throw new RuntimeException('Invalid product/category label.');
        }
        return trim($value);
    }
}
