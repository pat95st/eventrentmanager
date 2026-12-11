<?php

declare(strict_types=1);

namespace App\Application\Costing;

use App\Domain\Costing\CalendarDays;
use App\Domain\Rental\Rental;
use App\Domain\Tour\TourCrewAction;
use App\Domain\Tour\TourCrewResolver;
use App\Domain\Tour\TourStop;
use App\Domain\Tour\TourStopTechnician;

/**
 * Planned working days of the technicians of an event (migration 203): the
 * calendar days from start to end of the event; on a tour only the days of
 * the stops (setup to teardown) at which the technician belongs to the crew
 * after the stop's deviations.
 */
final class TechnicianPlanDays
{
    /**
     * @param string[] $userIds confirmed/assigned technicians
     * @param TourStop[] $stops
     * @param TourStopTechnician[] $deviations
     * @return array<string, int> user id => days
     */
    public static function forRental(Rental $rental, array $userIds, array $stops = [], array $deviations = []): array
    {
        $eventDays = CalendarDays::between($rental->startDate, $rental->endDate);
        $datedStops = array_values(array_filter(
            $stops,
            static fn (TourStop $stop) => $stop->isStop() && $stop->occupiedFrom() !== null,
        ));
        if (!$rental->isTour || $datedStops === []) {
            return array_fill_keys($userIds, $eventDays);
        }

        $tourCrew = array_values(array_filter($userIds, static function (string $userId) use ($deviations): bool {
            foreach ($deviations as $deviation) {
                if ($deviation->userId === $userId && $deviation->action !== TourCrewAction::Remove) {
                    return false; // only part of the tour as replacement/addition at single stops
                }
            }

            return true;
        }));
        $resolver = new TourCrewResolver($tourCrew, $deviations);
        $allowed = array_fill_keys($userIds, true);

        $days = array_fill_keys($userIds, []);
        foreach ($datedStops as $stop) {
            $from = $stop->occupiedFrom();
            $until = $stop->occupiedUntil() ?? $from;
            foreach (array_keys($resolver->crewFor($stop->id)) as $userId) {
                if (!isset($allowed[$userId]) || $from === null) {
                    continue;
                }
                foreach (CalendarDays::list($from, $until) as $day) {
                    $days[$userId][$day] = true;
                }
            }
        }

        return array_map('count', $days);
    }
}
