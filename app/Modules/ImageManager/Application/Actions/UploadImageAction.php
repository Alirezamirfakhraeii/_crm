<?php

declare(strict_types=1);

namespace App\Modules\ImageManager\Application\Actions;

use App\Models\User;
use App\Modules\ImageManager\Domain\Enums\ImageUploadBatchStatus;
use App\Modules\ImageManager\Domain\Enums\ImageUploadItemStatus;
use App\Modules\ImageManager\Infrastructure\Persistence\Models\ImageUploadBatch;
use App\Modules\ImageManager\Infrastructure\Persistence\Models\ImageUploadItem;
use App\Modules\ImageManager\Infrastructure\Storage\ImageStorage;
use App\Modules\ImageManager\Jobs\OptimizeImageJob;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

final class UploadImageAction
{
    public function __construct(
        private readonly ImageStorage $storage,
    ) {}

    public function execute(
        User $user,
        string $batchUuid,
        UploadedFile $file,
    ): ImageUploadItem {
        $originalPath = null;

        try {
            $item = DB::transaction(function () use (
                $user,
                $batchUuid,
                $file,
                &$originalPath,
            ): ImageUploadItem {
                $batch = ImageUploadBatch::query()
                    ->where('uuid', $batchUuid)
                    ->where('user_id', $user->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($batch->isExpired()) {
                    throw ValidationException::withMessages([
                        'image' => 'مهلت آپلود این گروه به پایان رسیده است.',
                    ]);
                }

                if (! in_array($batch->status, [
                    ImageUploadBatchStatus::Draft,
                    ImageUploadBatchStatus::Processing,
                    ImageUploadBatchStatus::Ready,
                    ImageUploadBatchStatus::Failed,
                ], true)) {
                    throw ValidationException::withMessages([
                        'image' => 'امکان افزودن تصویر به این گروه وجود ندارد.',
                    ]);
                }

                $maxFiles = (int) config(
                    'image-manager.upload.max_files',
                    50
                );

                if ($batch->items()->count() >= $maxFiles) {
                    throw ValidationException::withMessages([
                        'image' => 'ظرفیت این گروه تکمیل شده است.',
                    ]);
                }

                $originalPath = $this->storage
                    ->storeOriginal($file);

                $item = $batch->items()->create([
                    'original_name' => $file->getClientOriginalName(),

                    'original_mime_type' => $file->getMimeType(),

                    'original_path' => $originalPath,

                    'original_size' => $file->getSize(),

                    'status' => ImageUploadItemStatus::Uploaded,
                ]);

                $batch->update([
                    'status' => ImageUploadBatchStatus::Processing,
                ]);

                return $item;
            });
        } catch (Throwable $exception) {
            if ($originalPath !== null) {
                try {
                    $this->storage->deleteStaging($originalPath);
                } catch (Throwable $cleanupException) {
                    report($cleanupException);
                }
            }

            throw $exception;
        }

        OptimizeImageJob::dispatch($item->id);

        return $item;
    }
}
