<?php

declare(strict_types=1);

namespace App\Domain\Damage;

/** Filters of the damage list. */
final class DamageFilter
{
    public function __construct(
        public readonly ?DamageStatus $status = null,
        // true = only gemeldet/bewertet/abgerechnet
        public readonly bool $openOnly = false,
        public readonly ?DamageLiability $liability = null,
        public readonly ?string $customerId = null,
        public readonly ?string $articleId = null,
        public readonly ?string $rentalId = null,
        public readonly ?string $inventoryNumberId = null,
        public readonly ?string $searchTerm = null,
        // Missing accessories (migration 209): only provisional damages whose
        // deadline for the late delivery is before this day.
        public readonly ?\DateTimeImmutable $returnOverdueOn = null,
    ) {
    }
}
