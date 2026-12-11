<?php

declare(strict_types=1);

namespace App\Application\Overbooking;

use App\Domain\Rental\Rental;

/** An event with at least one short article. */
final class OverbookedRental
{
    /** @param list<OverbookedArticle> $articles */
    public function __construct(
        public readonly Rental $rental,
        public readonly string $customerName,
        public readonly array $articles,
    ) {
    }

    public function missingPieces(): int
    {
        return array_sum(array_map(static fn (OverbookedArticle $a) => $a->shortage->shortage(), $this->articles));
    }
}
