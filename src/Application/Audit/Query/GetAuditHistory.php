<?php

declare(strict_types=1);

namespace App\Application\Audit\Query;

use App\Application\Query\QueryInterface;

/** "Verlauf" of one record (decision F8): its audit log entries grouped per request, newest first. */
final class GetAuditHistory implements QueryInterface
{
    public function __construct(
        public readonly string $entityType,
        public readonly string $entityId,
    ) {
    }
}
