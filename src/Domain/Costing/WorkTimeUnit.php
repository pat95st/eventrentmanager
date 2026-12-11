<?php

declare(strict_types=1);

namespace App\Domain\Costing;

/** Unit of a work time entry (migration 203). */
enum WorkTimeUnit: string
{
    case Hour = 'hour';
    case Day = 'day';

    public function label(float $quantity): string
    {
        return match ($this) {
            self::Hour => $quantity == 1.0 ? 'Stunde' : 'Stunden',
            self::Day => $quantity == 1.0 ? 'Tag' : 'Tage',
        };
    }

    public function shortLabel(): string
    {
        return match ($this) {
            self::Hour => 'h',
            self::Day => 'T',
        };
    }
}
