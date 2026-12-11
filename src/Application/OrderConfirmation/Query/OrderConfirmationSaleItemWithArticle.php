<?php

declare(strict_types=1);

namespace App\Application\OrderConfirmation\Query;

use App\Domain\Article\Article;
use App\Domain\Article\ArticleDisplayName;
use App\Domain\InventoryNumber\InventoryNumber;
use App\Domain\Manufacturer\Manufacturer;
use App\Domain\OrderConfirmation\OrderConfirmationSaleItem;

final class OrderConfirmationSaleItemWithArticle
{
    public function __construct(
        public readonly OrderConfirmationSaleItem $item,
        public readonly Article $article,
        public readonly ?InventoryNumber $inventoryNumber,
        public readonly ?Manufacturer $manufacturer = null,
    ) {
    }

    public function lineTotal(): float
    {
        return $this->item->lineTotal();
    }

    public function displayName(): string
    {
        return ArticleDisplayName::of($this->article, $this->manufacturer);
    }
}
