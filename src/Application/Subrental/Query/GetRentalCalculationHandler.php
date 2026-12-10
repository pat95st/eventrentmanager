<?php

declare(strict_types=1);

namespace App\Application\Subrental\Query;

use App\Application\Query\QueryHandlerInterface;
use App\Application\Query\QueryInterface;
use App\Application\Subrental\RentalCalculation;
use App\Application\Subrental\RentalCostLine;
use App\Application\Subrental\RentalRevenueReadModelInterface;
use App\Domain\Subrental\SubrentalRepositoryInterface;

/** Calculation box of an event (administrators only, see RentalController). */
final class GetRentalCalculationHandler implements QueryHandlerInterface
{
    public function __construct(
        private readonly SubrentalRepositoryInterface $subrentals,
        private readonly SubrentalReadModel $readModel,
        private readonly RentalRevenueReadModelInterface $revenue,
    ) {
    }

    public function handle(QueryInterface $query): RentalCalculation
    {
        assert($query instanceof GetRentalCalculation);

        $costs = [];
        $directBilled = [];
        foreach ($this->readModel->entries($this->subrentals->findByRental($query->rentalId)) as $entry) {
            if (!$entry->subrental->status->isActive()) {
                continue;
            }
            $line = new RentalCostLine(
                kind: RentalCostLine::KIND_SUBRENTAL,
                label: 'Fremdanmietung ' . $entry->subrental->subrentalNumber . ' · ' . $entry->supplierName(),
                amount: $entry->effectiveCost,
                planned: !$entry->hasActualCost(),
                href: '/fremdanmietungen/' . $entry->subrental->id,
            );
            if ($entry->subrental->directBilling) {
                $directBilled[] = $line;
            } else {
                $costs[] = $line;
            }
        }

        return new RentalCalculation($this->revenue->forRental($query->rentalId), $costs, $directBilled);
    }
}
