<?php

declare(strict_types=1);

namespace App\Application\Costing\Query;

use App\Application\Query\QueryInterface;

/** Work times and extra costs of an event for the boxes on the event page (migration 203). */
final class GetRentalCostInputs implements QueryInterface
{
    public function __construct(
        public readonly string $rentalId,
    ) {
    }
}
