<?php

declare(strict_types=1);

namespace App\Application\Subrental\Query;

use App\Application\Query\QueryInterface;

final class GetSubrentalReport implements QueryInterface
{
    public function __construct(
        public readonly \DateTimeImmutable $from,
        public readonly \DateTimeImmutable $until,
        public readonly ?string $categoryId = null,
        public readonly ?string $supplierId = null,
    ) {
    }
}
