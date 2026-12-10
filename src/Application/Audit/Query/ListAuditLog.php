<?php

declare(strict_types=1);

namespace App\Application\Audit\Query;

use App\Application\Query\QueryInterface;
use App\Domain\Audit\AuditFilter;

/** Global audit log page (decision F8), newest first. */
final class ListAuditLog implements QueryInterface
{
    public function __construct(
        public readonly AuditFilter $filter,
        public readonly int $page = 1,
        public readonly int $perPage = 100,
    ) {
    }
}
