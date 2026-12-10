<?php

declare(strict_types=1);

namespace App\Application\Audit;

use App\Domain\Audit\AuditAction;
use App\Domain\Audit\AuditEntityType;
use App\Domain\Audit\AuditLogRepositoryInterface;
use App\Domain\Audit\AuditRecord;
use App\Shared\Uuid;
use DateTimeImmutable;

/**
 * Deletes audit log entries after the retention period (decision F7: 10
 * years, the retention period for accounting records). Before deleting, an
 * anchor row with the hash of the last deleted row is appended (F23), so the
 * chain verification continues at the anchor and the purge itself is
 * documented.
 */
final class AuditPurger
{
    public const RETENTION_YEARS = 10;

    public function __construct(private readonly AuditLogRepositoryInterface $log)
    {
    }

    /** @return int number of deleted entries */
    public function purge(DateTimeImmutable $now): int
    {
        $cutoff = $now->modify('-' . self::RETENTION_YEARS . ' years')->setTime(0, 0);

        return $this->log->purgeBefore($cutoff, new AuditRecord(
            id: Uuid::v4(),
            occurredAt: $now,
            entityType: AuditEntityType::AUDIT_LOG,
            entityId: null,
            entityLabel: null,
            action: AuditAction::PURGED,
            changes: [],
            refs: [],
            context: ['retention_years' => self::RETENTION_YEARS],
            userId: AuditContext::userId(),
            userName: AuditContext::userName(),
            impersonatorUserId: AuditContext::impersonatorUserId(),
            impersonatorName: AuditContext::impersonatorName(),
            channel: AuditContext::channel()->value,
            channelDetail: AuditContext::channelDetail(),
            correlationId: AuditContext::correlationId(),
        ));
    }
}
