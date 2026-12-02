<?php

namespace App\Actions\Fortify;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

final class AuthenticateUser
{
    public function __invoke(Request $request): ?User
    {
        $username = Str::lower(
            trim($request->string('username')->toString())
        );

        $password = $request->string('password')->toString();

        $user = User::query()
            ->where('username', $username)
            ->first();

        if (! $user) {
            return null;
        }

        if (! Hash::check($password, $user->password)) {
            return null;
        }

        if (! $user->is_active) {
            return null;
        }

        if (Hash::needsRehash($user->password)) {
            $user->forceFill([
                'password' => Hash::make($password),
            ])->save();
        }

        return $user;
    }
}
