<?php

declare(strict_types=1);

namespace App\Domain\Inspection;

/** What happens at issue when the inspection of a unit is expired, missing or expires during the rental. */
enum ExpiredPolicy: string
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

    /** @return ExpiredPolicy[] */
    public static function all(): array
    {
        return [self::Allow, self::Warn, self::Block];
    }
}
