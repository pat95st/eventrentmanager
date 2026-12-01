<?php

declare(strict_types=1);

namespace App\Application\Image;

final class ImageOptimizationResult
{
    public function __construct(
        public readonly int $originalBytes,
        public readonly int $optimizedBytes,
        // false: the optimized version was not smaller, the file is unchanged.
        public readonly bool $replaced,
    ) {
    }

    public function savedBytes(): int
    {
        return max(0, $this->originalBytes - $this->optimizedBytes);
    }
}
