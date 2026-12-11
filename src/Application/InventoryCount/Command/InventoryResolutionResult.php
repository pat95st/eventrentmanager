<?php

declare(strict_types=1);

namespace App\Application\InventoryCount\Command;

final class InventoryResolutionResult
{
    /** @param string[] $errors one message per refused unit */
    public function __construct(
        public readonly int $done,
        public readonly array $errors,
    ) {
    }
}
