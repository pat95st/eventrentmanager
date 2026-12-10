<?php

declare(strict_types=1);

namespace App\Application\Subrental\Query;

use App\Application\Query\QueryHandlerInterface;
use App\Application\Query\QueryInterface;
use App\Application\Subrental\SubrentalCosts;
use App\Domain\Article\ArticleRepositoryInterface;
use App\Domain\Category\CategoryRepositoryInterface;
use App\Domain\Subrental\Subrental;
use App\Domain\Subrental\SubrentalRepositoryInterface;

/**
 * Report "frequently subrented articles": active subrentals (ordered,
 * received, returned, completed) whose rental period starts in the chosen
 * period, grouped by article (free text positions by their exact label).
 * Sorted by piece days, most first.
 */
final class GetSubrentalReportHandler implements QueryHandlerInterface
{
    public function __construct(
        private readonly SubrentalRepositoryInterface $subrentals,
        private readonly SubrentalReadModel $readModel,
        private readonly ArticleRepositoryInterface $articles,
        private readonly CategoryRepositoryInterface $categories,
    ) {
    }

    public function handle(QueryInterface $query): SubrentalReport
    {
        assert($query instanceof GetSubrentalReport);

        $from = $query->from->setTime(0, 0);
        $until = $query->until->setTime(0, 0);
        $subrentals = array_values(array_filter(
            $this->subrentals->findActiveOverlapping($from, $until),
            static fn (Subrental $s) => $s->rentFrom >= $from && $s->rentFrom <= $until
                && ($query->supplierId === null || $s->supplierId === $query->supplierId)
        ));

        $categoryIds = null;
        if ($query->categoryId !== null) {
            $categoryIds = [$query->categoryId, ...$this->categories->findDescendantIds($query->categoryId)];
        }

        $itemsBySubrental = $this->subrentals->findItemsBySubrentals(array_map(static fn (Subrental $s) => $s->id, $subrentals));
        /** @var array<string, SubrentalReportRow> $articleRows */
        $articleRows = [];
        /** @var array<string, SubrentalReportRow> $freeTextRows */
        $freeTextRows = [];
        $seen = [];
        $extraOwn = 0.0;
        $extraDirect = 0.0;
        $categoryNames = [];

        foreach ($subrentals as $subrental) {
            $items = $itemsBySubrental[$subrental->id] ?? [];
            $factor = SubrentalCosts::actualFactor($subrental, $items);
            $extra = round((float) $subrental->extraCosts * $factor, 2);
            if ($subrental->directBilling) {
                $extraDirect += $extra;
            } else {
                $extraOwn += $extra;
            }

            foreach ($items as $item) {
                $cost = round($item->lineTotal($subrental->days()) * $factor, 2);
                if ($item->articleId !== null) {
                    $article = $this->articles->findById($item->articleId);
                    if ($categoryIds !== null && ($article === null || !in_array($article->categoryId, $categoryIds, true))) {
                        continue;
                    }
                    if (!isset($articleRows[$item->articleId])) {
                        $categoryName = null;
                        if ($article?->categoryId !== null) {
                            $categoryNames[$article->categoryId] ??= $this->categories->findById($article->categoryId)?->name;
                            $categoryName = $categoryNames[$article->categoryId];
                        }
                        $articleRows[$item->articleId] = new SubrentalReportRow(
                            articleId: $item->articleId,
                            label: $this->readModel->label($item),
                            categoryName: $categoryName,
                            purchasePrice: $article?->purchasePrice !== null ? (float) $article->purchasePrice : null,
                        );
                    }
                    $row = $articleRows[$item->articleId];
                    $key = 'a:' . $item->articleId;
                } else {
                    if ($categoryIds !== null) {
                        continue;
                    }
                    $label = trim((string) $item->description);
                    $freeTextRows[$label] ??= new SubrentalReportRow(null, $label, null);
                    $row = $freeTextRows[$label];
                    $key = 't:' . $label;
                }

                if (!isset($seen[$key][$subrental->id])) {
                    $row->subrentalCount++;
                    $seen[$key][$subrental->id] = true;
                }
                if ($subrental->rentalId !== null && !isset($seen[$key]['rental:' . $subrental->rentalId])) {
                    $row->eventCount++;
                    $seen[$key]['rental:' . $subrental->rentalId] = true;
                }
                $row->quantity += $item->quantity;
                $row->pieceDays += $item->quantity * $subrental->days();
                if ($subrental->directBilling) {
                    $row->directCost += $cost;
                } else {
                    $row->ownCost += $cost;
                }
            }
        }

        $sort = static fn (SubrentalReportRow $a, SubrentalReportRow $b) => [$b->pieceDays, $b->totalCost()] <=> [$a->pieceDays, $a->totalCost()];
        $articleRows = array_values($articleRows);
        usort($articleRows, $sort);
        $freeTextRows = array_values($freeTextRows);
        usort($freeTextRows, $sort);

        return new SubrentalReport(
            from: $from,
            until: $until,
            articleRows: $articleRows,
            freeTextRows: $freeTextRows,
            subrentalCount: count($subrentals),
            extraCostsOwn: $categoryIds === null ? round($extraOwn, 2) : 0.0,
            extraCostsDirect: $categoryIds === null ? round($extraDirect, 2) : 0.0,
        );
    }
}
