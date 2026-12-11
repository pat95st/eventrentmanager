<?php

declare(strict_types=1);

namespace App\Application\Subrental;

use App\Application\Federation\PartnerMaterialCoverage;
use App\Domain\Subrental\Subrental;
use App\Domain\Subrental\SubrentalItem;
use App\Domain\Subrental\SubrentalRepositoryInterface;
use DateTimeImmutable;

/**
 * Foreign (subrented) quantities of articles (migration 199): active
 * subrentals (ordered, received, returned, completed) count with the
 * ordered quantity of their article positions for every day of their
 * rental period (rent_from to rent_until). Drafts and cancelled
 * subrentals never count.
 *
 * Accepted partner material requests whose items are linked to our
 * articles (migration 201, see PartnerMaterialCoverage) count the same way
 * in foreignByDay*(); they never become covering items for foreign issues.
 */
final class SubrentalCapacity
{
    public function __construct(
        private readonly SubrentalRepositoryInterface $subrentals,
        private readonly ?PartnerMaterialCoverage $partnerCoverage = null,
    ) {
    }

    /**
     * Foreign quantity of the article per day in $from..$until (days without
     * foreign material are missing).
     *
     * @return array<string, int> Y-m-d => quantity
     */
    public function foreignByDay(string $articleId, DateTimeImmutable $from, DateTimeImmutable $until): array
    {
        return $this->foreignByDayForArticles([$articleId], $from, $until)[$articleId] ?? [];
    }

    /**
     * @param string[] $articleIds
     * @return array<string, array<string, int>> article id => (Y-m-d => quantity)
     */
    public function foreignByDayForArticles(array $articleIds, DateTimeImmutable $from, DateTimeImmutable $until): array
    {
        $result = [];
        foreach ($this->activeItems($from, $until) as [$subrental, $item]) {
            if (!in_array($item->articleId, $articleIds, true)) {
                continue;
            }
            $day = max($subrental->rentFrom->setTime(0, 0), $from->setTime(0, 0));
            $end = min($subrental->rentUntil->setTime(0, 0), $until->setTime(0, 0));
            while ($day <= $end) {
                $key = $day->format('Y-m-d');
                $result[$item->articleId][$key] = ($result[$item->articleId][$key] ?? 0) + $item->quantity;
                $day = $day->modify('+1 day');
            }
        }
        foreach ($this->partnerCoverage?->coveredByDayForArticles($articleIds, $from, $until) ?? [] as $articleId => $byDay) {
            foreach ($byDay as $key => $quantity) {
                $result[$articleId][$key] = ($result[$articleId][$key] ?? 0) + $quantity;
            }
        }

        return $result;
    }

    /** Foreign quantity available on EVERY day of $from..$until (minimum over the days). */
    public function foreignForPeriod(string $articleId, DateTimeImmutable $from, DateTimeImmutable $until): int
    {
        $byDay = $this->foreignByDay($articleId, $from, $until);
        $min = null;
        $day = $from->setTime(0, 0);
        $end = $until->setTime(0, 0);
        while ($day <= $end) {
            $value = $byDay[$day->format('Y-m-d')] ?? 0;
            $min = $min === null ? $value : min($min, $value);
            $day = $day->modify('+1 day');
        }

        return $min ?? 0;
    }

    /**
     * Article positions of active subrentals that cover the whole period
     * $from..$until: those linked to $preferredRentalId first, then by
     * start of the rental period. Used to assign foreign issues.
     *
     * @return list<array{0: Subrental, 1: SubrentalItem}>
     */
    public function coveringItems(string $articleId, DateTimeImmutable $from, DateTimeImmutable $until, ?string $preferredRentalId = null): array
    {
        $result = [];
        foreach ($this->activeItems($from, $until) as [$subrental, $item]) {
            if ($item->articleId === $articleId && $subrental->coversPeriod($from, $until)) {
                $result[] = [$subrental, $item];
            }
        }
        usort($result, static function (array $a, array $b) use ($preferredRentalId): int {
            $aPreferred = $preferredRentalId !== null && $a[0]->rentalId === $preferredRentalId ? 0 : 1;
            $bPreferred = $preferredRentalId !== null && $b[0]->rentalId === $preferredRentalId ? 0 : 1;

            return [$aPreferred, $a[0]->rentFrom, $a[1]->sortOrder] <=> [$bPreferred, $b[0]->rentFrom, $b[1]->sortOrder];
        });

        return $result;
    }

    /** @return list<array{0: Subrental, 1: SubrentalItem}> article positions of active subrentals overlapping the period */
    private function activeItems(DateTimeImmutable $from, DateTimeImmutable $until): array
    {
        $subrentals = $this->subrentals->findActiveOverlapping($from, $until);
        if ($subrentals === []) {
            return [];
        }
        $byId = [];
        foreach ($subrentals as $subrental) {
            $byId[$subrental->id] = $subrental;
        }
        $result = [];
        foreach ($this->subrentals->findItemsBySubrentals(array_keys($byId)) as $subrentalId => $items) {
            foreach ($items as $item) {
                if ($item->isArticle() && isset($byId[$subrentalId])) {
                    $result[] = [$byId[$subrentalId], $item];
                }
            }
        }

        return $result;
    }
}
