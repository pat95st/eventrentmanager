<?php

declare(strict_types=1);

namespace App\Domain\Deposit;

/**
 * Deposit rule of a customer type (private / business): whether a deposit
 * is required, an optional flat amount (otherwise the sum of the article
 * deposits), rounding up to a multiple of an amount and limits. Amounts are
 * strings with two decimals, null = not set.
 */
final class DepositTypeRule
{
    public function __construct(
        public bool $required,
        public ?string $fixedAmount = null,
        public ?string $rounding = null,
        public ?string $minAmount = null,
        public ?string $maxAmount = null,
    ) {
    }

    /** Applies rounding and limits to a calculated amount (cents). */
    public function adjust(int $cents): int
    {
        $step = Money::toCents($this->rounding);
        if ($step !== null && $step > 0 && $cents > 0) {
            $cents = (int) (ceil($cents / $step) * $step);
        }
        $min = Money::toCents($this->minAmount);
        if ($min !== null && $cents < $min) {
            $cents = $min;
        }
        $max = Money::toCents($this->maxAmount);
        if ($max !== null && $max > 0 && $cents > $max) {
            $cents = $max;
        }

        return $cents;
    }
}
