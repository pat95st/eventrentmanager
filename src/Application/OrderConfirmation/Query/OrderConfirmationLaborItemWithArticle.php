<?php

declare(strict_types=1);

namespace App\Application\OrderConfirmation\Query;

use App\Domain\LaborTime\LaborTimeArticle;
use App\Domain\OrderConfirmation\OrderConfirmationLaborItem;
use App\Domain\User\User;

final class OrderConfirmationLaborItemWithArticle
{
    public function __construct(
        public readonly OrderConfirmationLaborItem $item,
        public readonly LaborTimeArticle $laborTimeArticle,
        public readonly ?User $user,
    ) {
    }

    public function lineTotal(): float
    {
        return $this->item->lineTotal();
    }
}
