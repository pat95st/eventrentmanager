<?php

declare(strict_types=1);

namespace App\Domain\RoutineMaintenance;

use DateTimeImmutable;

/** An RMA that was created automatically by a routine maintenance rule. */
final class MaintenanceRmaLink
{
    public function __construct(
        public readonly string $rmaId,
        public readonly string $inventoryNumberId,
        public readonly string $templateId,
        public readonly string $triggerSummary,
        public ?DateTimeImmutable $completedAt,
        public readonly DateTimeImmutable $createdAt,
    ) {
    }
}
