<?php

declare(strict_types=1);

namespace App\Application\Costing\Command;

use App\Application\Command\CommandInterface;

/** Adds a manually entered cost to an event (migration 203). */
final class AddRentalExtraCost implements CommandInterface
{
    public function __construct(
        public readonly string $rentalId,
        public readonly string $category,
        public readonly string $label,
        public readonly string $amount,
        public readonly string $receiptId = '',
    ) {
    }
}
