<?php

declare(strict_types=1);

namespace App\Modules\ImageManager\Application\Actions;

use App\Models\User;
use App\Modules\ImageManager\Domain\Enums\ImageUploadBatchStatus;
use App\Modules\ImageManager\Infrastructure\Persistence\Models\ImageUploadBatch;

final class CreateImageBatchAction
{
    public function execute(User $user): ImageUploadBatch
    {
        return ImageUploadBatch::query()->create([
            'user_id' => $user->id,
            'status' => ImageUploadBatchStatus::Draft,
            'expires_at' => now()->addHours(
                (int) config(
                    'image-manager.upload.expiration_hours',
                    24
                )
            ),
        ]);
    }
}
