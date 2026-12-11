<?php

declare(strict_types=1);

namespace App\Domain\OrderConfirmation;

/**
 * Sale position (one-off price) of an order confirmation (Migration 205),
 * copied from the offer (see OfferSaleItem). Not editable in the order
 * confirmation form; kept on update.
 */
final class OrderConfirmationSaleItem
{
    public function __construct(
        public readonly string $id,
        public readonly string $orderConfirmationId,
        public readonly string $articleId,
        public readonly ?string $inventoryNumberId,
        public int $quantity,
        public string $unitPrice,
        public ?string $lineNote,
        public int $sortOrder = 0,
    ) {
    }

    public function lineTotal(): float
    {
        return ((float) $this->unitPrice) * $this->quantity;
    }
}
