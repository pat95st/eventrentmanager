<?php

declare(strict_types=1);

namespace App\Application\OrderConfirmation\Command;

use App\Application\Command\CommandInterface;
use App\Domain\OrderConfirmation\OrderConfirmationStatus;

final class CreateOrderConfirmationFromOffer implements CommandInterface
{
    public function __construct(
        public readonly string $offerId,
        // Online acceptance (Migration 205) creates the order confirmation directly as confirmed.
        public readonly OrderConfirmationStatus $status = OrderConfirmationStatus::Draft,
    ) {
    }
}
