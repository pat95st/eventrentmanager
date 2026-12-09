<?php

declare(strict_types=1);

namespace App\Domain\Inspection;

/** Kind of value recorded for an inspection field. */
enum InspectionFieldType: string
{
    case Number = 'number';
    case Boolean = 'boolean';
    case Text = 'text';

    public function label(): string
    {
        return match ($this) {
            self::Number => 'Zahl (mit Einheit und Grenzwerten)',
            self::Boolean => 'Ja/Nein (i. O. / n. i. O.)',
            self::Text => 'Freitext',
        };
    }

    /** @return InspectionFieldType[] */
    public static function all(): array
    {
        return [self::Number, self::Boolean, self::Text];
    }
}
