<?php

declare(strict_types=1);

namespace App\Modules\ExcelTools\Presentation\Http\Requests;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

final class ProcessExcelRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user instanceof User
            && $user->username === 'hemat'
            && $user->is_active === true;
    }

    public function rules(): array
    {
        return [
            'file1' => [
                'required',
                'file',
                'mimes:xlsx,xls',
                'max:51200',
            ],

            'file2' => [
                'required',
                'file',
                'mimes:xlsx,xls',
                'max:51200',
            ],

            'file3' => [
                'required',
                'file',
                'mimes:xlsx,xls',
                'max:51200',
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'required' => 'انتخاب :attribute الزامی است.',
            'file' => ':attribute معتبر نیست.',
            'mimes' => ':attribute باید با فرمت XLS یا XLSX باشد.',
            'max' => 'حجم :attribute نباید بیشتر از ۵۰ مگابایت باشد.',
            'uploaded' => 'بارگذاری :attribute ناموفق بود.',
        ];
    }

    public function attributes(): array
    {
        return [
            'file1' => 'فایل اصلی محصولات',
            'file2' => 'فایل مرجع اول',
            'file3' => 'فایل مرجع دوم',
        ];
    }
}
