<?php

declare(strict_types=1);

namespace App\Modules\ImageManager\Presentation\Http\Controllers;

use App\Models\User;
use App\Modules\ImageManager\Application\Services\BatchStatusManager;
use App\Modules\ImageManager\Domain\Enums\ImageUploadItemStatus;
use App\Modules\ImageManager\Infrastructure\Persistence\Models\ImageUploadBatch;
use App\Modules\ImageManager\Infrastructure\Persistence\Models\ImageUploadItem;
use App\Modules\ImageManager\Infrastructure\Storage\ImageStorage;
use App\Modules\ImageManager\Jobs\OptimizeImageJob;
use App\Modules\ImageManager\Presentation\Http\Resources\ImageUploadItemResource;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ImageRecoveryController
{
    public function retry(Request $request, string $uuid, ImageStorage $storage, BatchStatusManager $statuses): ImageUploadItemResource
    {
        return $this->change($request, $uuid, true, $storage, $statuses);
    }

    public function cancel(Request $request, string $uuid, ImageStorage $storage, BatchStatusManager $statuses): ImageUploadItemResource
    {
        return $this->change($request, $uuid, false, $storage, $statuses);
    }

    private function change(Request $request, string $uuid, bool $retry, ImageStorage $storage, BatchStatusManager $statuses): ImageUploadItemResource
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->isActive(), 403);
        $candidate = ImageUploadItem::query()->where('uuid', $uuid)->whereHas('batch', fn ($query) => $query->where('user_id', $user->id))->firstOrFail();
        $item = DB::transaction(function () use ($candidate, $user, $retry, $storage) {
            $batch = ImageUploadBatch::query()->whereKey($candidate->batch_id)->where('user_id', $user->id)->lockForUpdate()->firstOrFail();
            abort_if($batch->isExpired(), 410);
            if (in_array($batch->status->value, ['publishing', 'completed', 'cancelled', 'expired'], true)) {
                throw ValidationException::withMessages(['image' => 'این گروه قابل تغییر نیست.']);
            }
            $item = ImageUploadItem::query()->whereKey($candidate->id)->lockForUpdate()->firstOrFail();
            if ($retry) {
                if (! $item->status->canRetry() || ! $item->original_path || ! $storage->staging()->exists($item->original_path)) {
                    throw ValidationException::withMessages(['image' => 'امکان پردازش مجدد وجود ندارد.']);
                }
                $item->update(['status' => ImageUploadItemStatus::Uploaded, 'error_message' => null, 'processed_at' => null]);
                OptimizeImageJob::dispatch($item->id)->afterCommit();
            } else {
                // Do not cancel an item that a worker may already be processing.
                if (! in_array($item->status, [ImageUploadItemStatus::Ready, ImageUploadItemStatus::Failed], true)) {
                    throw ValidationException::withMessages(['image' => 'فقط تصاویر آماده یا ناموفق قابل لغو هستند.']);
                }
                $item->update(['status' => ImageUploadItemStatus::Cancelled, 'code' => null, 'error_message' => null]);
            }
            return $item;
        });
        $statuses->refresh($item->batch_id);
        return new ImageUploadItemResource($item->refresh());
    }
}
