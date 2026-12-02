<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

class CrmUsersSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local', 'testing')) {
            throw new RuntimeException(
                'This seeder is only allowed in development.'
            );
        }

        $password = config('crm.initial_password');

        if (! is_string($password) || $password === '') {
            throw new RuntimeException(
                'CRM_INITIAL_PASSWORD is not configured.'
            );
        }

        $usernames = [
            'hemat',
            'alireza',
            'safari',
        ];

        foreach ($usernames as $username) {
            $user = User::firstOrNew([
                'username' => $username,
            ]);

            if ($user->exists) {
                continue;
            }

            $user->forceFill([
                'name' => $username,
                'email' => $username.'@asagallery.shop',
                'email_verified_at' => now(),
                'password' => Hash::make($password),
                'is_active' => true,
            ])->save();
        }
    }
}
