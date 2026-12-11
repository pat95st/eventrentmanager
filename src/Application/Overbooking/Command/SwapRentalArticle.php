<?php

declare(strict_types=1);

namespace App\Application\Overbooking\Command;

use App\Application\Command\CommandInterface;

/**
 * Moves pieces of a planned article of an event to one of its alternatives
 * (migration 111), e.g. to resolve an overbooking.
 */
final class SwapRentalArticle implements CommandInterface
{
    public function __construct(
        public readonly string $rentalId,
        public readonly string $articleId,
        public readonly string $alternativeId,
        public readonly string $quantity,
    ) {
    }
}
