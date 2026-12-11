<?php

declare(strict_types=1);

namespace App\Application\InventoryCount\Query;

use App\Application\Query\QueryInterface;

final class ListInventoryCounts implements QueryInterface
{
    public function __construct(
        public readonly ?string $status = null, // InventoryCountStatus value, null = all
        public readonly int $page = 1,
        public readonly int $pageSize = 25,
    ) {
    }
}
