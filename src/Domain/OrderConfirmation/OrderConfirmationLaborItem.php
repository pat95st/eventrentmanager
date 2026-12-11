<?php

declare(strict_types=1);

namespace App\Domain\OrderConfirmation;

use App\Domain\LaborTime\LaborTimeBillingUnit;

/**
 * Labor time position of an order confirmation (Migration 205), copied from
 * the offer (see OfferLaborItem) so the order confirmation confirms the same
 * total. Not editable in the order confirmation form; kept on update.
 */
final class OrderConfirmationLaborItem
{
    public function __construct(
        public readonly string $id,
        public readonly string $orderConfirmationId,
        public readonly string $laborTimeArticleId,
        public ?string $userId,
        public string $hours,
        public string $unitRatePerHour,
        public LaborTimeBillingUnit $billingUnit = LaborTimeBillingUnit::Hour,
        public int $sortOrder = 0,
    ) {
    }

    public function lineTotal(): float
    {
        return (float) $this->hours * (float) $this->unitRatePerHour;
    }
}
