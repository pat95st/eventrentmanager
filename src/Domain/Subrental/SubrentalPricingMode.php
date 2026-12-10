<?php

declare(strict_types=1);

namespace App\Domain\Subrental;

/** How the net unit price of a subrental position is meant: per piece for the whole period or per piece and day. */
enum SubrentalPricingMode: string
{
    case Flat = 'flat';
    case Daily = 'daily';

    public function label(): string
    {
        return match ($this) {
            self::Flat => 'Pauschal je Stück',
            self::Daily => 'Je Stück und Tag',
        };
    }
}
