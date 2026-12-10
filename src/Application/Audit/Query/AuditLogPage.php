<?php

declare(strict_types=1);

namespace App\Application\Audit\Query;

use App\Domain\Audit\AuditCheckResult;

final class AuditLogPage
{
    /**
     * @param list<AuditGroup> $groups entries of this page, grouped per request
     * @param list<array{id: string, name: string}> $actors
     */
    public function __construct(
        public readonly array $groups,
        public readonly int $total,
        public readonly int $page,
        public readonly int $perPage,
        public readonly array $actors,
        public readonly ?AuditCheckResult $latestCheck,
    ) {
    }

    public function pageCount(): int
    {
        return max(1, (int) ceil($this->total / max(1, $this->perPage)));
    }
}
