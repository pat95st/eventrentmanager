<?php

declare(strict_types=1);

namespace App\Domain\Deposit;

/** Deposit setting of a customer (migration 194). */
enum CustomerDepositMode: string
{
    case Default = 'default';
    case None = 'none';
    case Fixed = 'fixed';

    public function label(): string
    {
        return match ($this) {
            self::Default => 'Nach Kundenart (Einstellungen)',
            self::None => 'Keine Kaution',
            self::Fixed => 'Fester Betrag',
        };
    }
}
