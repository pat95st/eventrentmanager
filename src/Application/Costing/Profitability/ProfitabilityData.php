<?php

declare(strict_types=1);

namespace App\Application\Costing\Profitability;

/**
 * Raw data of the article profitability report, loaded by
 * ProfitabilityDataReadModelInterface. All dates are 'Y-m-d' strings, all
 * amounts net in euros. The calculation lives in
 * ArticleProfitabilityCalculator.
 */
final class ProfitabilityData
{
    /**
     * @param array<string, array{name: string, category: ?string, purchasePrice: ?float, dailyPrice: ?float, active: bool, isBundle: bool}> $articles
     * @param array<string, array{articleId: string, number: string, purchasePrice: ?float, acquiredOn: string, retiredOn: ?string, soldOn: ?string, saleProceeds: float}> $units
     * @param array<string, array<string, int>> $bundleComponents bundle article id => component article id => quantity
     * @param list<array{id: string, date: string, rentalId: ?string, lines: list<array{articleId: string, quantity: int, amount: float}>, flatRateAmount: ?float, accessoryPercent: ?string, discountType: ?string, discountValue: ?string, freeTextTotal: float, otherTotal: float, correctionTotal: float}> $invoices
     *        otherTotal = labor, sale positions, shipping and travel costs (not part of the rental subtotal)
     * @param array<string, array{start: string, end: string, issued: list<array{unitId: string, articleId: string, from: string, until: ?string}>, planned: array<string, int>, subrented: array<string, int>}> $rentals
     * @param list<array{unitId: string, from: string, until: ?string}> $rmaPeriods
     * @param list<array{unitId: string, gross: float}> $rmaReceipts receipt amount (gross) per RMA, split if one receipt belongs to several RMAs
     * @param list<array{unitId: string, hours: float}> $ownRepairHours
     * @param list<array{articleId: string, unitId: ?string, amount: float}> $damages kulanz/internal damages without RMA
     * @param list<array{articleId: string, from: string, cost: float}> $subrentalCosts
     */
    public function __construct(
        public readonly array $articles = [],
        public readonly array $units = [],
        public readonly array $bundleComponents = [],
        public readonly array $invoices = [],
        public readonly array $rentals = [],
        public readonly array $rmaPeriods = [],
        public readonly array $rmaReceipts = [],
        public readonly array $ownRepairHours = [],
        public readonly array $damages = [],
        public readonly array $subrentalCosts = [],
        public readonly bool $smallBusiness = false,
    ) {
    }
}
