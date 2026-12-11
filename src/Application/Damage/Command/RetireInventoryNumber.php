<?php

declare(strict_types=1);

namespace App\Application\Damage\Command;

use App\Application\Command\CommandInterface;

/** Retires a unit ("ausmustern"), e.g. after a loss or total loss. */
final class RetireInventoryNumber implements CommandInterface
{
    public function __construct(
        public readonly string $inventoryNumberId,
        public readonly ?string $retiredAt,
        public readonly ?string $reason,
        // Migration 202: kind of disposal (App\Domain\InventoryNumber\RetirementType, null = sonstiges)
        // and the inventory count a loss is written off from.
        public readonly ?string $retirementType = null,
        public readonly ?string $inventoryCountId = null,
    ) {
    }
}
