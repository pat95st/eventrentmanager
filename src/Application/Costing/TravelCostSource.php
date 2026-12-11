<?php

declare(strict_types=1);

namespace App\Application\Costing;

use App\Application\Subrental\RentalCostLine;
use App\Application\TravelCost\TourTravelCostCalculator;
use App\Application\TravelCost\TravelCostRate;
use App\Domain\Logbook\LogbookEntry;
use App\Domain\Logbook\LogbookEntryRepositoryInterface;
use App\Domain\Logbook\LogbookFilter;
use App\Domain\Logbook\LogbookStatus;
use App\Domain\PlannedTrip\PlannedTripRepositoryInterface;
use App\Domain\Rental\Rental;
use App\Domain\Vehicle\VehicleCategory;
use App\Domain\Vehicle\VehicleRepositoryInterface;
use App\Domain\Vehicle\VehicleSettingsRepositoryInterface;
use Throwable;

/**
 * Travel costs of an event (migration 203), without the markup billed to
 * customers: the kilometres of the event's trips in the driver's logbook
 * (also those marked "nicht abrechnen", they are driven all the same) × cost
 * per km of the vehicle plus trailer; an unknown vehicle counts with the
 * default for cars. Without logbook trips the planned trips (or the route of
 * a tour) × cost per km of the planned vehicles are a planned value.
 */
final class TravelCostSource implements RentalCostSourceInterface
{
    public function __construct(
        private readonly LogbookEntryRepositoryInterface $logbook,
        private readonly VehicleRepositoryInterface $vehicles,
        private readonly VehicleSettingsRepositoryInterface $vehicleSettings,
        private readonly ?PlannedTripRepositoryInterface $plannedTrips = null,
        private readonly ?TravelCostRate $rate = null,
        private readonly ?TourTravelCostCalculator $tourCalculator = null,
    ) {
    }

    public function costsFor(Rental $rental): array
    {
        $trips = array_values(array_filter(
            $this->logbook->search(new LogbookFilter(rentalId: $rental->id)),
            static fn (LogbookEntry $entry) => !$entry->isDeleted() && $entry->status !== LogbookStatus::Rejected,
        ));

        return $trips !== [] ? [$this->actual($trips)] : $this->planned($rental);
    }

    /** @param LogbookEntry[] $trips */
    private function actual(array $trips): RentalCostLine
    {
        $settings = $this->vehicleSettings->get();
        $amount = 0.0;
        $km = 0;
        $usesDefault = false;
        foreach ($trips as $entry) {
            $vehicle = $entry->vehicleId !== null ? $this->vehicles->findById($entry->vehicleId) : null;
            $trailer = $entry->trailerId !== null ? $this->vehicles->findById($entry->trailerId) : null;
            if ($vehicle === null) {
                $usesDefault = true;
            }
            $cost = (float) ($vehicle?->effectiveCostPerKm($settings) ?? $settings->defaultCostPerKm(VehicleCategory::Auto));
            if ($trailer !== null) {
                $cost += (float) $trailer->effectiveCostPerKm($settings);
            }
            $amount += round($entry->distanceKm * $cost, 2);
            $km += $entry->distanceKm;
        }

        return new RentalCostLine(
            kind: RentalCostLine::KIND_TRAVEL,
            label: 'Fahrten laut Fahrtenbuch · ' . count($trips) . ' ' . (count($trips) === 1 ? 'Fahrt' : 'Fahrten') . ', ' . number_format($km, 0, ',', '.') . ' km',
            amount: round($amount, 2),
            planned: false,
            href: '/fahrtenbuch?veranstaltung=' . rawurlencode($trips[0]->rentalId ?? ''),
            hint: $usesDefault ? 'teilweise Standardsatz' : null,
        );
    }

    /** @return RentalCostLine[] */
    private function planned(Rental $rental): array
    {
        $km = 0;
        $costPerKm = 0.0;
        $hasVehicles = false;
        try {
            if ($rental->isTour) {
                if ($this->tourCalculator === null) {
                    return [];
                }
                $proposal = $this->tourCalculator->forRental($rental->id);
                $km = $proposal->totalKilometers();
                $costPerKm = (float) $proposal->costPerKm;
                $hasVehicles = $proposal->vehicles !== [];
            } else {
                foreach ($this->plannedTrips?->findByRental($rental->id) ?? [] as $trip) {
                    $km += $trip->kilometers() ?? 0;
                }
                $rate = $this->rate?->forRental($rental->id);
                $costPerKm = (float) ($rate['costPerKm'] ?? 0);
                $hasVehicles = ($rate['vehicles'] ?? []) !== [];
            }
        } catch (Throwable $e) {
            error_log('[Materialverleih] Geplante Fahrtkosten konnten nicht ermittelt werden: ' . $e->getMessage());

            return [];
        }
        if ($km <= 0) {
            return [];
        }
        if (!$hasVehicles) {
            $costPerKm = (float) $this->vehicleSettings->get()->defaultCostPerKm(VehicleCategory::Auto);
        }

        return [new RentalCostLine(
            kind: RentalCostLine::KIND_TRAVEL,
            label: ($rental->isTour ? 'Fahrten laut Tour' : 'Geplante Fahrten') . ' · ' . number_format($km, 0, ',', '.') . ' km',
            amount: round($km * $costPerKm, 2),
            planned: true,
            hint: $hasVehicles ? null : 'kein Fahrzeug geplant – Standardsatz Auto',
        )];
    }
}
