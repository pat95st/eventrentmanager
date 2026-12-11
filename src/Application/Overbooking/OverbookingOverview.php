<?php

declare(strict_types=1);

namespace App\Application\Overbooking;

use DateTimeImmutable;

/** Events with overbooked material in a period, sorted by start. */
final class OverbookingOverview
{
    /** @param list<OverbookedRental> $rentals */
    public function __construct(
        public readonly DateTimeImmutable $from,
        public readonly DateTimeImmutable $to,
        public readonly array $rentals,
    ) {
    }
}
