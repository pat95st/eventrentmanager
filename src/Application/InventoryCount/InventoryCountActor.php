<?php

declare(strict_types=1);

namespace App\Application\InventoryCount;

/** The user performing an inventory count action (stored with scans and status changes). */
final class InventoryCountActor
{
    public function __construct(
        public readonly ?string $userId,
        public readonly ?string $name,
    ) {
    }
}
