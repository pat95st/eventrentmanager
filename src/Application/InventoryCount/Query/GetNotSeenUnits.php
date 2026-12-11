<?php

declare(strict_types=1);

namespace App\Application\InventoryCount\Query;

use App\Application\Query\QueryInterface;

/** Cross-warehouse report "Lange nicht gesehen". */
final class GetNotSeenUnits implements QueryInterface
{
    public function __construct(
        public readonly ?int $months = null, // null = global default
        public readonly ?string $warehouseId = null, // null = all, '' = without home warehouse
    ) {
    }
}
