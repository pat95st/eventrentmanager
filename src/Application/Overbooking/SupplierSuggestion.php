<?php

declare(strict_types=1);

namespace App\Application\Overbooking;

use DateTimeImmutable;

/** A supplier the article was subrented from before, with the last price. */
final class SupplierSuggestion
{
    public function __construct(
        public readonly string $supplierId,
        public readonly string $supplierName,
        public readonly string $unitPrice,
        public readonly string $pricingModeLabel,
        public readonly string $subrentalId,
        public readonly string $subrentalNumber,
        public readonly DateTimeImmutable $rentFrom,
    ) {
    }
}
