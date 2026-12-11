<?php

declare(strict_types=1);

namespace App\Domain\RoutineMaintenance;

/** Where a counter reading was recorded. */
enum ReadingSource: string
{
    case Return = 'return';
    case Manual = 'manual';
    case Rma = 'rma';

    public function label(): string
    {
        return match ($this) {
            self::Return => 'Rückgabe',
            self::Manual => 'Manuell',
            self::Rma => 'Wartung abgeschlossen',
        };
    }
}
