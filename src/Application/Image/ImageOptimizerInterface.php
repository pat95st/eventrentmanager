<?php

declare(strict_types=1);

namespace App\Application\Image;

use App\Domain\Image\ImageCompressionLevel;

interface ImageOptimizerInterface
{
    /** Whether the optimizer can run on this server (e.g. ImageMagick installed). */
    public function isAvailable(): bool;

    /** Short description for the settings page, e.g. "ImageMagick 6.9.12". */
    public function description(): ?string;

    /**
     * Optimizes the file in place. Returns null if the file is not a
     * supported image (JPEG, PNG, WebP); the file then stays untouched.
     * The file is only replaced if the optimized version is smaller.
     *
     * @throws \RuntimeException if the optimization failed
     */
    public function optimize(string $absolutePath, ImageCompressionLevel $level): ?ImageOptimizationResult;
}
