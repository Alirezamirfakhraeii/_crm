<?php

declare(strict_types=1);

namespace App\Modules\ImageManager\Application\Actions;

use App\Models\User;
use App\Modules\ImageManager\Application\Services\BatchStatusManager;
use App\Modules\ImageManager\Domain\Enums\ImageUploadItemStatus;
use App\Modules\ImageManager\Infrastructure\Persistence\Models\ImageUploadBatch;
use Illuminate\Validation\ValidationException;
use Throwable;

final class PublishImageBatchAction
{
    public function __construct(
        private readonly PublishImageAction $publishImage,
        private readonly BatchStatusManager $statusManager,
    ) {}

    public function execute(
        User $user,
        string $batchUuid,
        ?string $ipAddress = null,
    ): array {
        $batch = ImageUploadBatch::query()
            ->where('uuid', $batchUuid)
            ->where('user_id', $user->id)
            ->firstOrFail();

        if ($batch->isExpired()) {
            throw ValidationException::withMessages([
                'batch' => 'مهلت انتشار به پایان رسیده است.',
            ]);
        }

        $this->statusManager->refresh($batch->id);

        $items = $batch->items()
            ->where(
                'status',
                ImageUploadItemStatus::Ready->value
            )
            ->orderBy('id')
            ->get();

        if ($items->isEmpty()) {
            throw ValidationException::withMessages([
                'batch' => 'تصویر آماده انتشار وجود ندارد.',
            ]);
        }

        $published = [];
        $failed = [];

        foreach ($items as $item) {
            try {
                $image = $this->publishImage->execute(
                    $user,
                    $item->uuid,
                    $ipAddress,
                );

                $published[] = [
                    'item_uuid' => $item->uuid,
                    'image_uuid' => $image->uuid,
                    'code' => $image->code,
                    'file_name' => $image->file_name,
                ];

            } catch (ValidationException $exception) {
                $failed[] = [
                    'item_uuid' => $item->uuid,
                    'code' => $item->code,
                    'errors' => $exception->errors(),
                ];

            } catch (Throwable $exception) {
                report($exception);

                $failed[] = [
                    'item_uuid' => $item->uuid,
                    'code' => $item->code,
                    'errors' => [
                        'image' => [
                            'انتشار تصویر ناموفق بود.',
                        ],
                    ],
                ];
            }
        }

        $this->statusManager->refresh($batch->id);

        return [
            'batch_uuid' => $batch->uuid,
            'status' => $batch->refresh()->status->value,
            'total' => $items->count(),
            'published_count' => count($published),
            'failed_count' => count($failed),
            'published' => $published,
            'failed' => $failed,
        ];
    }
}
