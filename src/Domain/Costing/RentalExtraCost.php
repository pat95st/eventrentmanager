<?php

declare(strict_types=1);

namespace App\Domain\Costing;

use DateTimeImmutable;

/** Additional cost of an event entered by hand (net, migration 203), e.g. freelancer, hotel or catering. */
final class RentalExtraCost
{
    public function __construct(
        public readonly string $id,
        public readonly string $rentalId,
        public readonly ExtraCostCategory $category,
        public readonly string $label,
        public readonly string $amount,
        public readonly ?string $receiptId,
        public readonly DateTimeImmutable $createdAt,
    ) {
    }
}
