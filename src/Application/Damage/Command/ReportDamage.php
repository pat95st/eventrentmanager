<?php

declare(strict_types=1);

namespace App\Application\Damage\Command;

use App\Application\Command\CommandInterface;

/**
 * Reports a damage. Either for an issued unit of an event ($issuedItemId,
 * from the return checklist), for an event without a specific unit
 * ($rentalId), or internally for a unit without an event ($inventoryNumberId).
 */
final class ReportDamage implements CommandInterface
{
    public function __construct(
        public readonly ?string $rentalId,
        public readonly ?string $inventoryNumberId,
        public readonly ?string $issuedItemId,
        public readonly string $title,
        public readonly ?string $description = null,
        public readonly ?string $liability = null,
        public readonly bool $isTotalLoss = false,
        public readonly ?string $estimatedAmount = null,
        // null = default from Settings › Schäden
        public readonly ?bool $blocksUnit = null,
        public readonly ?string $reportedByUserId = null,
        public readonly ?string $reportedByName = null,
    ) {
    }
}
