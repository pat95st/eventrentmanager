<?php

declare(strict_types=1);

namespace App\Application\Costing;

use App\Application\Subrental\RentalCostLine;
use App\Domain\Rental\Rental;

/** Supplies cost lines of one kind for the calculation of an event (migration 203). */
interface RentalCostSourceInterface
{
    /** @return RentalCostLine[] */
    public function costsFor(Rental $rental): array;
}
