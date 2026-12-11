<?php

declare(strict_types=1);

namespace App\Domain\RoutineMaintenance;

/**
 * Thresholds of a routine maintenance rule: operating hours, number of
 * rentals and months. Every threshold is optional; the first one reached
 * makes the maintenance due.
 */
final class Thresholds
{
    public function __construct(
        public readonly ?float $hours,
        public readonly ?int $rentals,
        public readonly ?int $months,
    ) {
    }

    public function isEmpty(): bool
    {
        return $this->hours === null && $this->rentals === null && $this->months === null;
    }

    /** Article specific values override the template values one by one. */
    public function overriddenBy(self $override): self
    {
        return new self($override->hours ?? $this->hours, $override->rentals ?? $this->rentals, $override->months ?? $this->months);
    }

    /**
     * Thresholds for a unit without hour meter: the hours threshold is
     * dropped, the fallback (rentals/months) applies in addition — the
     * lower value wins where both are set.
     */
    public function withoutHours(?int $fallbackRentals, ?int $fallbackMonths): self
    {
        $min = static fn (?int $a, ?int $b): ?int => $a === null ? $b : ($b === null ? $a : min($a, $b));

        return new self(null, $min($this->rentals, $fallbackRentals), $min($this->months, $fallbackMonths));
    }

    public function describe(): string
    {
        $parts = [];
        if ($this->hours !== null) {
            $parts[] = self::formatHours($this->hours) . ' h';
        }
        if ($this->rentals !== null) {
            $parts[] = $this->rentals . ' ' . ($this->rentals === 1 ? 'Vermietung' : 'Vermietungen');
        }
        if ($this->months !== null) {
            $parts[] = self::formatMonths($this->months);
        }

        return $parts === [] ? 'ohne Auslöser' : implode(' oder ', $parts);
    }

    public static function formatHours(float $hours): string
    {
        return number_format($hours, fmod($hours, 1.0) === 0.0 ? 0 : 1, ',', '.');
    }

    public static function formatMonths(int $months): string
    {
        if ($months % 12 === 0) {
            $years = intdiv($months, 12);

            return $years . ' ' . ($years === 1 ? 'Jahr' : 'Jahre');
        }

        return $months . ' ' . ($months === 1 ? 'Monat' : 'Monate');
    }
}
