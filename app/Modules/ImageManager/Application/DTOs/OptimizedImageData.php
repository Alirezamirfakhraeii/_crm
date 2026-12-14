<?php

declare(strict_types=1);

namespace App\Modules\ImageManager\Application\DTOs;

final readonly class OptimizedImageData
{
    public function __construct(
        public string $path,
        public int $originalSize,
        public int $optimizedSize,
        public int $width,
        public int $height,
        public string $checksum,
        public string $mimeType = 'image/webp',
    ) {}

    public function compressionPercentage(): float
    {
        if ($this->originalSize <= 0) {
            return 0.0;
        }

        return round(
            (1 - ($this->optimizedSize / $this->originalSize)) * 100,
            2
        );
    }

    public function toArray(): array
    {
        return [
            'path' => $this->path,
            'original_size' => $this->originalSize,
            'optimized_size' => $this->optimizedSize,
            'width' => $this->width,
            'height' => $this->height,
            'checksum' => $this->checksum,
            'mime_type' => $this->mimeType,
            'compression_percentage' => $this->compressionPercentage(),
        ];
    }
}
