<?php

declare(strict_types=1);

namespace App\Domain\RoutineMaintenance;

use App\Domain\Rma\RmaKind;
use DateTimeImmutable;

/**
 * Template of a routine maintenance (Settings › Routine-Wartungen), e.g.
 * "Lampenwechsel 750 h" or "Nebelmaschine reinigen nach 50 Vermietungen oder
 * 6 Monaten". Assigned to articles, which may override the thresholds.
 */
final class RoutineMaintenanceTemplate
{
    public function __construct(
        public readonly string $id,
        public string $name,
        public ?string $instructions,
        public Thresholds $thresholds,
        public RmaKind $rmaKind,
        public bool $resetCounter,
        public int $warnPercent,
        public DuePolicy $onDue,
        public bool $isActive,
        public int $sortOrder,
        public readonly DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
    ) {
    }
}
