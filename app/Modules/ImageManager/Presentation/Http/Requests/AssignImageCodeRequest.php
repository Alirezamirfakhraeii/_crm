<?php

declare(strict_types=1);

namespace App\Modules\ImageManager\Presentation\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class AssignImageCodeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isActive() === true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('code'))) {
            $this->merge([
                'code' => trim($this->input('code')),
            ]);
        }
    }

    public function rules(): array
    {
        return [
            'code' => [
                'required',
                'string',
                'max:'.config(
                    'image-manager.code.max_length',
                    100
                ),
                'regex:/\A[A-Za-z0-9_-]+\z/',
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'code.required' => 'وارد کردن کد محصول الزامی است.',
            'code.string' => 'کد محصول معتبر نیست.',
            'code.max' => 'طول کد محصول بیشتر از حد مجاز است.',
            'code.regex' => 'کد محصول فقط می‌تواند شامل حروف انگلیسی، اعداد، خط تیره و زیرخط باشد.',
        ];
    }
}
