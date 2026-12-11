<?php

declare(strict_types=1);

namespace App\Domain\RoutineMaintenance;

use DateTimeImmutable;

/** Usage of a unit in the current maintenance cycle against the thresholds of a rule. */
final class MaintenanceProgress
{
    public function __construct(
        public readonly MaintenanceStatus $status,
        public readonly Thresholds $thresholds,
        public readonly ?float $hoursUsed, // null = no counter reading yet
        public readonly int $rentals,
        public readonly ?DateTimeImmutable $dueDate,
        public readonly float $ratio, // highest share of a threshold (1.0 = reached)
    ) {
    }

    public function withStatus(MaintenanceStatus $status): self
    {
        return new self($status, $this->thresholds, $this->hoursUsed, $this->rentals, $this->dueDate, $this->ratio);
    }

    /** Usage per threshold, e.g. "512 / 500 h · 12 / 50 Vermietungen · fällig am 01.03.2027". */
    public function describe(): string
    {
        $parts = [];
        if ($this->thresholds->hours !== null) {
            $parts[] = ($this->hoursUsed !== null ? Thresholds::formatHours($this->hoursUsed) : '–') . ' / ' . Thresholds::formatHours($this->thresholds->hours) . ' h';
        }
        if ($this->thresholds->rentals !== null) {
            $parts[] = $this->rentals . ' / ' . $this->thresholds->rentals . ' Vermietungen';
        }
        if ($this->dueDate !== null) {
            $parts[] = 'fällig am ' . $this->dueDate->format('d.m.Y');
        }

        return implode(' · ', $parts);
    }

    /** The thresholds that are reached, e.g. "512 h (Grenze 500 h)" — reason of the generated RMA. */
    public function reachedSummary(DateTimeImmutable $today): string
    {
        $parts = [];
        if ($this->thresholds->hours !== null && $this->hoursUsed !== null && $this->hoursUsed >= $this->thresholds->hours) {
            $parts[] = Thresholds::formatHours($this->hoursUsed) . ' h (Grenze ' . Thresholds::formatHours($this->thresholds->hours) . ' h)';
        }
        if ($this->thresholds->rentals !== null && $this->rentals >= $this->thresholds->rentals) {
            $parts[] = $this->rentals . ' Vermietungen (Grenze ' . $this->thresholds->rentals . ')';
        }
        if ($this->dueDate !== null && $today >= $this->dueDate) {
            $parts[] = 'Intervall von ' . Thresholds::formatMonths((int) $this->thresholds->months) . ' abgelaufen am ' . $this->dueDate->format('d.m.Y');
        }

        return implode(', ', $parts);
    }
}
