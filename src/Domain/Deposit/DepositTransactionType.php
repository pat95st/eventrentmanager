<?php

declare(strict_types=1);

namespace App\Domain\Deposit;

/** Kind of a ledger entry; the amount is always positive, the type gives the direction. */
enum DepositTransactionType: string
{
    case Collected = 'collected';
    case Authorized = 'authorized';
    case Refunded = 'refunded';
    case Offset = 'offset';
    case Released = 'released';
    case Reversal = 'reversal';

    public function label(): string
    {
        return match ($this) {
            self::Collected => 'Kassiert',
            self::Authorized => 'Vorautorisiert',
            self::Refunded => 'Erstattet',
            self::Offset => 'Verrechnet',
            self::Released => 'Freigegeben',
            self::Reversal => 'Storno',
        };
    }

    /** +1 = adds to the secured amount, -1 = reduces it (reversal: opposite of the reversed entry). */
    public function sign(): int
    {
        return match ($this) {
            self::Collected, self::Authorized => 1,
            self::Refunded, self::Offset, self::Released, self::Reversal => -1,
        };
    }
}
