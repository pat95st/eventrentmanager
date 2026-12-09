<?php

declare(strict_types=1);

namespace App\Application\Deposit;

/** Where the required deposit amount comes from (precedence top to bottom). */
enum DepositSource: string
{
    case Disabled = 'disabled';
    case Manual = 'manual';
    case Customer = 'customer';
    case CustomerType = 'customer_type';
    case Articles = 'articles';
    case NotRequired = 'not_required';

    public function label(): string
    {
        return match ($this) {
            self::Disabled => 'Kautionen sind abgeschaltet',
            self::Manual => 'Manuell festgelegt',
            self::Customer => 'Einstellung des Kunden',
            self::CustomerType => 'Pauschale der Kundenart',
            self::Articles => 'Summe der Artikel-Kautionen',
            self::NotRequired => 'Für diese Kundenart nicht erforderlich',
        };
    }
}
