<?php

declare(strict_types=1);

namespace App\Application\Subrental\Query;

use App\Application\Query\QueryInterface;

final class ListSubrentalsForSupplier implements QueryInterface
{
    public function __construct(
        public readonly string $supplierId,
    ) {
    }
}
