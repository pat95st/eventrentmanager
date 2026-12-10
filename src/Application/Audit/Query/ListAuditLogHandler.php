<?php

declare(strict_types=1);

namespace App\Application\Audit\Query;

use App\Application\Query\QueryHandlerInterface;
use App\Application\Query\QueryInterface;
use App\Domain\Audit\AuditLogRepositoryInterface;

final class ListAuditLogHandler implements QueryHandlerInterface
{
    public function __construct(private readonly AuditLogRepositoryInterface $log)
    {
    }

    public function handle(QueryInterface $query): mixed
    {
        assert($query instanceof ListAuditLog);

        $perPage = max(1, min(500, $query->perPage));
        $page = max(1, $query->page);
        $entries = $this->log->search($query->filter, $perPage, ($page - 1) * $perPage);

        return new AuditLogPage(
            AuditGroup::consecutive($entries),
            $this->log->count($query->filter),
            $page,
            $perPage,
            $this->log->actors(),
            $this->log->latestCheck(),
        );
    }
}
