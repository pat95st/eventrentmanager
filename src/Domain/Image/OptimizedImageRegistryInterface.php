<?php

declare(strict_types=1);

namespace App\Domain\Image;

/**
 * Remembers which stored files have already been optimized (table
 * optimized_images), so bulk runs do not compress the same image repeatedly.
 * Paths are relative to storage/uploads/.
 */
interface OptimizedImageRegistryInterface
{
    public function isOptimized(string $filePath): bool;

    public function markOptimized(string $filePath, ImageCompressionLevel $level, int $originalBytes, int $optimizedBytes): void;

    /** @return array{count: int, savedBytes: int} */
    public function statistics(): array;
}
