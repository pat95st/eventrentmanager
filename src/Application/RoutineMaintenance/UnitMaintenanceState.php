<?php

declare(strict_types=1);

namespace App\Application\RoutineMaintenance;

use App\Domain\RoutineMaintenance\DuePolicy;
use App\Domain\RoutineMaintenance\HourCounter;
use App\Domain\RoutineMaintenance\MaintenanceProgress;
use App\Domain\RoutineMaintenance\MaintenanceRmaLink;
use App\Domain\RoutineMaintenance\MaintenanceStatus;
use App\Domain\RoutineMaintenance\RoutineMaintenanceAssignment;
use App\Domain\RoutineMaintenance\RoutineMaintenanceTemplate;
use DateTimeImmutable;

/** State of one routine maintenance rule for one unit. */
final class UnitMaintenanceState
{
    public function __construct(
        public readonly string $inventoryNumberId,
        public readonly RoutineMaintenanceTemplate $template,
        public readonly RoutineMaintenanceAssignment $assignment,
        public readonly ?HourCounter $counter, // watched counter (null without hours threshold or without hour meter)
        public readonly MaintenanceProgress $progress,
        public readonly DateTimeImmutable $cycleStart,
        public readonly ?MaintenanceRmaLink $openRma,
        public readonly bool $usesFallback, // unit has no hour meter, the fallback replaces the hours threshold
    ) {
    }

    public function status(): MaintenanceStatus
    {
        return $this->progress->status;
    }

    /** Due (or in maintenance) and the template does not allow the issue without confirmation. */
    public function blocksIssue(): bool
    {
        return $this->status()->isDue() && $this->template->onDue === DuePolicy::Block;
    }

    public function needsConfirmation(): bool
    {
        return $this->status()->isDue() && $this->template->onDue === DuePolicy::Warn;
    }

    public function describe(): string
    {
        $text = $this->template->name . ': ' . $this->status()->label();
        $usage = $this->progress->describe();

        return $usage !== '' ? $text . ' (' . $usage . ')' : $text;
    }
}
