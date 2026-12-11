<?php

declare(strict_types=1);

namespace App\Application\Costing;

use App\Application\Subrental\RentalCostLine;
use App\Domain\Costing\CostingSettingsRepositoryInterface;
use App\Domain\Costing\CostRates;
use App\Domain\Costing\PersonnelCostCalculator;
use App\Domain\Costing\UserCostRateRepositoryInterface;
use App\Domain\Costing\WorkTimeEntryRepositoryInterface;
use App\Domain\Rental\Rental;
use App\Domain\Technician\RentalTechnicianRepositoryInterface;
use App\Domain\Technician\RentalTechnicianStatus;
use App\Domain\Tour\TourRepositoryInterface;
use App\Domain\User\UserRepositoryInterface;

/** Personnel costs of the event's technicians (see PersonnelCostCalculator, migration 203). */
final class PersonnelCostSource implements RentalCostSourceInterface
{
    public function __construct(
        private readonly RentalTechnicianRepositoryInterface $technicians,
        private readonly WorkTimeEntryRepositoryInterface $workTimes,
        private readonly UserCostRateRepositoryInterface $rates,
        private readonly CostingSettingsRepositoryInterface $settings,
        private readonly UserRepositoryInterface $users,
        private readonly ?TourRepositoryInterface $tours = null,
    ) {
    }

    public function costsFor(Rental $rental): array
    {
        $technicians = [];
        foreach ($this->technicians->findByRental($rental->id) as $assignment) {
            if ($assignment->status === RentalTechnicianStatus::Confirmed || $assignment->status === RentalTechnicianStatus::Assigned) {
                $technicians[$assignment->userId] = $this->name($assignment->userId);
            }
        }
        $entries = $this->workTimes->findByRental($rental->id);
        if ($technicians === [] && $entries === []) {
            return [];
        }

        $planDays = TechnicianPlanDays::forRental(
            $rental,
            array_map('strval', array_keys($technicians)),
            $rental->isTour ? ($this->tours?->findStopsByRental($rental->id) ?? []) : [],
            $rental->isTour ? ($this->tours?->findTechniciansByRental($rental->id) ?? []) : [],
        );

        $settings = $this->settings->get();
        $rates = [];
        $names = [];
        foreach (array_merge(array_keys($technicians), array_map(static fn ($e) => $e->userId, $entries)) as $userId) {
            $userId = (string) $userId;
            $rates[$userId] ??= CostRates::resolve($this->rates->find($userId), $settings);
            $names[$userId] ??= $technicians[$userId] ?? $this->name($userId);
        }

        $lines = [];
        foreach (PersonnelCostCalculator::calculate($technicians, $planDays, $entries, $rates, $names) as $cost) {
            $lines[] = new RentalCostLine(
                kind: RentalCostLine::KIND_PERSONNEL,
                label: 'Personal ' . $cost->name . ' · ' . $cost->quantityLabel,
                amount: $cost->amount,
                planned: $cost->planned,
                hint: $cost->hint,
            );
        }

        return $lines;
    }

    private function name(string $userId): string
    {
        return $this->users->findById($userId)?->displayName() ?? 'Gelöschter Benutzer';
    }
}
