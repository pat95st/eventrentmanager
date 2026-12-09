<?php

declare(strict_types=1);

namespace App\Application\Damage\Query;

use App\Application\Query\QueryInterface;
use App\Domain\Damage\DamageFilter;

final class ListDamages implements QueryInterface
{
    public function __construct(
        public readonly DamageFilter $filter = new DamageFilter(),
        public readonly int $page = 1,
        public readonly int $pageSize = 25,
    ) {
    }
}
