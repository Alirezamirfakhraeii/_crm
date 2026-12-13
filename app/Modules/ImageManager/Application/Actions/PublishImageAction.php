<?php

declare(strict_types=1);

namespace App\Modules\ImageManager\Application\Actions;

use App\Models\User;
use App\Modules\ImageManager\Application\Services\BatchStatusManager;
use App\Modules\ImageManager\Domain\Enums\ImageUploadBatchStatus;
use App\Modules\ImageManager\Domain\Enums\ImageUploadItemStatus;
use App\Modules\ImageManager\Domain\Enums\ProductImageActivityAction;
use App\Modules\ImageManager\Domain\Enums\ProductImageStatus;
use App\Modules\ImageManager\Domain\ValueObjects\ImageCode;
use App\Modules\ImageManager\Infrastructure\Persistence\Models\ImageUploadBatch;
use App\Modules\ImageManager\Infrastructure\Persistence\Models\ImageUploadItem;
use App\Modules\ImageManager\Infrastructure\Persistence\Models\ProductImage;
use App\Modules\ImageManager\Infrastructure\Persistence\Models\ProductImageActivity;
use App\Modules\ImageManager\Infrastructure\Storage\ImageStorage;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

final class PublishImageAction
{
    public function __construct(
        private readonly ImageStorage $storage,
        private readonly BatchStatusManager $statusManager,
    ) {}

    public function execute(
        User $user,
        string $itemUuid,
        ?string $ipAddress = null,
    ): ProductImage {
        $candidate = ImageUploadItem::query()
            ->where('uuid', $itemUuid)
            ->whereHas('batch', function ($query) use ($user) {
                $query->where('user_id', $user->id);
            })
            ->firstOrFail();

        if ($candidate->isPublished()) {
            return ProductImage::query()
                ->findOrFail($candidate->product_image_id);
        }

        if ($candidate->code === null) {
            throw ValidationException::withMessages([
                'code' => 'ابتدا کد تصویر را وارد کنید.',
            ]);
        }

        $code = new ImageCode($candidate->code);

        $lock = Cache::lock(
            'image-manager:publish:'.$code->value,
            1800
        );

        if (! $lock->get()) {
            throw ValidationException::withMessages([
                'code' => 'این کد در حال پردازش است.',
            ]);
        }

        $destination = $code->fileName();

        $writeStarted = false;

        try {
            $productImage = DB::transaction(function () use (
                $user,
                $candidate,
                $code,
                $destination,
                $ipAddress,
                &$writeStarted,
            ): ProductImage {
                $batch = ImageUploadBatch::query()
                    ->whereKey($candidate->batch_id)
                    ->where('user_id', $user->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $item = $batch->items()
                    ->whereKey($candidate->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($item->isPublished()) {
                    return ProductImage::query()
                        ->findOrFail($item->product_image_id);
                }

                if ($batch->isExpired()) {
                    throw ValidationException::withMessages([
                        'image' => 'مهلت انتشار به پایان رسیده است.',
                    ]);
                }

                if (! in_array($batch->status, [
                    ImageUploadBatchStatus::Ready,
                    ImageUploadBatchStatus::PartiallyPublished,
                ], true)) {
                    throw ValidationException::withMessages([
                        'image' => 'این گروه آماده انتشار نیست.',
                    ]);
                }

                if ($item->status !== ImageUploadItemStatus::Ready) {
                    throw ValidationException::withMessages([
                        'image' => 'تصویر آماده انتشار نیست.',
                    ]);
                }

                if ($item->code !== $code->value) {
                    throw ValidationException::withMessages([
                        'code' => 'کد تصویر تغییر کرده است. دوباره تلاش کنید.',
                    ]);
                }

                if (
                    $item->optimized_path === null
                    || $item->checksum === null
                    || $item->optimized_size === null
                    || $item->width === null
                    || $item->height === null
                ) {
                    throw new RuntimeException(
                        'اطلاعات تصویر بهینه‌شده ناقص است.'
                    );
                }

                if (
                    ProductImage::withTrashed()
                        ->where('code', $code->value)
                        ->exists()
                    || $this->storage->libraryExists($destination)
                ) {
                    throw ValidationException::withMessages([
                        'code' => 'این کد قبلاً استفاده شده است.',
                    ]);
                }

                $productImage = ProductImage::query()->create([
                    'code' => $code->value,
                    'original_name' => $item->original_name,
                    'file_name' => $destination,
                    'disk' => config(
                        'image-manager.storage.library_disk'
                    ),
                    'storage_path' => $destination,
                    'mime_type' => 'image/webp',
                    'original_size' => $item->original_size,
                    'optimized_size' => $item->optimized_size,
                    'width' => $item->width,
                    'height' => $item->height,
                    'checksum' => $item->checksum,
                    'status' => ProductImageStatus::Pending,
                    'uploaded_by' => $user->id,
                ]);

                $item->update([
                    'status' => ImageUploadItemStatus::Publishing,
                ]);

                $writeStarted = true;

                $this->storage->publish(
                    $item->optimized_path,
                    $destination,
                );

                $checksum = $this->storage
                    ->libraryChecksum($destination);

                if (! hash_equals($item->checksum, $checksum)) {
                    throw new RuntimeException(
                        'صحت فایل منتشرشده تأیید نشد.'
                    );
                }

                $productImage->update([
                    'status' => ProductImageStatus::Published,
                    'published_at' => now(),
                ]);

                $item->update([
                    'product_image_id' => $productImage->id,
                    'status' => ImageUploadItemStatus::Published,
                    'published_at' => now(),
                    'error_message' => null,
                ]);

                ProductImageActivity::query()->create([
                    'product_image_id' => $productImage->id,
                    'user_id' => $user->id,
                    'action' => ProductImageActivityAction::Created,
                    'new_values' => [
                        'code' => $productImage->code,
                        'file_name' => $productImage->file_name,
                        'storage_path' => $productImage->storage_path,
                        'checksum' => $productImage->checksum,
                    ],
                    'metadata' => [
                        'batch_uuid' => $batch->uuid,
                        'item_uuid' => $item->uuid,
                    ],
                    'ip_address' => $ipAddress,
                ]);

                return $productImage;
            });

        } catch (Throwable $exception) {
            // A failed remote write can have an ambiguous outcome. Never delete an unregistered destination automatically.
            if ($writeStarted) {
                report($exception);
            }

            if ($exception instanceof UniqueConstraintViolationException) {
                throw ValidationException::withMessages([
                    'code' => 'این کد قبلاً ثبت شده است.',
                ]);
            }

            throw $exception;
        } finally {
            $lock->release();
        }

        $this->statusManager->refresh($candidate->batch_id);

        return $productImage;
    }
}
