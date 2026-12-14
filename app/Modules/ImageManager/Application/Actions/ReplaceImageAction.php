<?php

declare(strict_types=1);

namespace App\Modules\ImageManager\Application\Actions;

use App\Models\User;
use App\Modules\ImageManager\Domain\Enums\ProductImageActivityAction;
use App\Modules\ImageManager\Domain\Enums\ProductImageStatus;
use App\Modules\ImageManager\Infrastructure\ImageProcessing\ImageOptimizer;
use App\Modules\ImageManager\Infrastructure\Persistence\Models\ProductImage;
use App\Modules\ImageManager\Infrastructure\Persistence\Models\ProductImageActivity;
use App\Modules\ImageManager\Infrastructure\Storage\ImageStorage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

final class ReplaceImageAction
{
    public function __construct(
        private readonly ImageStorage $storage,
        private readonly ImageOptimizer $optimizer,
    ) {}

    public function execute(
        User $user,
        string $uuid,
        UploadedFile $file,
        ?string $ipAddress = null,
    ): ProductImage {
        abort_unless($user->isActive(), 403);

        $originalPath = null;
        $optimizedPath = null;

        try {
            $originalPath = $this->storage->storeOriginal($file);

            $optimized = $this->optimizer->optimize(
                $this->storage->stagingPath($originalPath)
            );

            $optimizedPath = $optimized->path;

            $lock = Cache::lock(
                'image-manager:image:'.$uuid,
                1800
            );

            if (! $lock->get()) {
                throw ValidationException::withMessages([
                    'image' => 'تصویر در حال تغییر است.',
                ]);
            }

            try {
                $archivePath = null;
                $destinationPath = null;
                $oldChecksum = null;
                $writeStarted = false;

                try {
                    $image = DB::transaction(function () use (
                        $user,
                        $uuid,
                        $file,
                        $optimized,
                        $ipAddress,
                        &$archivePath,
                        &$destinationPath,
                        &$oldChecksum,
                        &$writeStarted,
                    ): ProductImage {
                        $image = ProductImage::query()
                            ->where('uuid', $uuid)
                            ->lockForUpdate()
                            ->firstOrFail();

                        if (
                            $image->status
                            !== ProductImageStatus::Published
                        ) {
                            throw ValidationException::withMessages([
                                'image' => 'امکان جایگزینی این تصویر وجود ندارد.',
                            ]);
                        }

                        if (
                            $image->disk !== config(
                                'image-manager.storage.library_disk'
                            )
                        ) {
                            throw new RuntimeException(
                                'فضای ذخیره‌سازی معتبر نیست.'
                            );
                        }

                        $destinationPath = $image->storage_path;
                        $oldChecksum = $image->checksum;

                        if (! $this->storage->libraryExists(
                            $destinationPath
                        )) {
                            throw ValidationException::withMessages([
                                'image' => 'فایل فعلی تصویر پیدا نشد.',
                            ]);
                        }

                        if (! hash_equals(
                            $oldChecksum,
                            $this->storage->libraryChecksum(
                                $destinationPath
                            )
                        )) {
                            throw new RuntimeException(
                                'محتوای فایل فعلی با دیتابیس مطابقت ندارد.'
                            );
                        }

                        $archivePath = 'versions/'
                            .$image->uuid.'/'
                            .Str::uuid().'.webp';

                        $oldValues = [
                            'original_name' => $image->original_name,
                            'original_size' => $image->original_size,
                            'optimized_size' => $image->optimized_size,
                            'width' => $image->width,
                            'height' => $image->height,
                            'checksum' => $image->checksum,
                        ];

                        // Preserve the previous version.
                        $this->storage->archiveLibrary(
                            $destinationPath,
                            $archivePath,
                        );

                        if (! hash_equals(
                            $oldChecksum,
                            $this->storage->archiveChecksum(
                                $archivePath
                            )
                        )) {
                            throw new RuntimeException(
                                'صحت نسخه آرشیوشده تایید نشد.'
                            );
                        }

                        $writeStarted = true;

                        // Replace the file without changing its URL.
                        $this->storage->replaceLibrary(
                            $optimized->path,
                            $destinationPath,
                        );

                        if (! hash_equals(
                            $optimized->checksum,
                            $this->storage->libraryChecksum(
                                $destinationPath
                            )
                        )) {
                            throw new RuntimeException(
                                'صحت تصویر جدید تایید نشد.'
                            );
                        }

                        $newValues = [
                            'original_name' => $file->getClientOriginalName(),

                            'original_size' => $optimized->originalSize,

                            'optimized_size' => $optimized->optimizedSize,

                            'width' => $optimized->width,

                            'height' => $optimized->height,

                            'checksum' => $optimized->checksum,
                        ];

                        $image->update([
                            ...$newValues,
                            'mime_type' => 'image/webp',
                            'updated_by' => $user->id,
                        ]);

                        ProductImageActivity::query()->create([
                            'product_image_id' => $image->id,
                            'user_id' => $user->id,

                            'action' => ProductImageActivityAction::ImageReplaced,

                            'old_values' => $oldValues,
                            'new_values' => $newValues,

                            'metadata' => [
                                'archive_path' => $archivePath,
                                'storage_path' => $destinationPath,
                            ],

                            'ip_address' => $ipAddress,
                        ]);

                        return $image;
                    });

                } catch (Throwable $exception) {
                    if (
                        $writeStarted
                        && $archivePath !== null
                        && $destinationPath !== null
                        && $oldChecksum !== null
                    ) {
                        try {
                            $current = ProductImage::query()
                                ->where('uuid', $uuid)
                                ->first();

                            // Restore only if the database still
                            // references the previous version.
                            if (
                                $current !== null
                                && $current->checksum === $oldChecksum
                                && $current->storage_path === $destinationPath
                            ) {
                                $this->storage->restoreFromArchive(
                                    $archivePath,
                                    $destinationPath,
                                );

                                if (! hash_equals(
                                    $oldChecksum,
                                    $this->storage->libraryChecksum(
                                        $destinationPath
                                    )
                                )) {
                                    throw new RuntimeException(
                                        'بازیابی نسخه قبلی تایید نشد.'
                                    );
                                }
                            }
                        } catch (Throwable $restoreException) {
                            report($restoreException);
                        }
                    }

                    throw $exception;
                }

                return $image->refresh();

            } finally {
                $lock->release();
            }

        } finally {
            foreach ([$originalPath, $optimizedPath] as $path) {
                if ($path === null) {
                    continue;
                }

                try {
                    $this->storage->deleteStaging($path);
                } catch (Throwable $exception) {
                    report($exception);
                }
            }
        }
    }
}
