<?php

declare(strict_types=1);

namespace App\Application\Subrental;

use App\Domain\Article\ArticleDisplayName;
use App\Domain\Article\ArticleRepositoryInterface;
use App\Domain\InventoryNumber\InventoryNumberRepositoryInterface;
use App\Domain\Manufacturer\ManufacturerRepositoryInterface;
use App\Domain\Rental\Rental;
use App\Domain\Rental\RentalItemRepositoryInterface;
use App\Domain\Rental\RentalRepositoryInterface;

/**
 * Checks per planned article of an event whether own stock plus foreign
 * material (subrentals and accepted, linked partner requests, see
 * SubrentalCapacity) covers the planned quantity on every day of the
 * occupied period (incl. pickup and return, Rental::occupiedFrom/Until),
 * taking what other events plan for the same days into account. Planning
 * more than available is allowed (overbooking with a warning) so that the
 * missing quantity can be subrented afterwards.
 */
final class RentalShortageService
{
    public function __construct(
        private readonly RentalRepositoryInterface $rentals,
        private readonly RentalItemRepositoryInterface $rentalItems,
        private readonly InventoryNumberRepositoryInterface $inventoryNumbers,
        private readonly ArticleRepositoryInterface $articles,
        private readonly ManufacturerRepositoryInterface $manufacturers,
        private readonly SubrentalCapacity $capacity,
    ) {
    }

    /** @return ArticleShortage[] one entry per planned article of the event */
    public function forRental(Rental $rental): array
    {
        $result = [];
        foreach ($this->rentalItems->findByRental($rental->id) as $item) {
            $entry = $this->forArticle($rental, $item->articleId, $item->issueQuantity());
            if ($entry !== null) {
                $result[] = $entry;
            }
        }

        return $result;
    }

    /** @return ArticleShortage[] only the articles that are not covered */
    public function shortagesForRental(Rental $rental): array
    {
        return array_values(array_filter($this->forRental($rental), static fn (ArticleShortage $s) => $s->isShort()));
    }

    public function forArticle(Rental $rental, string $articleId, ?int $planned = null): ?ArticleShortage
    {
        $article = $this->articles->findById($articleId);
        if ($article === null || $article->isBundle) {
            return null;
        }
        if ($planned === null) {
            $planned = $this->rentalItems->findByRentalAndArticle($rental->id, $articleId)?->issueQuantity() ?? 0;
        }

        $from = $rental->occupiedFrom();
        $until = $rental->occupiedUntil();
        $own = count($this->inventoryNumbers->findActiveByArticle($articleId));
        $foreignByDay = $this->capacity->foreignByDay($articleId, $from, $until);

        $reservedByDay = [];
        foreach ($this->rentalItems->findByArticle($articleId) as $other) {
            if ($other->rentalId === $rental->id) {
                continue;
            }
            $otherRental = $this->rentals->findById($other->rentalId);
            if ($otherRental === null) {
                continue;
            }
            $day = max($otherRental->occupiedFrom(), $from);
            $end = min($otherRental->occupiedUntil(), $until);
            while ($day <= $end) {
                $key = $day->format('Y-m-d');
                $reservedByDay[$key] = ($reservedByDay[$key] ?? 0) + $other->issueQuantity();
                $day = $day->modify('+1 day');
            }
        }

        // Tightest day decides.
        $available = null;
        $foreignOnTightest = 0;
        $reservedOnTightest = 0;
        $day = $from;
        while ($day <= $until) {
            $key = $day->format('Y-m-d');
            $foreign = $foreignByDay[$key] ?? 0;
            $reserved = $reservedByDay[$key] ?? 0;
            $free = $own + $foreign - $reserved;
            if ($available === null || $free < $available) {
                $available = $free;
                $foreignOnTightest = $foreign;
                $reservedOnTightest = $reserved;
            }
            $day = $day->modify('+1 day');
        }

        $manufacturer = $article->manufacturerId !== null ? $this->manufacturers->findById($article->manufacturerId) : null;

        return new ArticleShortage(
            articleId: $articleId,
            articleName: ArticleDisplayName::of($article, $manufacturer),
            planned: $planned,
            own: $own,
            foreign: $foreignOnTightest,
            reservedByOthers: $reservedOnTightest,
            available: max(0, $available ?? $own),
        );
    }
}
