<?php

declare(strict_types=1);

namespace App\Domain\Deposit;

/** How a deposit was paid or refunded. The online methods are only booked by the payment link. */
enum DepositMethod: string
{
    case Cash = 'bar';
    case Transfer = 'ueberweisung';
    case SumUpTerminal = 'sumup_terminal';
    case PayPal = 'paypal';
    case SumUpOnline = 'sumup_online';

    public function label(): string
    {
        return match ($this) {
            self::Cash => 'Bar',
            self::Transfer => 'Überweisung',
            self::SumUpTerminal => 'SumUp-Kartenterminal',
            self::PayPal => 'PayPal (online)',
            self::SumUpOnline => 'SumUp (online)',
        };
    }

    public function isManual(): bool
    {
        return $this === self::Cash || $this === self::Transfer || $this === self::SumUpTerminal;
    }

    /** @return list<self> */
    public static function manualCases(): array
    {
        return [self::Cash, self::Transfer, self::SumUpTerminal];
    }
}
