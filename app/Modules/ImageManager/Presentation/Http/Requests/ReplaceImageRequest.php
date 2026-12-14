<?php

declare(strict_types=1);

namespace App\Modules\ImageManager\Presentation\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class ReplaceImageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isActive() === true;
    }

    public function rules(): array
    {
        return [
            'image' => [
                'required',
                'file',
                'image',
                'mimetypes:image/jpeg,image/png,image/webp',
                'max:'.config(
                    'image-manager.upload.max_file_size',
                    20480
                ),
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'image.required' => 'تصویر جدید را انتخاب کنید.',
            'image.file' => 'فایل انتخاب‌شده معتبر نیست.',
            'image.image' => 'فایل باید تصویر باشد.',
            'image.mimetypes' => 'فرمت تصویر مجاز نیست.',
            'image.max' => 'حجم تصویر بیشتر از حد مجاز است.',
        ];
    }
}
