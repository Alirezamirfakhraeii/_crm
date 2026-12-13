<?php

declare(strict_types=1);

namespace App\Modules\ImageManager\Application\Services;

use App\Modules\ImageManager\Domain\Enums\ImageUploadBatchStatus;
use App\Modules\ImageManager\Domain\Enums\ImageUploadItemStatus;
use App\Modules\ImageManager\Infrastructure\Persistence\Models\ImageUploadBatch;
use Illuminate\Support\Facades\DB;

final class BatchStatusManager
{
    public function refresh(int $batchId): void
    {
        DB::transaction(function () use ($batchId): void {
            $batch = ImageUploadBatch::query()
                ->lockForUpdate()
                ->find($batchId);

            if ($batch === null) {
                return;
            }

            if (in_array($batch->status, [
                ImageUploadBatchStatus::Cancelled,
                ImageUploadBatchStatus::Expired,
                ImageUploadBatchStatus::Completed,
            ], true)) {
                return;
            }

            $statuses = $batch->items()
                ->pluck('status')
                ->map(
                    fn ($status) => $status instanceof ImageUploadItemStatus
                        ? $status->value
                        : $status
                )
                ->countBy();

            $total = $statuses->sum();

            $uploaded = $statuses->get('uploaded', 0);
            $processing = $statuses->get('processing', 0);
            $ready = $statuses->get('ready', 0);
            $publishing = $statuses->get('publishing', 0);
            $published = $statuses->get('published', 0);
            $failed = $statuses->get('failed', 0);
            $cancelled = $statuses->get('cancelled', 0);
            $expired = $statuses->get('expired', 0);

            $status = match (true) {
                $total === 0 => ImageUploadBatchStatus::Draft,

                $published === $total => ImageUploadBatchStatus::Completed,

                $publishing > 0 => ImageUploadBatchStatus::Publishing,

                $uploaded > 0 || $processing > 0 => ImageUploadBatchStatus::Processing,

                $published > 0 => ImageUploadBatchStatus::PartiallyPublished,

                $ready > 0 => ImageUploadBatchStatus::Ready,

                $cancelled === $total => ImageUploadBatchStatus::Cancelled,

                $expired === $total => ImageUploadBatchStatus::Expired,

                $failed > 0 => ImageUploadBatchStatus::Failed,

                default => ImageUploadBatchStatus::Draft,
            };

            $batch->update([
                'status' => $status,
                'completed_at' => $status === ImageUploadBatchStatus::Completed
                        ? now()
                        : null,
            ]);
        });
    }
}
