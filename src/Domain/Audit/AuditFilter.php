<?php

declare(strict_types=1);

namespace App\Domain\Audit;

use DateTimeImmutable;

/** Filter of the global audit log page and its export. */
final class AuditFilter
{
    public function __construct(
        public readonly ?DateTimeImmutable $from = null,
        public readonly ?DateTimeImmutable $to = null,
        public readonly ?string $userId = null,
        public readonly ?string $entityType = null,
        public readonly ?string $entityId = null,
        public readonly ?string $action = null,
        public readonly ?string $correlationId = null,
    ) {
    }

    public function isEmpty(): bool
    {
        return $this->from === null && $this->to === null && $this->userId === null && $this->entityType === null
            && $this->entityId === null && $this->action === null && $this->correlationId === null;
    }
}
