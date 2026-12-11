<?php

declare(strict_types=1);

namespace App\Domain\Costing;

/**
 * Personnel costs of an event (migration 203). A technician with recorded
 * work time costs the sum of the entries (quantity × rate saved with the
 * entry, or the current rate if none was saved). Without entries the planned
 * value applies: planned days × daily rate (or hourly rate × standard hours
 * per day). Entries of users who are no longer technicians of the event
 * still count.
 */
final class PersonnelCostCalculator
{
    /**
     * @param array<string, string> $technicians user id => name of the confirmed/assigned technicians
     * @param array<string, int> $planDays user id => planned days
     * @param WorkTimeEntry[] $entries
     * @param array<string, CostRates> $rates user id => effective rates (for every user above)
     * @param array<string, string> $names user id => name for users with entries who are no technicians (anymore)
     * @return list<PersonnelCost>
     */
    public static function calculate(array $technicians, array $planDays, array $entries, array $rates, array $names = []): array
    {
        $byUser = [];
        foreach ($entries as $entry) {
            $byUser[$entry->userId][] = $entry;
        }

        $result = [];
        $userIds = array_values(array_unique(array_merge(array_keys($technicians), array_keys($byUser))));
        foreach ($userIds as $userId) {
            $name = $technicians[$userId] ?? $names[$userId] ?? 'Unbekannter Benutzer';
            $userRates = $rates[$userId] ?? null;
            if (isset($byUser[$userId])) {
                $result[] = self::actual($userId, $name, $byUser[$userId], $userRates);

                continue;
            }
            $days = max(0, $planDays[$userId] ?? 0);
            $dailyRate = $userRates?->perUnit(WorkTimeUnit::Day);
            $result[] = new PersonnelCost(
                $userId,
                $name,
                $dailyRate !== null ? round($days * $dailyRate, 2) : 0.0,
                true,
                $days . ' ' . WorkTimeUnit::Day->label((float) $days),
                $dailyRate === null ? 'kein Kostensatz hinterlegt' : ($userRates?->isDefault ? 'Standardsatz' : null),
            );
        }

        return $result;
    }

    /** @param WorkTimeEntry[] $entries */
    private static function actual(string $userId, string $name, array $entries, ?CostRates $rates): PersonnelCost
    {
        $amount = 0.0;
        $quantities = [];
        $missingRate = false;
        $usesDefault = false;
        foreach ($entries as $entry) {
            $quantity = (float) $entry->quantity;
            $rate = $entry->rate !== null ? (float) $entry->rate : $rates?->perUnit($entry->unit);
            if ($rate === null) {
                $missingRate = true;
                $rate = 0.0;
            } elseif ($entry->rate === null && ($rates?->isDefault ?? false)) {
                $usesDefault = true;
            }
            $amount += round($quantity * $rate, 2);
            $quantities[$entry->unit->value] = ($quantities[$entry->unit->value] ?? 0.0) + $quantity;
        }
        $parts = [];
        foreach ([WorkTimeUnit::Day, WorkTimeUnit::Hour] as $unit) {
            if (isset($quantities[$unit->value])) {
                $parts[] = self::number($quantities[$unit->value]) . ' ' . $unit->label($quantities[$unit->value]);
            }
        }

        return new PersonnelCost(
            $userId,
            $name,
            round($amount, 2),
            false,
            implode(' + ', $parts),
            $missingRate ? 'kein Kostensatz hinterlegt' : ($usesDefault ? 'Standardsatz' : null),
        );
    }

    private static function number(float $value): string
    {
        return rtrim(rtrim(number_format($value, 2, ',', ''), '0'), ',');
    }
}
