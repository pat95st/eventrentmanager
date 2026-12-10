<?php

declare(strict_types=1);

namespace App\Domain\Subrental;

/**
 * A position of a subrental: either an article (counts towards the
 * availability of the article) or a free text (costs only, e.g.
 * consumables). $unitPrice is the net price per piece, for the whole
 * period ($pricingMode Flat) or per day (Daily).
 */
final class SubrentalItem
{
    public function __construct(
        public readonly string $id,
        public readonly string $subrentalId,
        public int $sortOrder,
        public ?string $articleId,
        public ?string $description,
        public int $quantity,
        public SubrentalPricingMode $pricingMode,
        public string $unitPrice,
        public int $receivedQuantity = 0,
        public int $returnedQuantity = 0,
        public ?string $supplierSerials = null,
    ) {
    }

    public function isArticle(): bool
    {
        return $this->articleId !== null;
    }

    /** Net line total for a subrental of $days days. */
    public function lineTotal(int $days): float
    {
        $factor = $this->pricingMode === SubrentalPricingMode::Daily ? max(1, $days) : 1;

        return round($this->quantity * (float) $this->unitPrice * $factor, 2);
    }

    public function openToReceive(): int
    {
        return max(0, $this->quantity - $this->receivedQuantity);
    }

    /** Quantity received but not yet returned to the supplier. */
    public function openToReturn(): int
    {
        return max(0, $this->receivedQuantity - $this->returnedQuantity);
    }

    public function isFullyReceived(): bool
    {
        return $this->receivedQuantity >= $this->quantity;
    }

    public function isFullyReturned(): bool
    {
        return $this->returnedQuantity >= $this->quantity;
    }
}
