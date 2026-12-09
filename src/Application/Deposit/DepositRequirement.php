<?php

declare(strict_types=1);

namespace App\Application\Deposit;

use App\Domain\Deposit\Money;

final class DepositRequirement
{
    public function __construct(
        public readonly int $cents,
        public readonly DepositSource $source,
        // sum of the article deposits before rounding/limits (for information)
        public readonly int $articleCents = 0,
    ) {
    }

    public function isRequired(): bool
    {
        return $this->cents > 0;
    }

    public function amount(): string
    {
        return Money::fromCents($this->cents);
    }
}
