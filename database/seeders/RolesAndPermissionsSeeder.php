<?php

namespace Database\Seeders;

use App\Enums\PermissionName;
use App\Enums\RoleName;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolesAndPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)
            ->forgetCachedPermissions();

        DB::transaction(function (): void {
            foreach (PermissionName::cases() as $permission) {
                Permission::findOrCreate(
                    $permission->value,
                    'web',
                );
            }

            foreach (RoleName::cases() as $role) {
                $model = Role::findOrCreate(
                    $role->value,
                    'web',
                );

                $permissions = match ($role) {
                    RoleName::SuperAdmin => array_map(
                        static fn (PermissionName $permission): string => $permission->value,
                        PermissionName::cases(),
                    ),

                    RoleName::Manager,
                    RoleName::ItManager => [
                        PermissionName::DashboardView->value,
                        PermissionName::UsersView->value,
                    ],

                    default => [
                        PermissionName::DashboardView->value,
                    ],
                };

                $model->givePermissionTo($permissions);
            }
        });

        app(PermissionRegistrar::class)
            ->forgetCachedPermissions();
    }
}
