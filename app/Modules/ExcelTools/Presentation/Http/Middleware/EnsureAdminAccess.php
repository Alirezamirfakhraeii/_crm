<?php

declare(strict_types=1);

namespace App\Modules\ExcelTools\Presentation\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class EnsureAdminAccess
{
    public function handle(
        Request $request,
        Closure $next
    ): Response {
        $user = $request->user();

        abort_unless(
            $user instanceof User
            && $user->username === 'hemat' // hemat is a name of our admins, just hemat can do it.
            && $user->is_active === true,
            403,
            'شما مجوز دسترسی به این بخش را ندارید.'
        );

        return $next($request);
    }
}
