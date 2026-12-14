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
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

final class DeleteImageAction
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

        $archivePath = null;
        $libraryPath = null;
        $checksum = null;
        $deleteStarted = false;

        try {
            return DB::transaction(function () use (
                $user,
                $uuid,
                $ipAddress,
                &$archivePath,
                &$libraryPath,
                &$checksum,
                &$deleteStarted,
            ): ProductImage {
                $image = ProductImage::withTrashed()
                    ->where('uuid', $uuid)
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($image->trashed()) {
                    return $image;
                }

                if (! $image->status->canDelete()) {
                    throw ValidationException::withMessages([
                        'image' => 'امکان حذف این تصویر وجود ندارد.',
                    ]);
                }

                if ($image->disk !== config(
                    'image-manager.storage.library_disk'
                )) {
                    throw new RuntimeException(
                        'فضای ذخیره‌سازی معتبر نیست.'
                    );
                }

                $libraryPath = $image->storage_path;
                $checksum = $image->checksum;

                $oldValues = [
                    'code' => $image->code,
                    'status' => $image->status->value,
                    'storage_path' => $libraryPath,
                    'checksum' => $checksum,
                ];

                if ($this->storage->libraryExists($libraryPath)) {
                    $archivePath = 'deleted/'
                        .$image->uuid.'/'
                        .Str::uuid().'.webp';

                    $this->storage->archiveLibrary(
                        $libraryPath,
                        $archivePath,
                    );

                    if (! hash_equals(
                        $checksum,
                        $this->storage->archiveChecksum($archivePath)
                    )) {
                        throw new RuntimeException(
                            'صحت فایل آرشیوشده تایید نشد.'
                        );
                    }

                    $deleteStarted = true;

                    $this->storage->deleteLibrary($libraryPath);
                }

                $image->update([
                    'status' => ProductImageStatus::Deleted,
                    'deleted_by' => $user->id,
                    'updated_by' => $user->id,
                ]);

                $image->delete();

                ProductImageActivity::query()->create([
                    'product_image_id' => $image->id,
                    'user_id' => $user->id,
                    'action' => ProductImageActivityAction::Deleted,
                    'old_values' => $oldValues,
                    'new_values' => [
                        'status' => ProductImageStatus::Deleted->value,
                    ],
                    'metadata' => [
                        'archive_path' => $archivePath,
                        'storage_path' => $libraryPath,
                        'recoverable' => $archivePath !== null,
                    ],
                    'ip_address' => $ipAddress,
                ]);

                return $image;
            });

        } catch (Throwable $exception) {
            if (
                $deleteStarted
                && $archivePath !== null
                && $libraryPath !== null
                && $checksum !== null
            ) {
                try {
                    $current = ProductImage::withTrashed()
                        ->where('uuid', $uuid)
                        ->first();

                    if (
                        $current !== null
                        && ! $current->trashed()
                        && $current->checksum === $checksum
                        && $current->storage_path === $libraryPath
                        && ! $this->storage->libraryExists($libraryPath)
                    ) {
                        $this->storage->restoreFromArchive(
                            $archivePath,
                            $libraryPath,
                        );
                    }
                } catch (Throwable $restoreException) {
                    report($restoreException);
                }
            }

            throw $exception;
        } finally {
            $lock->release();
        }
    }
}
