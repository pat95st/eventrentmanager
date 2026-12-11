<?php

declare(strict_types=1);

namespace App\Application\Costing\Query;

use App\Application\Query\QueryInterface;

/** Contribution margin of all events starting in a period (migration 203). */
final class GetContributionMarginOverview implements QueryInterface
{
    public function __construct(
        public readonly \DateTimeImmutable $from,
        public readonly \DateTimeImmutable $to,
        public readonly ?string $customerId = null,
        public readonly bool $onlyFinished = false,
    ) {
    }
}
