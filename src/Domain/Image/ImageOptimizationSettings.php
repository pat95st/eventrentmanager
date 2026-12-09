<?php

declare(strict_types=1);

namespace App\Domain\Image;

/** Singleton row image_optimization_settings (migration 191). */
final class ImageOptimizationSettings
{
    public function __construct(
        public readonly bool $optimizeOnUpload = false,
        public readonly ImageCompressionLevel $compressionLevel = ImageCompressionLevel::Medium,
    ) {
    }
}
