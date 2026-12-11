<?php

declare(strict_types=1);

namespace App\Application\Subrental\Query;

use App\Application\Query\QueryInterface;

final class GetSubrental implements QueryInterface
{
    public function __construct(
        public readonly string $id,
    ) {
    }
}
