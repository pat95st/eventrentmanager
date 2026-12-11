<?php

declare(strict_types=1);

namespace App\Domain\InventoryCount;

/** Category of a unit (or unknown code) in the target/actual reconciliation. */
enum InventoryCountItemCategory: string
{
    // Scanned in its home warehouse.
    case Found = 'gefunden';
    // Home warehouse = this warehouse, available, but not scanned.
    case Missing = 'fehlend';
    // Scanned here, but its home warehouse is another one.
    case WrongLocation = 'falscher_ort';
    // Scanned here, but has no home warehouse yet.
    case NoWarehouse = 'ohne_lager';
    // Home warehouse = this warehouse, not scanned, but issued to an event or in repair.
    case ExpectedAbsent = 'erwartet_abwesend';
    // Scanned although it is issued, in repair or sold (booking missing?).
    case Inconsistent = 'unstimmigkeit';
    // Scanned although it is retired: suggest reinstating it.
    case Reappeared = 'wieder_aufgetaucht';
    // Code that matches no unit.
    case Unknown = 'unbekannt';

    public function label(): string
    {
        return match ($this) {
            self::Found => 'Gefunden',
            self::Missing => 'Fehlend',
            self::WrongLocation => 'Falscher Ort',
            self::NoWarehouse => 'Ohne Soll-Lager',
            self::ExpectedAbsent => 'Erwartet abwesend',
            self::Inconsistent => 'Unstimmigkeit',
            self::Reappeared => 'Wieder aufgetaucht',
            self::Unknown => 'Unbekannte Codes',
        };
    }

    /** @return InventoryCountItemCategory[] display order in the reconciliation */
    public static function ordered(): array
    {
        return [self::Missing, self::WrongLocation, self::NoWarehouse, self::Reappeared, self::Inconsistent, self::Unknown, self::ExpectedAbsent, self::Found];
    }
}
