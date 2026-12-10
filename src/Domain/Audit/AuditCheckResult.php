<?php

declare(strict_types=1);

namespace App\Domain\Audit;

use DateTimeImmutable;

/** Result of a hash chain verification (audit_log_checks, migration 195). */
final class AuditCheckResult
{
    public const TRIGGER_MANUAL = 'manual';
    public const TRIGGER_SCHEDULED = 'scheduled';

    public function __construct(
        public readonly string $id,
        public readonly DateTimeImmutable $checkedAt,
        public readonly bool $ok,
        public readonly int $checkedEntries,
        public readonly ?int $brokenSeq,
        public readonly string $message,
        public readonly string $triggerSource,
    ) {
    }
}
