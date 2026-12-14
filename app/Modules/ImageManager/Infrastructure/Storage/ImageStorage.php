<?php

declare(strict_types=1);

namespace App\Modules\ImageManager\Infrastructure\Storage;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

final class ImageStorage
{
    public function staging(): Filesystem
    {
        return Storage::disk(
            config('image-manager.storage.staging_disk')
        );
    }

    public function library(): Filesystem
    {
        return Storage::disk(
            config('image-manager.storage.library_disk')
        );
    }

    public function archive(): Filesystem
    {
        return Storage::disk(
            config('image-manager.storage.archive_disk')
        );
    }

    public function storeOriginal(UploadedFile $file): string
    {
        $path = $this->staging()->putFileAs(
            'originals',
            $file,
            (string) Str::uuid().'.upload'
        );

        if ($path === false) {
            throw new RuntimeException(
                'ذخیره فایل اولیه ناموفق بود.'
            );
        }

        return $path;
    }

    public function stagingPath(string $path): string
    {
        return Storage::disk(
            config('image-manager.storage.staging_disk')
        )->path($path);
    }

    public function libraryExists(string $path): bool
    {
        if (config('image-manager.storage.library_disk') === 'product_ftp') {
            foreach ($this->library()->files() as $existing) {
                if (strcasecmp($existing, $path) === 0) return true;
            }
            return false;
        }
        return $this->library()->exists($path);
    }

    public function libraryUrl(string $path): string
    {
        return Storage::disk(
            config('image-manager.storage.library_disk')
        )->url($path);
    }

    public function deleteStaging(string $path): void
    {
        if (! $this->staging()->delete($path)) {
            throw new RuntimeException(
                'حذف فایل موقت ناموفق بود.'
            );
        }
    }

    public function publish(
        string $sourcePath,
        string $destinationPath,
    ): void {
        if (! $this->staging()->exists($sourcePath)) {
            throw new RuntimeException(
                'فایل بهینه‌شده پیدا نشد.'
            );
        }

        if ($this->libraryExists($destinationPath)) {
            throw new RuntimeException(
                'فایلی با این نام وجود دارد.'
            );
        }

        $stream = $this->staging()->readStream($sourcePath);

        if (! is_resource($stream)) {
            throw new RuntimeException(
                'خواندن فایل تصویر ناموفق بود.'
            );
        }

        try {
            $written = $this->library()->put(
                $destinationPath,
                $stream
            );

            if (! $written) {
                throw new RuntimeException(
                    'ذخیره تصویر ناموفق بود.'
                );
            }
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }
    }

    public function deleteLibrary(string $path): void
    {
        if (! $this->library()->delete($path)) {
            throw new RuntimeException(
                'حذف فایل از کتابخانه ناموفق بود.'
            );
        }
    }

    public function libraryChecksum(string $path): string
    {
        $stream = $this->library()->readStream($path);

        if (! is_resource($stream)) {
            throw new RuntimeException(
                'خواندن فایل منتشرشده ناموفق بود.'
            );
        }

        try {
            $context = hash_init('sha256');

            hash_update_stream($context, $stream);

            return hash_final($context);
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }
    }

    public function copyLibrary(
        string $sourcePath,
        string $destinationPath,
    ): void {
        if (! $this->library()->exists($sourcePath)) {
            throw new RuntimeException(
                'فایل اصلی تصویر پیدا نشد.'
            );
        }

        if ($this->libraryExists($destinationPath)) {
            throw new RuntimeException(
                'فایلی با نام جدید وجود دارد.'
            );
        }

        if (! $this->library()->copy(
            $sourcePath,
            $destinationPath
        )) {
            throw new RuntimeException(
                'انتقال تصویر ناموفق بود.'
            );
        }
    }

    public function archiveLibrary(
        string $sourcePath,
        string $archivePath,
    ): void {
        $this->transferStream(
            $this->library(),
            $sourcePath,
            $this->archive(),
            $archivePath,
        );
    }

    public function replaceLibrary(
        string $sourcePath,
        string $destinationPath,
    ): void {
        $this->transferStream(
            $this->staging(),
            $sourcePath,
            $this->library(),
            $destinationPath,
        );
    }

    public function restoreFromArchive(
        string $archivePath,
        string $destinationPath,
    ): void {
        $this->transferStream(
            $this->archive(),
            $archivePath,
            $this->library(),
            $destinationPath,
        );
    }

    public function archiveChecksum(string $path): string
    {
        $stream = $this->archive()->readStream($path);

        if (! is_resource($stream)) {
            throw new RuntimeException(
                'خواندن فایل آرشیو ناموفق بود.'
            );
        }

        try {
            $context = hash_init('sha256');

            hash_update_stream($context, $stream);

            return hash_final($context);
        } finally {
            fclose($stream);
        }
    }

    private function transferStream(
        Filesystem $source,
        string $sourcePath,
        Filesystem $destination,
        string $destinationPath,
    ): void {
        $stream = $source->readStream($sourcePath);

        if (! is_resource($stream)) {
            throw new RuntimeException(
                'خواندن فایل مبدا ناموفق بود.'
            );
        }

        try {
            if (! $destination->put($destinationPath, $stream)) {
                throw new RuntimeException(
                    'انتقال فایل ناموفق بود.'
                );
            }
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }
    }
}
