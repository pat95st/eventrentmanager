<?php

declare(strict_types=1);

namespace App\Application\Rental\Query;

/**
 * Verfügbarkeit eines Artikels über einen Zeitraum (z. B. einen Monat) für
 * den Ampel-Verfügbarkeitskalender auf der Artikel-Detailseite.
 */
final class ArticleAvailability
{
    /**
     * @param array<string, int> $reservedByDay 'Y-m-d' => Summe der an diesem Tag verplanten Menge
     * @param array<string, int> $foreignByDay 'Y-m-d' => subrented (foreign) quantity on that day (migration 199);
     *        $totalInventory stays the own stock (partner pool and API keep using only the own stock)
     */
    public function __construct(
        public readonly int $totalInventory,
        public readonly array $reservedByDay,
        public readonly array $foreignByDay = [],
    ) {
    }

    public function foreignForDay(string $day): int
    {
        return $this->foreignByDay[$day] ?? 0;
    }

    /** Own stock plus foreign quantity on that day. */
    public function capacityForDay(string $day): int
    {
        return $this->totalInventory + $this->foreignForDay($day);
    }

    /** 0 = frei, 1 = teilweise vermietet, 2 = ausgebucht, 3 = keine Inventurnummern vorhanden. */
    public function statusForDay(string $day): int
    {
        $capacity = $this->capacityForDay($day);
        if ($capacity === 0) {
            return 3;
        }

        $reserved = $this->reservedByDay[$day] ?? 0;

        if ($reserved <= 0) {
            return 0;
        }

        return $reserved >= $capacity ? 2 : 1;
    }
}
