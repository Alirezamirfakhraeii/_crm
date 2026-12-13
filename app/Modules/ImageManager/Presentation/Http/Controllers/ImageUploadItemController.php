<?php

declare(strict_types=1);

namespace App\Modules\ImageManager\Presentation\Http\Controllers;

use App\Models\User;
use App\Modules\ImageManager\Application\Actions\AssignImageCodeAction;
use App\Modules\ImageManager\Presentation\Http\Requests\AssignImageCodeRequest;
use App\Modules\ImageManager\Presentation\Http\Resources\ImageUploadItemResource;

final class ImageUploadItemController
{
    public function assignCode(
        AssignImageCodeRequest $request,
        string $uuid,
        AssignImageCodeAction $action,
    ): ImageUploadItemResource {
        $user = $request->user();

        abort_unless($user instanceof User, 403);

        $item = $action->execute(
            $user,
            $uuid,
            $request->validated('code'),
        );

        return new ImageUploadItemResource($item);
    }
}
