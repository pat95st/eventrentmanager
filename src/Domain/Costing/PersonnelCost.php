<?php

declare(strict_types=1);

namespace App\Domain\Costing;

/** Personnel cost of one technician at an event (result of PersonnelCostCalculator). */
final class PersonnelCost
{
    public function __construct(
        public readonly string $userId,
        public readonly string $name,
        public readonly float $amount,
        public readonly bool $planned,
        public readonly string $quantityLabel,
        public readonly ?string $hint = null,
    ) {
    }
}
