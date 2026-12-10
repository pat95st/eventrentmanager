<?php

declare(strict_types=1);

namespace App\Application\Audit\Query;

use App\Application\Query\QueryHandlerInterface;
use App\Application\Query\QueryInterface;
use App\Domain\Audit\AuditLogRepositoryInterface;

final class GetAuditHistoryHandler implements QueryHandlerInterface
{
    public function __construct(private readonly AuditLogRepositoryInterface $log)
    {
    }

    /** @return list<AuditGroup> newest first */
    public function handle(QueryInterface $query): mixed
    {
        assert($query instanceof GetAuditHistory);

        return array_reverse(AuditGroup::consecutive($this->log->findByEntity($query->entityType, $query->entityId)));
    }
}
