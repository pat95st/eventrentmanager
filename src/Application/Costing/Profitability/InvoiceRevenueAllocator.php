<?php

declare(strict_types=1);

namespace App\Application\Costing\Profitability;

use App\Domain\Pricing\DocumentTotals;

/**
 * Splits the rental revenue of one invoice onto its articles: each rental
 * position keeps its share, while a flat rate, the accessory flat rate and
 * the discount are spread proportionally (as DocumentTotals applies them to
 * the rental subtotal). Issued corrections change all positions in
 * proportion to the invoice net total. Bundle positions are split onto
 * their components, weighted by quantity and day price.
 */
final class InvoiceRevenueAllocator
{
    /**
     * @param array{lines: list<array{articleId: string, quantity: int, amount: float}>, flatRateAmount: ?float, accessoryPercent: ?string, discountType: ?string, discountValue: ?string, freeTextTotal: float, otherTotal: float, correctionTotal: float} $invoice
     * @param array<string, array{dailyPrice: ?float, purchasePrice: ?float, isBundle: bool}> $articles
     * @param array<string, array<string, int>> $bundleComponents
     *
     * @return array<string, array{amount: float, quantity: int}> article id => revenue
     */
    public static function articleAmounts(array $invoice, array $articles, array $bundleComponents): array
    {
        $rentalSum = 0.0;
        foreach ($invoice['lines'] as $line) {
            $rentalSum += $line['amount'];
        }
        if ($rentalSum <= 0.0) {
            return [];
        }

        $base = $invoice['flatRateAmount'] ?? $rentalSum;
        $totals = DocumentTotals::calculate(
            rentalNetTotal: $base,
            accessoryFlatRateEnabled: $invoice['accessoryPercent'] !== null,
            accessoryFlatRatePercent: $invoice['accessoryPercent'],
            discountType: $invoice['discountType'],
            discountValue: $invoice['discountValue'],
            laborTimeTotal: $invoice['otherTotal'],
            isSmallBusiness: true,
            vatRatePercent: '0',
            freeTextTotal: $invoice['freeTextTotal'],
        );
        $accessoryBase = $base + $invoice['freeTextTotal'];
        $factor = $accessoryBase > 0 ? $totals->subtotalAfterDiscount / $accessoryBase * ($base / $rentalSum) : 0.0;
        if ($totals->netTotal > 0) {
            $factor *= max(0.0, ($totals->netTotal + $invoice['correctionTotal']) / $totals->netTotal);
        }

        $result = [];
        foreach ($invoice['lines'] as $line) {
            $amount = $line['amount'] * $factor;
            $components = ($articles[$line['articleId']]['isBundle'] ?? false) ? ($bundleComponents[$line['articleId']] ?? []) : [];
            if ($components === []) {
                self::add($result, $line['articleId'], $amount, $line['quantity']);
                continue;
            }
            $weights = [];
            foreach ($components as $componentId => $quantity) {
                $price = $articles[$componentId]['dailyPrice'] ?? null;
                $price = $price !== null && $price > 0 ? $price : ($articles[$componentId]['purchasePrice'] ?? null);
                $weights[$componentId] = $quantity * ($price !== null && $price > 0 ? $price : 1.0);
            }
            $weightSum = array_sum($weights);
            foreach ($components as $componentId => $quantity) {
                self::add($result, (string) $componentId, $amount * $weights[$componentId] / $weightSum, $line['quantity'] * $quantity);
            }
        }

        return $result;
    }

    /** @param array<string, array{amount: float, quantity: int}> $result */
    private static function add(array &$result, string $articleId, float $amount, int $quantity): void
    {
        $result[$articleId] ??= ['amount' => 0.0, 'quantity' => 0];
        $result[$articleId]['amount'] += $amount;
        $result[$articleId]['quantity'] += $quantity;
    }
}
