<?php

declare(strict_types=1);

namespace App\Application\Damage;

use App\Domain\Article\ArticleRepositoryInterface;
use App\Domain\Damage\ReplacementValueRepositoryInterface;
use App\Domain\InventoryNumber\InventoryNumberRepositoryInterface;

/**
 * Suggested amount for a lost or totally damaged unit: the replacement value
 * of the article, otherwise the purchase price of the unit, otherwise the
 * purchase price of the article.
 */
final class TotalLossValue
{
    public function __construct(
        private readonly InventoryNumberRepositoryInterface $inventoryNumbers,
        private readonly ArticleRepositoryInterface $articles,
        private readonly ReplacementValueRepositoryInterface $replacementValues,
    ) {
    }

    public function forInventoryNumber(string $inventoryNumberId): ?string
    {
        $unit = $this->inventoryNumbers->findById($inventoryNumberId);
        if ($unit === null) {
            return null;
        }

        $replacement = $this->replacementValues->forArticle($unit->articleId);
        if ($replacement !== null) {
            return $replacement;
        }

        return $unit->effectivePurchasePrice($this->articles->findById($unit->articleId)?->purchasePrice);
    }
}
