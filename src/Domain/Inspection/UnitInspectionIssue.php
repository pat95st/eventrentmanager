<?php

declare(strict_types=1);

namespace App\Domain\Inspection;

/** Why a unit has no valid inspection for a rental. */
enum UnitInspectionIssue: string
{
    case Failed = 'failed';
    case Missing = 'missing';
    case Expired = 'expired';
    case ExpiresDuring = 'expires_during';

    public function label(): string
    {
        return match ($this) {
            self::Failed => 'nicht bestanden',
            self::Missing => 'noch nicht geprüft',
            self::Expired => 'abgelaufen',
            self::ExpiresDuring => 'läuft während der Vermietung ab',
        };
    }
}
