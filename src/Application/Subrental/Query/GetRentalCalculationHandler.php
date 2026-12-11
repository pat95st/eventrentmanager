<?php

declare(strict_types=1);

namespace App\Application\Subrental\Query;

use App\Application\Costing\RentalCostSourceInterface;
use App\Application\Query\QueryHandlerInterface;
use App\Application\Query\QueryInterface;
use App\Application\Subrental\RentalCalculation;
use App\Application\Subrental\RentalCostLine;
use App\Application\Subrental\RentalRevenueReadModelInterface;
use App\Domain\Rental\RentalRepositoryInterface;
use App\Domain\Subrental\SubrentalRepositoryInterface;
use Throwable;

/**
 * Calculation box of an event (administrators only, see RentalController):
 * revenue minus subrentals and, since migration 203, the costs of the
 * further cost sources (personnel, travel, wear, damages, extra costs) and
 * the purchase price of sold goods.
 */
final class GetRentalCalculationHandler implements QueryHandlerInterface
{
    /** @param iterable<RentalCostSourceInterface> $sources */
    public function __construct(
        private readonly SubrentalRepositoryInterface $subrentals,
        private readonly SubrentalReadModel $readModel,
        private readonly RentalRevenueReadModelInterface $revenue,
        private readonly ?RentalRepositoryInterface $rentals = null,
        private readonly iterable $sources = [],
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
                hint: $entry->hasActualCost() ? 'laut Beleg' : null,
            );
            if ($entry->subrental->directBilling) {
                $directBilled[] = $line;
            } else {
                $costs[] = $line;
            }
        }

        $revenue = $this->revenue->forRental($query->rentalId);
        if ($revenue->goodsCost > 0 || $revenue->goodsWithoutPrice > 0) {
            $costs[] = new RentalCostLine(
                kind: RentalCostLine::KIND_GOODS,
                label: 'Wareneinsatz verkaufter Artikel',
                amount: round($revenue->goodsCost, 2),
                planned: false,
                hint: $revenue->goodsWithoutPrice > 0 ? 'Einkaufspreis fehlt bei ' . $revenue->goodsWithoutPrice . ' Position(en)' : 'laut Einkaufspreis',
            );
        }

        $rental = $this->rentals?->findById($query->rentalId);
        if ($rental !== null) {
            foreach ($this->sources as $source) {
                try {
                    array_push($costs, ...$source->costsFor($rental));
                } catch (Throwable $e) {
                    error_log('[Materialverleih] Kosten der Veranstaltung konnten nicht ermittelt werden (' . $source::class . '): ' . $e->getMessage());
                }
            }
        }

        return new RentalCalculation($revenue, $costs, $directBilled);
    }
}
