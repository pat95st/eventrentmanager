<?php

declare(strict_types=1);

namespace App\Application\Overbooking;

use DateTimeImmutable;

/**
 * Day based stock check for many events at once (overbooking overview).
 * Same rule as App\Application\Subrental\RentalShortageService: per planned
 * article of an event, own stock plus foreign material minus what the
 * other events plan decides on every day of the occupied period; the
 * tightest day counts. Works purely on the data handed in, so the overview
 * needs a fixed number of queries instead of several per article.
 */
final class OverbookingCalculator
{
    /** @var array<string, array{from: DateTimeImmutable, until: DateTimeImmutable}> */
    private array $periods = [];
    /** @var array<string, array<string, int>> rental id => (article id => planned quantity) */
    private array $planned = [];
    /** @var array<string, array<string, array<string, int>>> article id => (Y-m-d => (rental id => quantity)) */
    private array $usage = [];

    /**
     * @param array<string, int> $own article id => own active stock
     * @param array<string, array<string, int>> $foreign article id => (Y-m-d => foreign quantity)
     */
    public function __construct(private readonly array $own, private readonly array $foreign)
    {
    }

    /** @param array<string, int> $planned article id => planned quantity */
    public function addRental(string $rentalId, DateTimeImmutable $from, DateTimeImmutable $until, array $planned): void
    {
        $from = $from->setTime(0, 0);
        $until = $until->setTime(0, 0);
        $this->periods[$rentalId] = ['from' => $from, 'until' => $until];
        $this->planned[$rentalId] = array_filter($planned, static fn (int $q) => $q > 0);
        foreach ($this->planned[$rentalId] as $articleId => $quantity) {
            for ($day = $from; $day <= $until; $day = $day->modify('+1 day')) {
                $this->usage[$articleId][$day->format('Y-m-d')][$rentalId] = $quantity;
            }
        }
    }

    /** Whether any added event plans the article (its stock data is loaded then). */
    public function hasArticle(string $articleId): bool
    {
        return isset($this->usage[$articleId]) || array_key_exists($articleId, $this->own);
    }

    /** @return array<string, int> article id => planned quantity of the event */
    public function plannedOf(string $rentalId): array
    {
        return $this->planned[$rentalId] ?? [];
    }

    /**
     * Coverage of one planned article of an event on its tightest day.
     *
     * @return array{planned: int, own: int, foreign: int, reservedByOthers: int, available: int, tightestDay: string, competitors: array<string, int>}
     */
    public function coverage(string $rentalId, string $articleId): array
    {
        $period = $this->periods[$rentalId];
        $planned = $this->planned[$rentalId][$articleId] ?? 0;
        $own = $this->own[$articleId] ?? 0;

        $best = null;
        for ($day = $period['from']; $day <= $period['until']; $day = $day->modify('+1 day')) {
            $key = $day->format('Y-m-d');
            $others = $this->usage[$articleId][$key] ?? [];
            unset($others[$rentalId]);
            $foreign = $this->foreign[$articleId][$key] ?? 0;
            $reserved = array_sum($others);
            $free = $own + $foreign - $reserved;
            if ($best === null || $free < $best['free']) {
                $best = ['free' => $free, 'foreign' => $foreign, 'reserved' => $reserved, 'day' => $key, 'others' => $others];
            }
        }
        $best ??= ['free' => $own, 'foreign' => 0, 'reserved' => 0, 'day' => $period['from']->format('Y-m-d'), 'others' => []];

        return [
            'planned' => $planned,
            'own' => $own,
            'foreign' => $best['foreign'],
            'reservedByOthers' => $best['reserved'],
            'available' => max(0, $best['free']),
            'tightestDay' => $best['day'],
            'competitors' => $best['others'],
        ];
    }

    /**
     * Quantity of an article that is still free on every day of the event's
     * occupied period, counting everything planned (this event included).
     */
    public function freeDuring(string $rentalId, string $articleId): int
    {
        $period = $this->periods[$rentalId];
        $own = $this->own[$articleId] ?? 0;
        $min = null;
        for ($day = $period['from']; $day <= $period['until']; $day = $day->modify('+1 day')) {
            $key = $day->format('Y-m-d');
            $free = $own + ($this->foreign[$articleId][$key] ?? 0) - array_sum($this->usage[$articleId][$key] ?? []);
            $min = $min === null ? $free : min($min, $free);
        }

        return max(0, $min ?? $own);
    }
}
