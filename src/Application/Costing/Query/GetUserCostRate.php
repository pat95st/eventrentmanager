<?php

declare(strict_types=1);

namespace App\Application\Costing\Query;

use App\Application\Query\QueryInterface;

/** Individual internal cost rates of a user (migration 203). */
final class GetUserCostRate implements QueryInterface
{
    public function __construct(
        public readonly string $userId,
    ) {
    }
}
