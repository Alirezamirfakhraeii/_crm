<?php

declare(strict_types=1);

namespace App\Modules\ImageManager\Application\Actions;

use App\Models\User;
use App\Modules\ImageManager\Domain\Enums\ProductImageActivityAction;
use App\Modules\ImageManager\Domain\Enums\ProductImageStatus;
use App\Modules\ImageManager\Domain\ValueObjects\ImageCode;
use App\Modules\ImageManager\Infrastructure\Persistence\Models\ProductImage;
use App\Modules\ImageManager\Infrastructure\Persistence\Models\ProductImageActivity;
use App\Modules\ImageManager\Infrastructure\Storage\ImageStorage;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

final class RenameImageAction
{
    public function __construct(
        private readonly ImageStorage $storage,
    ) {}

    public function execute(
        User $user,
        string $uuid,
        string $rawCode,
        ?string $ipAddress = null,
    ): ProductImage {
        abort_unless($user->isActive(), 403);

        try {
            $code = new ImageCode($rawCode);
        } catch (InvalidArgumentException $exception) {
            throw ValidationException::withMessages([
                'code' => $exception->getMessage(),
            ]);
        }

        $imageLock = Cache::lock(
            'image-manager:image:'.$uuid,
            1800
        );

        if (! $imageLock->get()) {
            throw ValidationException::withMessages([
                'image' => 'تصویر در حال تغییر است.',
            ]);
        }

        $locks = [];
        $copied = false;
        $oldPath = null;
        $newPath = $code->fileName();

        try {
            $candidate = ProductImage::query()
                ->where('uuid', $uuid)
                ->firstOrFail();

            if ($candidate->code === $code->value) {
                return $candidate;
            }

            // Lock both codes in a consistent order.
            $codes = [
                $candidate->code,
                $code->value,
            ];

            sort($codes, SORT_STRING);

            foreach ($codes as $value) {
                $lock = Cache::lock(
                    'image-manager:publish:'.$value,
                    1800
                );

                if (! $lock->get()) {
                    throw ValidationException::withMessages([
                        'code' => 'کد تصویر در حال استفاده است.',
                    ]);
                }

                $locks[] = $lock;
            }

            try {
                $image = DB::transaction(function () use (
                    $user,
                    $uuid,
                    $candidate,
                    $code,
                    $newPath,
                    $ipAddress,
                    &$oldPath,
                    &$copied,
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
                            'image' => 'امکان تغییر نام این تصویر وجود ندارد.',
                        ]);
                    }

                    if ($image->code !== $candidate->code) {
                        throw ValidationException::withMessages([
                            'code' => 'کد تصویر تغییر کرده است. دوباره تلاش کنید.',
                        ]);
                    }

                    if (
                        $image->disk !== config(
                            'image-manager.storage.library_disk'
                        )
                    ) {
                        throw new RuntimeException(
                            'فضای ذخیره‌سازی تصویر معتبر نیست.'
                        );
                    }

                    $duplicate = ProductImage::withTrashed()
                        ->where('code', $code->value)
                        ->where('id', '!=', $image->id)
                        ->exists();

                    if (
                        $duplicate
                        || $this->storage->libraryExists($newPath)
                    ) {
                        throw ValidationException::withMessages([
                            'code' => 'کد جدید قبلاً استفاده شده است.',
                        ]);
                    }

                    $oldPath = $image->storage_path;

                    $oldValues = [
                        'code' => $image->code,
                        'file_name' => $image->file_name,
                        'storage_path' => $oldPath,
                    ];

                    $this->storage->copyLibrary(
                        $oldPath,
                        $newPath
                    );

                    $copied = true;

                    $checksum = $this->storage
                        ->libraryChecksum($newPath);

                    if (! hash_equals(
                        $image->checksum,
                        $checksum
                    )) {
                        throw new RuntimeException(
                            'صحت فایل جدید تأیید نشد.'
                        );
                    }

                    $image->update([
                        'code' => $code->value,
                        'file_name' => $newPath,
                        'storage_path' => $newPath,
                        'updated_by' => $user->id,
                    ]);

                    ProductImageActivity::query()->create([
                        'product_image_id' => $image->id,
                        'user_id' => $user->id,
                        'action' => ProductImageActivityAction::CodeChanged,
                        'old_values' => $oldValues,
                        'new_values' => [
                            'code' => $code->value,
                            'file_name' => $newPath,
                            'storage_path' => $newPath,
                        ],
                        'ip_address' => $ipAddress,
                    ]);

                    return $image;
                });

            } catch (Throwable $exception) {
                if ($copied) {
                    try {
                        $registered = ProductImage::withTrashed()
                            ->where('disk', config(
                                'image-manager.storage.library_disk'
                            ))
                            ->where('storage_path', $newPath)
                            ->exists();

                        if (! $registered) {
                            $this->storage->deleteLibrary($newPath);
                        }
                    } catch (Throwable $cleanupException) {
                        report($cleanupException);
                    }
                }

                if (
                    $exception instanceof UniqueConstraintViolationException
                ) {
                    throw ValidationException::withMessages([
                        'code' => 'کد جدید قبلاً ثبت شده است.',
                    ]);
                }

                throw $exception;
            }

            // Remove the old file only after database commit.
            if ($oldPath !== null && $oldPath !== $newPath) {
                try {
                    $this->storage->deleteLibrary($oldPath);
                } catch (Throwable $exception) {
                    report($exception);
                }
            }

            return $image->refresh();

        } finally {
            foreach (array_reverse($locks) as $lock) {
                $lock->release();
            }

            $imageLock->release();
        }
    }
}
