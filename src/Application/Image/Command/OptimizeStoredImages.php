<?php

declare(strict_types=1);

namespace App\Application\Image\Command;

use App\Application\Command\CommandInterface;

/**
 * Optimizes existing images (Settings › Bildoptimierung › "Bestehende Bilder
 * optimieren") with the configured compression level. Runs in batches: it
 * starts at $offset in the catalog and stops after $timeBudgetSeconds, the
 * result says where the next batch continues.
 */
final class OptimizeStoredImages implements CommandInterface
{
    public function __construct(
        public readonly int $offset = 0,
        // Also compress images that have already been optimized (e.g. after choosing a stronger level).
        public readonly bool $includeAlreadyOptimized = false,
        // null = no limit (CLI)
        public readonly ?float $timeBudgetSeconds = 15.0,
    ) {
    }
}
