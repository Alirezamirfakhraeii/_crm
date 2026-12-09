<?php

namespace App\Enums;

enum PermissionName: string
{
    // Dashboard
    case DashboardView = 'dashboard.view';

    // Users
    case UsersView = 'users.view';
    case UsersCreate = 'users.create';
    case UsersUpdate = 'users.update';
    case UsersActivate = 'users.activate';
    case UsersDeactivate = 'users.deactivate';
    case UsersAssignRoles = 'users.assign_roles';

    // Roles
    case RolesView = 'roles.view';
    case RolesCreate = 'roles.create';
    case RolesUpdate = 'roles.update';
    case RolesDelete = 'roles.delete';
    case RolesAssignPermissions = 'roles.assign_permissions';

    // Permissions
    case PermissionsView = 'permissions.view';

    public function label(): string
    {
        return match ($this) {
            self::DashboardView => 'مشاهده داشبورد',

            self::UsersView => 'مشاهده کاربران',
            self::UsersCreate => 'ایجاد کاربر',
            self::UsersUpdate => 'ویرایش کاربر',
            self::UsersActivate => 'فعال‌سازی کاربر',
            self::UsersDeactivate => 'غیرفعال‌سازی کاربر',
            self::UsersAssignRoles => 'تخصیص نقش به کاربران',

            self::RolesView => 'مشاهده نقش‌ها',
            self::RolesCreate => 'ایجاد نقش',
            self::RolesUpdate => 'ویرایش نقش',
            self::RolesDelete => 'حذف نقش',
            self::RolesAssignPermissions => 'تخصیص مجوز به نقش‌ها',

            self::PermissionsView => 'مشاهده مجوزها',
        };
    }

    public function module(): string
    {
        return explode('.', $this->value, 2)[0];
    }
}
