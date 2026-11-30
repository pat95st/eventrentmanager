<?php

declare(strict_types=1);

namespace App\Domain\Article;

/**
 * Schutzklasse (DIN VDE 0106/0140) eines Artikels. Maintained when inspection
 * types are assigned to the article (migration 190): inspection fields can be
 * restricted to protection classes and have limits per class (e.g. the
 * minimum insulation resistance of the electrical inspection), see
 * App\Domain\Inspection\InspectionField.
 */
enum ProtectionClass: string
{
    case I = 'I';     // Schutzerdung (Schutzleiter vorhanden)
    case II = 'II';    // Schutzisolierung (kein Schutzleiter)
    case III = 'III';   // Schutzkleinspannung (SELV/PELV)

    public function label(): string
    {
        return match ($this) {
            self::I => 'Schutzklasse I (Schutzerdung)',
            self::II => 'Schutzklasse II (schutzisoliert)',
            self::III => 'Schutzklasse III (Schutzkleinspannung)',
        };
    }

    /** @return ProtectionClass[] Alle Werte in fester Anzeigereihenfolge. */
    public static function all(): array
    {
        return [self::I, self::II, self::III];
    }
}
