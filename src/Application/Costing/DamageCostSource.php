<?php

declare(strict_types=1);

namespace App\Application\Costing;

use App\Application\Subrental\RentalCostLine;
use App\Domain\Damage\DamageLiability;
use App\Domain\Damage\DamageRepositoryInterface;
use App\Domain\Damage\DamageStatus;
use App\Domain\Rental\Rental;

/**
 * Damages of an event borne by the company (migration 203): liability
 * "kulanz" or "intern", not discarded, with the final amount (the estimate
 * as planned value while it is missing). Damages the customer is liable for
 * are passed on and neither cost nor revenue.
 */
final class DamageCostSource implements RentalCostSourceInterface
{
    public function __construct(private readonly DamageRepositoryInterface $damages)
    {
    }

    public function costsFor(Rental $rental): array
    {
        $lines = [];
        foreach ($this->damages->findByRental($rental->id) as $damage) {
            if ($damage->liability === DamageLiability::Kunde || $damage->status === DamageStatus::Verworfen) {
                continue;
            }
            $amount = $damage->finalAmount ?? $damage->estimatedAmount;
            if ($amount === null) {
                continue;
            }
            $lines[] = new RentalCostLine(
                kind: RentalCostLine::KIND_DAMAGE,
                label: 'Schaden: ' . $damage->title . ' (' . ($damage->liability === DamageLiability::Kulanz ? 'Kulanz' : 'intern') . ')',
                amount: round((float) $amount, 2),
                planned: $damage->finalAmount === null,
                href: '/schaeden/' . $damage->id,
            );
        }

        return $lines;
    }
}
