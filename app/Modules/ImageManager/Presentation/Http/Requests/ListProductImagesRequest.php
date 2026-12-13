<?php

declare(strict_types=1);

namespace App\Modules\ImageManager\Presentation\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ListProductImagesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isActive() === true;
    }

    public function rules(): array
    {
        return [
            'search' => [
                'nullable',
                'string',
                'max:100',
            ],

            'status' => [
                'nullable',
                Rule::in([
                    'all',
                    'published',
                    'deleted',
                    'missing',
                    'failed',
                ]),
            ],

            'sort' => [
                'nullable',
                Rule::in([
                    'newest',
                    'oldest',
                    'code_asc',
                    'code_desc',
                    'size_asc',
                    'size_desc',
                ]),
            ],

            'per_page' => [
                'nullable',
                'integer',
                Rule::in([12, 24, 48, 96]),
            ],

            'page' => [
                'nullable',
                'integer',
                'min:1',
            ],
        ];
    }
}
