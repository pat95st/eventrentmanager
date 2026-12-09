<?php

declare(strict_types=1);

namespace App\Domain\Invoice;

/** Kind of invoice (migration 192). Damage invoices bill damages of an event (see App\Domain\Damage). */
enum InvoiceKind: string
{
    case Standard = 'standard';
    case Damage = 'damage';

    public function label(): string
    {
        return match ($this) {
            self::Standard => 'Rechnung',
            self::Damage => 'Schadensabrechnung',
        };
    }
}
