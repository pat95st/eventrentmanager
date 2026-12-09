<?php

declare(strict_types=1);

namespace App\Application\Damage\Query;

final class DamageListResult
{
    /**
     * @param DamageListEntry[] $entries
     * @param array<string, int> $countsByStatus
     */
    public function __construct(
        public readonly array $entries,
        public readonly int $total,
        public readonly int $page,
        public readonly int $pageSize,
        public readonly array $countsByStatus,
    ) {
    }
}
