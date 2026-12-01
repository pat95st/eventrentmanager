<?php

declare(strict_types=1);

namespace App\Application\Image\Command;

use App\Application\Command\CommandInterface;

final class UpdateImageOptimizationSettings implements CommandInterface
{
    public function __construct(
        public readonly bool $optimizeOnUpload,
        // "low", "medium" or "high", see App\Domain\Image\ImageCompressionLevel
        public readonly ?string $compressionLevel,
    ) {
    }
}
