<?php

declare(strict_types=1);

namespace App\Modules\ImageManager\Presentation\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class EnsureImageManagerAccess
{
    public function handle(
        Request $request,
        Closure $next,
    ): Response {
        abort_unless(
            $request->user()?->isActive(),
            403,
            'شما اجازه دسترسی به مدیریت تصاویر را ندارید.'
        );

        return $next($request);
    }
}
