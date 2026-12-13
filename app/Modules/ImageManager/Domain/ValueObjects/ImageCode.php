<?php

declare(strict_types=1);

namespace App\Modules\ImageManager\Domain\ValueObjects;

use InvalidArgumentException;

final readonly class ImageCode
{
    public string $value;

    public function __construct(string $value)
    {
        $value = trim($value);

        $maxLength = (int) config(
            'image-manager.code.max_length',
            100
        );

        $pattern = config(
            'image-manager.code.pattern',
            '/\A[A-Za-z0-9_-]+\z/'
        );

        if ($value === '') {
            throw new InvalidArgumentException(
                'وارد کردن کد تصویر الزامی است.'
            );
        }

        if (strlen($value) > $maxLength) {
            throw new InvalidArgumentException(
                'طول کد تصویر بیش از حد مجاز است.'
            );
        }

        if (preg_match($pattern, $value) !== 1) {
            throw new InvalidArgumentException(
                'کد تصویر فقط می‌تواند شامل حروف انگلیسی، اعداد، خط تیره و زیرخط باشد.'
            );
        }

        if (
            preg_match(
                '/\A(?:CON|PRN|AUX|NUL|COM[1-9]|LPT[1-9])\z/i',
                $value
            ) === 1
        ) {
            throw new InvalidArgumentException(
                'این کد برای نام فایل مجاز نیست.'
            );
        }

        $this->value = strtoupper($value);
    }

    public function fileName(): string
    {
        return $this->value.'.webp';
    }

    public function __toString(): string
    {
        return $this->value;
    }
}
