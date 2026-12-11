<?php

declare(strict_types=1);

namespace App\Domain\Costing;

/** Column of the contribution margin a manually entered cost belongs to (migration 203). */
enum ExtraCostCategory: string
{
    case Personnel = 'personnel';
    case Travel = 'travel';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Personnel => 'Personal (extern)',
            self::Travel => 'Fahrt',
            self::Other => 'Sonstiges',
        };
    }
}
