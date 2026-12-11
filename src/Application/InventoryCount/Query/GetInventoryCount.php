<?php

declare(strict_types=1);

namespace App\Application\InventoryCount\Query;

use App\Application\Query\QueryInterface;

/** Count with its reconciliation (live while open, frozen once closed). */
final class GetInventoryCount implements QueryInterface
{
    public function __construct(public readonly string $id)
    {
    }
}
