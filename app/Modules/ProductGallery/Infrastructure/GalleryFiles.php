<?php

declare(strict_types=1);

namespace App\Modules\ProductGallery\Infrastructure;

use RuntimeException;

/** فقط خواندن فایل محدود و جایگزینی امن JSON؛ منطق محصول در این لایه قرار ندارد. */
final class GalleryFiles
{
    public function read(string $path, int $maxBytes): string
    {
        if (!is_file($path) || is_link($path) || filesize($path) > $maxBytes) {
            throw new RuntimeException('Invalid or oversized gallery file.');
        }

        $data = file_get_contents($path, false, null, 0, $maxBytes + 1);
        if ($data === false || strlen($data) > $maxBytes) {
            throw new RuntimeException('Cannot read gallery file.');
        }

        return $data;
    }

    public function json(string $path, int $maxBytes): array
    {
        $data = json_decode($this->read($path, $maxBytes), true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($data)) {
            throw new RuntimeException('Invalid gallery JSON.');
        }
        return $data;
    }

    /** فایل کامل در همان پوشه نوشته می‌شود تا درخواست کاربر هیچ JSON ناقصی نبیند. */
    public function replace(string $path, array $data, int $permissions): void
    {
        $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        if (strlen($json) > ($permissions === 0600 ? 20 : 50) * 1024 * 1024) {
            throw new RuntimeException('Gallery output too large.');
        }
        $dir = dirname($path);
        if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) {
            throw new RuntimeException('Cannot create gallery storage.');
        }
        $temp = tempnam($dir, '.manifest-');
        if ($temp === false) {
            throw new RuntimeException('Cannot create temporary file.');
        }
        if (realpath(dirname($temp)) !== realpath($dir)) {
            unlink($temp);
            throw new RuntimeException('Temporary file must be on the same filesystem.');
        }
        try {
            if (file_put_contents($temp, $json, LOCK_EX) !== strlen($json)
                || !chmod($temp, $permissions) || !rename($temp, $path)) {
                throw new RuntimeException('Gallery file replacement failed.');
            }
        } finally {
            if (is_file($temp)) {
                unlink($temp);
            }
        }
    }
}
