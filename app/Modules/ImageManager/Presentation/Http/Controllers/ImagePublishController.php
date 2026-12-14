<?php

declare(strict_types=1);

namespace App\Modules\ImageManager\Presentation\Http\Controllers;

use App\Models\User;
use App\Modules\ImageManager\Application\Actions\PublishImageBatchAction;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class ImagePublishController
{
    public function __invoke(
        Request $request,
        string $uuid,
        PublishImageBatchAction $action,
    ): JsonResponse {
        $user = $request->user();

        abort_unless($user instanceof User, 403);

        $result = $action->execute(
            $user,
            $uuid,
            $request->ip(),
        );

        return response()->json([
            'data' => $result,
        ]);
    }
}
