<?php

declare(strict_types=1);

namespace App\Domain\RoutineMaintenance;

/** What happens at issue when a routine maintenance of a unit is due. */
enum DuePolicy: string
{
    case Allow = 'allow';
    case Warn = 'warn';
    case Block = 'block';

    public function label(): string
    {
        return match ($this) {
            self::Allow => 'Ausgabe erlauben',
            self::Warn => 'Warnung mit Bestätigung',
            self::Block => 'Ausgabe sperren',
        };
    }

    /** @return DuePolicy[] */
    public static function all(): array
    {
        return [self::Allow, self::Warn, self::Block];
    }
}
