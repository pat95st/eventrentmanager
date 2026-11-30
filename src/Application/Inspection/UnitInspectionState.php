<?php

declare(strict_types=1);

namespace App\Application\Inspection;

use App\Domain\Inspection\Inspection;
use App\Domain\Inspection\InspectionGate;
use App\Domain\Inspection\InspectionRelease;
use App\Domain\Inspection\InspectionStatus;
use App\Domain\Inspection\InspectionType;
use App\Domain\Inspection\UnitInspectionIssue;
use DateTimeImmutable;

/** Inspection state of one unit for one assigned inspection type. */
final class UnitInspectionState
{
    public function __construct(
        public readonly string $inventoryNumberId,
        public readonly InspectionType $type,
        public readonly ?int $intervalMonths, // effective: article override or type default
        public readonly ?Inspection $latest,
        public readonly InspectionStatus $status,
        public readonly ?UnitInspectionIssue $issue,
        public readonly string $gate, // InspectionGate::NONE | WARN | BLOCK
        public readonly ?InspectionRelease $activeRelease,
        public readonly bool $confirmed, // warning already confirmed for the rental
    ) {
    }

    public function dueDate(): ?DateTimeImmutable
    {
        return $this->latest?->validUntil();
    }

    public function blocksIssue(): bool
    {
        return $this->gate === InspectionGate::BLOCK && $this->activeRelease === null;
    }

    public function needsConfirmation(): bool
    {
        return $this->gate === InspectionGate::WARN && !$this->confirmed && $this->activeRelease === null;
    }

    /** Problem that is shown at issue (blocked or still to be confirmed). */
    public function isOpenAtIssue(): bool
    {
        return $this->blocksIssue() || $this->needsConfirmation();
    }
}
