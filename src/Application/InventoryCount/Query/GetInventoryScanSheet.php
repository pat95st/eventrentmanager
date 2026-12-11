<?php

declare(strict_types=1);

namespace App\Application\InventoryCount\Query;

use App\Application\Query\QueryInterface;

/** Data for the scan page: target list of the warehouse and the units scanned so far. */
final class GetInventoryScanSheet implements QueryInterface
{
    public function __construct(public readonly string $id)
    {
    }
}
