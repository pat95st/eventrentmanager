<?php

declare(strict_types=1);

namespace App\Application\Subrental\Query;

use App\Domain\Subrental\SubrentalItem;

/** A position with its display name, net line total and the pieces still out at customers. */
final class SubrentalItemView
{
    public function __construct(
        public readonly SubrentalItem $item,
        public readonly string $label,
        public readonly float $lineTotal,
        public readonly int $outstandingAtCustomers = 0,
        public readonly int $issuedTotal = 0,
    ) {
    }
}
