<?php

declare(strict_types=1);

namespace App\Domain\Costing;

/**
 * Wear of equipment in the contribution margin (migration 203): the purchase
 * price spread linearly over the useful life, per calendar day in use. This
 * is an economic view: it does not stop after the useful life and does not
 * write off low-value assets at once (unlike the tax depreciation).
 */
final class WearCost
{
    public static function perDay(float $purchasePrice, int $usefulLifeYears): float
    {
        return $purchasePrice > 0 ? $purchasePrice / (max(1, $usefulLifeYears) * 365) : 0.0;
    }

    public static function amount(float $purchasePrice, int $usefulLifeYears, int $days): float
    {
        return self::perDay($purchasePrice, $usefulLifeYears) * max(0, $days);
    }
}
