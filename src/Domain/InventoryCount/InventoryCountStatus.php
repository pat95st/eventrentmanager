<?php

declare(strict_types=1);

namespace App\Domain\InventoryCount;

/** Lifecycle of an inventory count (migration 201): offen -> abgeschlossen | abgebrochen. */
enum InventoryCountStatus: string
{
    case Offen = 'offen';
    case Abgeschlossen = 'abgeschlossen';
    case Abgebrochen = 'abgebrochen';

    public function label(): string
    {
        return match ($this) {
            self::Offen => 'Offen',
            self::Abgeschlossen => 'Abgeschlossen',
            self::Abgebrochen => 'Abgebrochen',
        };
    }
}
