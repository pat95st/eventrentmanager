<?php

declare(strict_types=1);

namespace App\Application\Costing;

use App\Application\Subrental\RentalCostLine;
use App\Domain\Category\CategoryRepositoryInterface;
use App\Domain\Costing\CalendarDays;
use App\Domain\Costing\WearCost;
use App\Domain\Depreciation\DepreciationRepositoryInterface;
use App\Domain\Depreciation\UsefulLifeResolver;
use App\Domain\Rental\Rental;
use DateTimeImmutable;

/**
 * Wear of the own equipment of an event (migration 203, see WearCost):
 * per issued unit the calendar days from issue to return (not returned yet:
 * until the end of the event or today, whichever is later). Before anything
 * is issued the planned articles minus the quantity rented from suppliers
 * over the period from pickup to return count as a planned value.
 */
final class WearCostSource implements RentalCostSourceInterface
{
    private ?UsefulLifeResolver $usefulLives = null;

    public function __construct(
        private readonly WearDataReadModelInterface $data,
        private readonly DepreciationRepositoryInterface $depreciation,
        private readonly CategoryRepositoryInterface $categories,
        private readonly ?DateTimeImmutable $today = null,
    ) {
    }

    public function costsFor(Rental $rental): array
    {
        $units = $this->data->issuedUnits($rental->id);
        if ($units !== []) {
            return [$this->actual($rental, $units)];
        }

        return $this->planned($rental);
    }

    /** @param list<array{price: ?float, categoryId: ?string, issuedAt: DateTimeImmutable, returnedAt: ?DateTimeImmutable}> $units */
    private function actual(Rental $rental, array $units): RentalCostLine
    {
        $today = ($this->today ?? new DateTimeImmutable())->setTime(0, 0);
        $openEnd = max($rental->endDate->setTime(0, 0), $today);
        $amount = 0.0;
        $pieceDays = 0;
        $missing = 0;
        foreach ($units as $unit) {
            $days = CalendarDays::between($unit['issuedAt'], $unit['returnedAt'] ?? $openEnd);
            $pieceDays += $days;
            if ($unit['price'] === null || $unit['price'] <= 0) {
                $missing++;

                continue;
            }
            $amount += WearCost::amount($unit['price'], $this->usefulLife($unit['categoryId']), $days);
        }

        return new RentalCostLine(
            kind: RentalCostLine::KIND_WEAR,
            label: 'Abnutzung · ' . count($units) . ' ' . (count($units) === 1 ? 'Gerät' : 'Geräte') . ', ' . $pieceDays . ' Gerätetage',
            amount: round($amount, 2),
            planned: false,
            hint: self::missingHint($missing),
        );
    }

    /** @return RentalCostLine[] */
    private function planned(Rental $rental): array
    {
        $days = CalendarDays::between($rental->pickupAt ?? $rental->startDate, $rental->returnAt ?? $rental->endDate);
        $amount = 0.0;
        $pieces = 0;
        $missing = 0;
        foreach ($this->data->plannedArticles($rental->id) as $article) {
            $quantity = max(0, $article['quantity'] - $article['subrented']);
            if ($quantity === 0) {
                continue;
            }
            $pieces += $quantity;
            if ($article['price'] === null || $article['price'] <= 0) {
                $missing += $quantity;

                continue;
            }
            $amount += WearCost::amount($article['price'], $this->usefulLife($article['categoryId']), $days) * $quantity;
        }
        if ($pieces === 0) {
            return [];
        }

        return [new RentalCostLine(
            kind: RentalCostLine::KIND_WEAR,
            label: 'Abnutzung · ' . $pieces . ' ' . ($pieces === 1 ? 'Gerät' : 'Geräte') . ' × ' . $days . ' ' . ($days === 1 ? 'Tag' : 'Tage'),
            amount: round($amount, 2),
            planned: true,
            hint: self::missingHint($missing),
        )];
    }

    private function usefulLife(?string $categoryId): int
    {
        if ($this->usefulLives === null) {
            $parents = [];
            foreach ($this->categories->findAll() as $category) {
                $parents[$category->id] = $category->parentId;
            }
            $this->usefulLives = new UsefulLifeResolver($parents, $this->depreciation->categoryUsefulLives(), $this->depreciation->getSettings()->defaultUsefulLifeYears);
        }

        return $this->usefulLives->forCategory($categoryId);
    }

    private static function missingHint(int $missing): ?string
    {
        return $missing > 0 ? 'Einkaufspreis fehlt bei ' . $missing . ' ' . ($missing === 1 ? 'Gerät' : 'Geräten') : null;
    }
}
