<?php

declare(strict_types=1);

namespace App\Application\Subrental\Query;

use App\Application\Query\QueryInterface;

final class ListSubrentals implements QueryInterface
{
    public function __construct(
        public readonly \App\Domain\Subrental\SubrentalFilter $filter,
        public readonly int $page,
        public readonly int $pageSize,
    ) {
    }
}
