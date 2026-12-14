<?php

declare(strict_types=1);

namespace App\Modules\ImageManager\Application\Actions;

use App\Models\User;
use App\Modules\ImageManager\Domain\Enums\ProductImageActivityAction;
use App\Modules\ImageManager\Domain\Enums\ProductImageStatus;
use App\Modules\ImageManager\Infrastructure\Persistence\Models\ProductImage;
use App\Modules\ImageManager\Infrastructure\Persistence\Models\ProductImageActivity;
use App\Modules\ImageManager\Infrastructure\Storage\ImageStorage;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

final class RestoreImageAction
{
    public function __construct(
        private readonly ImageStorage $storage,
    ) {}

    public function execute(
        User $user,
        string $uuid,
        ?string $ipAddress = null,
    ): ProductImage {
        abort_unless($user->isActive(), 403);

        $lock = Cache::lock(
            'image-manager:image:'.$uuid,
            1800
        );

        if (! $lock->get()) {
            throw ValidationException::withMessages([
                'image' => 'تصویر در حال تغییر است.',
            ]);
        }

        $destinationPath = null;
        $checksum = null;
        $written = false;

        try {
            return DB::transaction(function () use (
                $user,
                $uuid,
                $ipAddress,
                &$destinationPath,
                &$checksum,
                &$written,
            ): ProductImage {
                $image = ProductImage::withTrashed()
                    ->where('uuid', $uuid)
                    ->lockForUpdate()
                    ->firstOrFail();

                if (! $image->trashed()) {
                    return $image;
                }

                if (! $image->status->canRestore()) {
                    throw ValidationException::withMessages([
                        'image' => 'امکان بازیابی این تصویر وجود ندارد.',
                    ]);
                }

                if ($image->disk !== config(
                    'image-manager.storage.library_disk'
                )) {
                    throw new RuntimeException(
                        'فضای ذخیره‌سازی معتبر نیست.'
                    );
                }

                $activity = $image->activities()
                    ->where(
                        'action',
                        ProductImageActivityAction::Deleted->value
                    )
                    ->latest('id')
                    ->first();

                $archivePath = $activity?->metadata['archive_path'] ?? null;

                if (
                    ! is_string($archivePath)
                    || ! $this->storage->archive()->exists($archivePath)
                ) {
                    throw ValidationException::withMessages([
                        'image' => 'نسخه آرشیوشده تصویر پیدا نشد.',
                    ]);
                }

                $destinationPath = $image->storage_path;
                $checksum = $image->checksum;

                if ($this->storage->libraryExists($destinationPath)) {
                    throw ValidationException::withMessages([
                        'image' => 'فایلی با این نام در کتابخانه وجود دارد.',
                    ]);
                }

                if (! hash_equals(
                    $checksum,
                    $this->storage->archiveChecksum($archivePath)
                )) {
                    throw new RuntimeException(
                        'صحت نسخه آرشیوشده تایید نشد.'
                    );
                }

                $this->storage->restoreFromArchive(
                    $archivePath,
                    $destinationPath,
                );

                $written = true;

                if (! hash_equals(
                    $checksum,
                    $this->storage->libraryChecksum($destinationPath)
                )) {
                    throw new RuntimeException(
                        'صحت فایل بازیابی‌شده تایید نشد.'
                    );
                }

                $image->update([
                    'status' => ProductImageStatus::Published,
                    'deleted_by' => null,
                    'updated_by' => $user->id,
                ]);

                $image->restore();

                ProductImageActivity::query()->create([
                    'product_image_id' => $image->id,
                    'user_id' => $user->id,
                    'action' => ProductImageActivityAction::Restored,
                    'old_values' => [
                        'status' => ProductImageStatus::Deleted->value,
                    ],
                    'new_values' => [
                        'status' => ProductImageStatus::Published->value,
                        'storage_path' => $destinationPath,
                    ],
                    'metadata' => [
                        'archive_path' => $archivePath,
                    ],
                    'ip_address' => $ipAddress,
                ]);

                return $image;
            });

        } catch (Throwable $exception) {
            if (
                $written
                && $destinationPath !== null
                && $checksum !== null
            ) {
                try {
                    $current = ProductImage::withTrashed()
                        ->where('uuid', $uuid)
                        ->first();

                    if (
                        $current !== null
                        && $current->trashed()
                        && $current->storage_path === $destinationPath
                        && $this->storage->libraryExists($destinationPath)
                        && hash_equals(
                            $checksum,
                            $this->storage->libraryChecksum($destinationPath)
                        )
                    ) {
                        $this->storage->deleteLibrary($destinationPath);
                    }
                } catch (Throwable $cleanupException) {
                    report($cleanupException);
                }
            }

            throw $exception;
        } finally {
            $lock->release();
        }
    }
}
