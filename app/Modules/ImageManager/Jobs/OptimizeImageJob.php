<?php

declare(strict_types=1);

namespace App\Modules\ImageManager\Jobs;

use App\Modules\ImageManager\Application\Services\BatchStatusManager;
use App\Modules\ImageManager\Domain\Enums\ImageUploadItemStatus;
use App\Modules\ImageManager\Infrastructure\ImageProcessing\ImageOptimizer;
use App\Modules\ImageManager\Infrastructure\Persistence\Models\ImageUploadItem;
use App\Modules\ImageManager\Infrastructure\Storage\ImageStorage;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

final class OptimizeImageJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 120;

    public function __construct(
        public readonly int $itemId,
    ) {
        $this->onQueue(
            config('image-manager.queue.name', 'images')
        );

        $this->afterCommit();
    }

    public function middleware(): array
    {
        return [
            (new WithoutOverlapping(
                'image-upload-item:'.$this->itemId
            ))
                ->releaseAfter(15)
                ->expireAfter(180),
        ];
    }

    public function backoff(): array
    {
        return [10, 30, 60];
    }

    public function handle(
        ImageOptimizer $optimizer,
        ImageStorage $storage,
    ): void {
        $item = ImageUploadItem::query()->find($this->itemId);

        if ($item === null) {
            return;
        }

        if (! in_array($item->status, [
            ImageUploadItemStatus::Uploaded,
            ImageUploadItemStatus::Processing,
        ], true)) {
            return;
        }

        $item->update([
            'status' => ImageUploadItemStatus::Processing,
            'error_message' => null,
        ]);

        $item->increment('attempts');

        $result = null;

        try {
            if ($item->original_path === null) {
                throw new RuntimeException(
                    'مسیر فایل اولیه مشخص نیست.'
                );
            }

            $sourcePath = $storage->stagingPath(
                $item->original_path
            );

            $result = $optimizer->optimize($sourcePath);

            $updated = ImageUploadItem::query()
                ->whereKey($this->itemId)
                ->where(
                    'status',
                    ImageUploadItemStatus::Processing->value
                )
                ->update([
                    'optimized_path' => $result->path,
                    'original_size' => $result->originalSize,
                    'optimized_size' => $result->optimizedSize,
                    'width' => $result->width,
                    'height' => $result->height,
                    'checksum' => $result->checksum,
                    'status' => ImageUploadItemStatus::Ready->value,
                    'processed_at' => now(),
                    'error_message' => null,
                ]);

            if ($updated === 0) {
                $storage->deleteStaging($result->path);

                return;
            }

        } catch (Throwable $exception) {
            if ($result !== null) {
                try {
                    $storage->deleteStaging($result->path);
                } catch (Throwable $cleanupException) {
                    report($cleanupException);
                }
            }

            Log::warning('Image optimization attempt failed.', [
                'item_id' => $this->itemId,
                'attempt' => $this->attempts(),
                'exception' => $exception->getMessage(),
            ]);

            throw $exception;
        }
    }

    public function failed(?Throwable $exception): void
    {

        ImageUploadItem::query()
            ->whereKey($this->itemId)
            ->whereIn('status', [
                ImageUploadItemStatus::Uploaded->value,
                ImageUploadItemStatus::Processing->value,
            ])
            ->update([
                'status' => ImageUploadItemStatus::Failed->value,
                'error_message' => 'پردازش تصویر ناموفق بود. لطفاً مجدداً تلاش کنید.',
            ]);

        $item = ImageUploadItem::query()->find($this->itemId);

        if ($item !== null) {
            app(BatchStatusManager::class)->refresh($item->batch_id);
        }

        Log::error('Image optimization job failed.', [
            'item_id' => $this->itemId,
            'exception' => $exception?->getMessage(),
        ]);

    }
}
