<?php

declare(strict_types=1);

namespace App\Domain\Subrental;

use DateTimeImmutable;

/** Filters of the subrental list. $returnDueOnly = still awaiting return and due within the reminder lead time or overdue. */
final class SubrentalFilter
{
    public function __construct(
        public readonly ?string $search = null,
        public readonly ?SubrentalStatus $status = null,
        public readonly ?string $supplierId = null,
        public readonly ?DateTimeImmutable $from = null,
        public readonly ?DateTimeImmutable $until = null,
        public readonly ?DateTimeImmutable $returnDueBefore = null,
    ) {
    }
}
