<?php

declare(strict_types=1);

namespace App\Application\Subrental;

/** Determines the net revenue of an event (see RentalRevenue). */
interface RentalRevenueReadModelInterface
{
    public function forRental(string $rentalId): RentalRevenue;
}
