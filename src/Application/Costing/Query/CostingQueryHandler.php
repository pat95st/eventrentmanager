<?php

declare(strict_types=1);

namespace App\Application\Costing\Query;

use App\Application\Costing\ContributionMarginOverview;
use App\Application\Costing\ContributionMarginRow;
use App\Application\Costing\RentalCostInputs;
use App\Application\Costing\TechnicianPlanDays;
use App\Application\Query\QueryHandlerInterface;
use App\Application\Query\QueryInterface;
use App\Application\Subrental\Query\GetRentalCalculation;
use App\Application\Subrental\Query\GetRentalCalculationHandler;
use App\Domain\Costing\CostingSettingsRepositoryInterface;
use App\Domain\Costing\RentalExtraCostRepositoryInterface;
use App\Domain\Costing\UserCostRate;
use App\Domain\Costing\UserCostRateRepositoryInterface;
use App\Domain\Costing\WorkTimeEntryRepositoryInterface;
use App\Domain\Customer\CustomerRepositoryInterface;
use App\Domain\Exception\NotFoundException;
use App\Domain\Receipt\ReceiptRepositoryInterface;
use App\Domain\Rental\Rental;
use App\Domain\Rental\RentalRepositoryInterface;
use App\Domain\Supplier\SupplierRepositoryInterface;
use App\Domain\Technician\RentalTechnicianRepositoryInterface;
use App\Domain\Technician\RentalTechnicianStatus;
use App\Domain\Tour\TourRepositoryInterface;
use App\Domain\User\UserRepositoryInterface;
use DateTimeImmutable;

/** Queries of the internal cost calculation (migration 203). */
final class CostingQueryHandler implements QueryHandlerInterface
{
    public function __construct(
        private readonly CostingSettingsRepositoryInterface $settings,
        private readonly UserCostRateRepositoryInterface $rates,
        private readonly WorkTimeEntryRepositoryInterface $workTimes,
        private readonly RentalExtraCostRepositoryInterface $extraCosts,
        private readonly RentalRepositoryInterface $rentals,
        private readonly RentalTechnicianRepositoryInterface $technicians,
        private readonly UserRepositoryInterface $users,
        private readonly ?CustomerRepositoryInterface $customers = null,
        private readonly ?GetRentalCalculationHandler $calculations = null,
        private readonly ?TourRepositoryInterface $tours = null,
        private readonly ?ReceiptRepositoryInterface $receipts = null,
        private readonly ?SupplierRepositoryInterface $suppliers = null,
    ) {
    }

    public function handle(QueryInterface $query): mixed
    {
        return match (true) {
            $query instanceof GetCostingSettings => $this->settings->get(),
            $query instanceof GetUserCostRate => $this->rates->find($query->userId) ?? new UserCostRate($query->userId),
            $query instanceof GetRentalCostInputs => $this->inputs($query->rentalId),
            $query instanceof GetContributionMarginOverview => $this->overview($query),
            default => throw new \InvalidArgumentException('Unsupported query ' . $query::class),
        };
    }

    private function inputs(string $rentalId): RentalCostInputs
    {
        $rental = $this->rentals->findById($rentalId) ?? throw new NotFoundException('Die Veranstaltung wurde nicht gefunden.');

        $technicianIds = [];
        foreach ($this->technicians->findByRental($rentalId) as $assignment) {
            if ($assignment->status === RentalTechnicianStatus::Confirmed || $assignment->status === RentalTechnicianStatus::Assigned) {
                $technicianIds[] = $assignment->userId;
            }
        }
        $entriesByUser = [];
        foreach ($this->workTimes->findByRental($rentalId) as $entry) {
            $entriesByUser[$entry->userId][] = $entry;
        }
        $planDays = TechnicianPlanDays::forRental(
            $rental,
            $technicianIds,
            $rental->isTour ? ($this->tours?->findStopsByRental($rentalId) ?? []) : [],
            $rental->isTour ? ($this->tours?->findTechniciansByRental($rentalId) ?? []) : [],
        );

        $rows = [];
        foreach (array_values(array_unique(array_merge($technicianIds, array_map('strval', array_keys($entriesByUser))))) as $userId) {
            $rows[] = [
                'userId' => $userId,
                'name' => $this->users->findById($userId)?->displayName() ?? 'Gelöschter Benutzer',
                'isTechnician' => in_array($userId, $technicianIds, true),
                'planDays' => $planDays[$userId] ?? 0,
                'entries' => $entriesByUser[$userId] ?? [],
            ];
        }
        usort($rows, static fn (array $a, array $b) => strcasecmp($a['name'], $b['name']));

        return new RentalCostInputs($rentalId, $rows, $this->extraCosts->findByRental($rentalId), $this->receiptOptions($rental));
    }

    /**
     * Receipts of the twelve months before the event until today (newest
     * first, at most 200) to link to a manually entered extra cost.
     *
     * @return list<array{id: string, label: string}>
     */
    private function receiptOptions(Rental $rental): array
    {
        if ($this->receipts === null) {
            return [];
        }
        $today = new DateTimeImmutable('today');
        $receipts = array_reverse($this->receipts->findByReceiptDateBetween($rental->startDate->modify('-12 months'), max($today, $rental->endDate->modify('+3 months'))));
        $supplierNames = [];
        $options = [];
        foreach (array_slice($receipts, 0, 200) as $receipt) {
            $supplierNames[$receipt->supplierId] ??= $this->suppliers?->findById($receipt->supplierId)?->name ?? '';
            $options[] = [
                'id' => $receipt->id,
                'label' => implode(' · ', array_filter([
                    $receipt->receiptDate->format('d.m.Y'),
                    $supplierNames[$receipt->supplierId],
                    $receipt->receiptNumber,
                    number_format((float) $receipt->amount, 2, ',', '.') . ' €',
                ], static fn (?string $part) => $part !== null && $part !== '')),
            ];
        }

        return $options;
    }

    private function overview(GetContributionMarginOverview $query): ContributionMarginOverview
    {
        if ($this->calculations === null) {
            throw new \LogicException('No calculation handler configured.');
        }
        $from = $query->from->setTime(0, 0);
        $to = $query->to->setTime(0, 0);
        $today = (new DateTimeImmutable())->setTime(0, 0);

        $rentals = array_values(array_filter(
            $this->rentals->findOverlapping($from, $to),
            static fn (Rental $rental) => $rental->startDate->setTime(0, 0) >= $from
                && $rental->startDate->setTime(0, 0) <= $to
                && ($query->customerId === null || $rental->customerId === $query->customerId)
                && (!$query->onlyFinished || $rental->endDate->setTime(0, 0) < $today),
        ));
        usort($rentals, static fn (Rental $a, Rental $b) => [$a->startDate, $a->eventName] <=> [$b->startDate, $b->eventName]);

        $customerNames = [];
        $rows = [];
        foreach ($rentals as $rental) {
            $customerNames[$rental->customerId] ??= $this->customers?->findById($rental->customerId)?->displayName();
            $rows[] = new ContributionMarginRow(
                $rental,
                $customerNames[$rental->customerId],
                $this->calculations->handle(new GetRentalCalculation($rental->id)),
            );
        }

        return new ContributionMarginOverview($from, $to, $rows);
    }
}
