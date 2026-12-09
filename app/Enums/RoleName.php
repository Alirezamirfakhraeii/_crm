<?php

namespace App\Enums;

enum RoleName: string
{
    case SuperAdmin = 'super_admin';
    case Manager = 'manager';
    case BranchManager = 'branch_manager';
    case SalesManager = 'sales_manager';
    case SalesAgent = 'sales_agent';
    case Accountant = 'accountant';
    case ItManager = 'it_manager';
    case Viewer = 'viewer';

    public function label(): string
    {
        return match ($this) {
            self::SuperAdmin => 'مدیر کل سیستم',
            self::Manager => 'مدیر سازمان',
            self::BranchManager => 'مدیر شعبه',
            self::SalesManager => 'مدیر فروش',
            self::SalesAgent => 'کارشناس فروش',
            self::Accountant => 'حسابدار',
            self::ItManager => 'مدیر فناوری اطلاعات',
            self::Viewer => 'مشاهده‌گر',
        };
    }
}
