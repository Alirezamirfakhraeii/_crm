<?php

declare(strict_types=1);

namespace App\Modules\ImageManager\Application\Actions;

use App\Models\User;
use App\Modules\ImageManager\Domain\Enums\ImageUploadBatchStatus;
use App\Modules\ImageManager\Domain\Enums\ImageUploadItemStatus;
use App\Modules\ImageManager\Domain\ValueObjects\ImageCode;
use App\Modules\ImageManager\Infrastructure\Persistence\Models\ImageUploadBatch;
use App\Modules\ImageManager\Infrastructure\Persistence\Models\ImageUploadItem;
use App\Modules\ImageManager\Infrastructure\Persistence\Models\ProductImage;
use App\Modules\ImageManager\Infrastructure\Storage\ImageStorage;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

final class AssignImageCodeAction
{
    public function __construct(
        private readonly ImageStorage $storage,
    ) {}

    public function execute(
        User $user,
        string $itemUuid,
        string $rawCode,
    ): ImageUploadItem {
        try {
            $code = new ImageCode($rawCode);
        } catch (InvalidArgumentException $exception) {
            throw ValidationException::withMessages([
                'code' => $exception->getMessage(),
            ]);
        }

        return DB::transaction(function () use (
            $user,
            $itemUuid,
            $code,
        ): ImageUploadItem {
            $candidate = ImageUploadItem::query()
                ->where('uuid', $itemUuid)
                ->whereHas('batch', function ($query) use ($user) {
                    $query->where('user_id', $user->id);
                })
                ->firstOrFail();

            $batch = ImageUploadBatch::query()
                ->whereKey($candidate->batch_id)
                ->where('user_id', $user->id)
                ->lockForUpdate()
                ->firstOrFail();

            $item = $batch->items()
                ->where('uuid', $itemUuid)
                ->lockForUpdate()
                ->firstOrFail();

            if ($batch->isExpired()) {
                throw ValidationException::withMessages([
                    'code' => 'مهلت این گروه به پایان رسیده است.',
                ]);
            }

            if (in_array($batch->status, [
                ImageUploadBatchStatus::Cancelled,
                ImageUploadBatchStatus::Expired,
                ImageUploadBatchStatus::Completed,
                ImageUploadBatchStatus::Publishing,
            ], true)) {
                throw ValidationException::withMessages([
                    'code' => 'امکان تغییر کد در این گروه وجود ندارد.',
                ]);
            }

            if ($item->status !== ImageUploadItemStatus::Ready) {
                throw ValidationException::withMessages([
                    'code' => 'تصویر هنوز آماده دریافت کد نیست.',
                ]);
            }

            $duplicateInBatch = $batch->items()
                ->where('id', '!=', $item->id)
                ->where('code', $code->value)
                ->exists();

            if ($duplicateInBatch) {
                throw ValidationException::withMessages([
                    'code' => 'این کد برای تصویر دیگری در همین گروه ثبت شده است.',
                ]);
            }

            $duplicateInLibrary = ProductImage::withTrashed()
                ->where('code', $code->value)
                ->exists();

            if ($duplicateInLibrary) {
                throw ValidationException::withMessages([
                    'code' => 'این کد قبلاً در کتابخانه تصاویر ثبت شده است.',
                ]);
            }

            if ($this->storage->libraryExists($code->fileName())) {
                throw ValidationException::withMessages([
                    'code' => 'فایلی با این کد در فضای ذخیره‌سازی وجود دارد.',
                ]);
            }

            $item->update([
                'code' => $code->value,
                'error_message' => null,
            ]);

            return $item->refresh();
        });
    }
}
