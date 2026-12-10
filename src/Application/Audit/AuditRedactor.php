<?php

declare(strict_types=1);

namespace App\Application\Audit;

use App\Domain\Audit\AuditAction;
use App\Domain\Audit\AuditEntityType;
use App\Domain\Audit\AuditLogRepositoryInterface;

/**
 * GDPR erasure in the audit log: blacks out the values of a deleted record
 * (and its name where other entries refer to it) and records that as a
 * "redacted" entry, so the chain shows what was changed and when.
 */
final class AuditRedactor
{
    public function __construct(
        private readonly AuditLogRepositoryInterface $log,
        private readonly AuditLogger $audit,
    ) {
    }

    /**
     * @param list<string> $relatedIds further ids whose names are blacked out in references (e.g. contacts)
     * @return int number of redacted entries
     */
    public function redact(string $entityType, string $entityId, ?string $entityLabel, array $relatedIds = []): int
    {
        $seqs = $this->log->redact($entityType, $entityId, array_values(array_unique(array_merge([$entityId], $relatedIds))));
        $this->audit->record($entityType, $entityId, $entityLabel, AuditAction::REDACTED, [], [
            'reason' => 'gdpr_erasure',
            'redacted_entries' => count($seqs),
            'redacted_seqs' => $seqs,
        ]);

        return count($seqs);
    }

    /** @param list<string> $contactIds */
    public function redactCustomer(string $customerId, ?string $customerNumber, array $contactIds = []): int
    {
        return $this->redact(AuditEntityType::CUSTOMER, $customerId, $customerNumber, $contactIds);
    }
}
