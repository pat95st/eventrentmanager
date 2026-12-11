<?php

declare(strict_types=1);

namespace Tests\Unit\Application\Costing;

use App\Application\Costing\Profitability\ArticleProfitabilityCalculator;
use App\Application\Costing\Profitability\ArticleProfitabilityReport;
use App\Application\Costing\Profitability\InvoiceRevenueAllocator;
use App\Application\Costing\Profitability\ProfitabilityData;
use App\Application\Costing\Profitability\ProfitabilityDataReadModelInterface;
use App\Application\Costing\Profitability\UnitProfitability;
use App\Application\Costing\Query\ArticleProfitabilityQueryHandler;
use App\Application\Costing\Query\GetArticleProfitability;
use App\Application\Query\QueryBus;
use App\Domain\Costing\CostingSettings;
use Codeception\Test\Unit;
use Tests\Support\Fakes\InMemoryCostingSettingsRepository;
use DateTimeImmutable;

/** Article profitability report (migration 204). */
final class ArticleProfitabilityTest extends Unit
{
    private const ARTICLES = [
        'speaker' => ['name' => 'Box', 'category' => 'Audio', 'purchasePrice' => 1000.0, 'dailyPrice' => 50.0, 'active' => true, 'isBundle' => false],
        'stand' => ['name' => 'Stativ', 'category' => 'Audio', 'purchasePrice' => 100.0, 'dailyPrice' => 10.0, 'active' => true, 'isBundle' => false],
        'set' => ['name' => 'PA-Set', 'category' => null, 'purchasePrice' => null, 'dailyPrice' => null, 'active' => true, 'isBundle' => true],
    ];

    public function testInvoiceRevenueIsSplitWithFlatRateAccessoryDiscountCorrectionAndBundles(): void
    {
        $invoice = self::invoice([['articleId' => 'speaker', 'quantity' => 2, 'amount' => 300.0], ['articleId' => 'stand', 'quantity' => 2, 'amount' => 100.0]]);

        $plain = InvoiceRevenueAllocator::articleAmounts($invoice, self::ARTICLES, []);
        self::assertEqualsWithDelta(300.0, $plain['speaker']['amount'], 0.001);
        self::assertSame(2, $plain['speaker']['quantity']);

        // Flat rate 320 instead of 400, +10 % accessory flat rate, -50 € discount:
        // 320 * 1.1 = 352 - 50 = 302 for the rental positions.
        $priced = InvoiceRevenueAllocator::articleAmounts(
            ['flatRateAmount' => 320.0, 'accessoryPercent' => '10.00', 'discountType' => 'fixed', 'discountValue' => '50.00'] + $invoice,
            self::ARTICLES,
            [],
        );
        self::assertEqualsWithDelta(302.0 * 0.75, $priced['speaker']['amount'], 0.001);
        self::assertEqualsWithDelta(302.0 * 0.25, $priced['stand']['amount'], 0.001);

        // A correction of -100 € on an invoice of 400 € net (plus 100 € labor) lowers every position by 20 %.
        $corrected = InvoiceRevenueAllocator::articleAmounts(['otherTotal' => 100.0, 'correctionTotal' => -100.0] + $invoice, self::ARTICLES, []);
        self::assertEqualsWithDelta(240.0, $corrected['speaker']['amount'], 0.001);

        // Bundle: 1 box (50 €/day) + 2 stands (10 €/day each) → weights 50 : 20.
        $bundle = InvoiceRevenueAllocator::articleAmounts(
            self::invoice([['articleId' => 'set', 'quantity' => 1, 'amount' => 140.0]]),
            self::ARTICLES,
            ['set' => ['speaker' => 1, 'stand' => 2]],
        );
        self::assertEqualsWithDelta(100.0, $bundle['speaker']['amount'], 0.001);
        self::assertEqualsWithDelta(40.0, $bundle['stand']['amount'], 0.001);
        self::assertSame(2, $bundle['stand']['quantity']);
        self::assertArrayNotHasKey('set', $bundle);
    }

    public function testRevenueGoesToIssuedUnitsWithoutSubrentedShareElseToActiveUnits(): void
    {
        $data = new ProfitabilityData(
            articles: self::ARTICLES,
            units: [
                's1' => self::unit('S-1', '2024-01-01'),
                's2' => self::unit('S-2', '2024-01-01'),
                's3' => self::unit('S-3', '2024-01-01', retiredOn: '2025-03-01'),
            ],
            invoices: [
                // 3 boxes invoiced, 1 of them subrented, units s1 and s2 issued → 200 € each.
                self::invoice([['articleId' => 'speaker', 'quantity' => 3, 'amount' => 600.0]], 'i1', '2025-06-10', 'r1'),
                // No issue: split onto the units active on the invoice date (s3 retired before).
                self::invoice([['articleId' => 'speaker', 'quantity' => 1, 'amount' => 100.0]], 'i2', '2025-07-01'),
            ],
            rentals: [
                'r1' => self::rental('2025-06-01', '2025-06-03', [
                    ['unitId' => 's1', 'articleId' => 'speaker', 'from' => '2025-06-01', 'until' => '2025-06-03'],
                    ['unitId' => 's2', 'articleId' => 'speaker', 'from' => '2025-06-01', 'until' => '2025-06-03'],
                ], ['speaker' => 3], ['speaker' => 1]),
            ],
        );

        $report = self::calculate($data);
        $row = $report->find('speaker');
        self::assertNotNull($row);
        $units = self::unitsById($row->units);
        self::assertEqualsWithDelta(250.0, $units['s1']->revenue, 0.01);
        self::assertEqualsWithDelta(250.0, $units['s2']->revenue, 0.01);
        self::assertEqualsWithDelta(0.0, $units['s3']->revenue, 0.01);
        self::assertSame(UnitProfitability::STATUS_RETIRED, $units['s3']->status);
        self::assertEqualsWithDelta(500.0, $row->revenue(), 0.01);
    }

    public function testRepairCostsAmortisationAndForecast(): void
    {
        $data = new ProfitabilityData(
            articles: self::ARTICLES,
            units: ['s1' => self::unit('S-1', '2024-01-01'), 's2' => self::unit('S-2', '2024-01-01', price: null)],
            invoices: [
                self::invoice([['articleId' => 'speaker', 'quantity' => 1, 'amount' => 900.0]], 'i1', '2024-06-01', 'r1'),
                self::invoice([['articleId' => 'speaker', 'quantity' => 1, 'amount' => 120.0]], 'i2', '2025-09-01', 'r2'),
            ],
            rentals: [
                'r1' => self::rental('2024-06-01', '2024-06-02', [['unitId' => 's1', 'articleId' => 'speaker', 'from' => '2024-06-01', 'until' => '2024-06-02']]),
                'r2' => self::rental('2025-09-01', '2025-09-02', [['unitId' => 's1', 'articleId' => 'speaker', 'from' => '2025-09-01', 'until' => '2025-09-02']]),
            ],
            rmaReceipts: [['unitId' => 's1', 'gross' => 119.0]],
            ownRepairHours: [['unitId' => 's1', 'hours' => 2.0]],
            damages: [['articleId' => 'speaker', 'unitId' => 's1', 'amount' => 30.0], ['articleId' => 'speaker', 'unitId' => null, 'amount' => 20.0]],
        );

        $report = self::calculate($data, new CostingSettings('25.00'));
        $row = $report->find('speaker');
        self::assertNotNull($row);
        $s1 = self::unitsById($row->units)['s1'];
        // 100 € net receipt + 2 h × 25 € + 30 € damage.
        self::assertEqualsWithDelta(180.0, $s1->repairCosts, 0.01);
        $amortisation = $s1->amortisation();
        self::assertEqualsWithDelta(1020.0 / 1180.0, (float) $amortisation->progress(), 0.0001);
        self::assertFalse($amortisation->isAmortised());
        // 160 € missing at 120 € per year (10 € per month) → 16 months.
        self::assertSame(16, $amortisation->forecastMonths());
        self::assertEqualsWithDelta(200.0, $row->repairCosts(), 0.01, 'Damage without unit counts for the article.');
        self::assertSame(1, $row->unitsWithoutPrice());

        $smallBusiness = self::calculate(new ProfitabilityData(articles: self::ARTICLES, units: ['s1' => self::unit('S-1', '2024-01-01')], rmaReceipts: [['unitId' => 's1', 'gross' => 119.0]], smallBusiness: true));
        self::assertEqualsWithDelta(119.0, $smallBusiness->find('speaker')?->repairCosts() ?? 0.0, 0.01, 'Small businesses count the gross amount.');

        $noRate = self::calculate(new ProfitabilityData(articles: self::ARTICLES, units: ['s1' => self::unit('S-1', '2024-01-01')], ownRepairHours: [['unitId' => 's1', 'hours' => 3.0]]));
        self::assertTrue($noRate->missingRepairRate);
    }

    public function testSaleProceedsCountAndSoldUnitsGetNoForecast(): void
    {
        $data = new ProfitabilityData(
            articles: self::ARTICLES,
            units: ['s1' => self::unit('S-1', '2024-01-01', soldOn: '2025-10-01', saleProceeds: 400.0)],
            invoices: [self::invoice([['articleId' => 'speaker', 'quantity' => 1, 'amount' => 700.0]], 'i1', '2025-05-01')],
        );
        $unit = self::calculate($data)->find('speaker')?->units[0];
        self::assertNotNull($unit);
        self::assertSame(UnitProfitability::STATUS_SOLD, $unit->status);
        self::assertTrue($unit->amortisation()->isAmortised());
        self::assertNull($unit->amortisation()->forecastMonths());
    }

    public function testUtilisationCountsIssuedDaysPerAvailableDaysAndPlannedFallback(): void
    {
        // Period 2025-01-01 … 2025-12-31 (today: 2025-12-31).
        $data = new ProfitabilityData(
            articles: self::ARTICLES,
            units: [
                's1' => self::unit('S-1', '2020-01-01'),
                // New unit since 2025-12-02: 30 available days.
                's2' => self::unit('S-2', '2025-12-02'),
                // Retired on 2025-01-11: available 2025-01-01 … 2025-01-10.
                's3' => self::unit('S-3', '2020-01-01', retiredOn: '2025-01-11'),
            ],
            rentals: [
                'r1' => self::rental('2025-03-01', '2025-03-10', [
                    ['unitId' => 's1', 'articleId' => 'speaker', 'from' => '2025-03-01', 'until' => '2025-03-10'],
                ]),
                // Overlapping issue of the same unit is only counted once.
                'r2' => self::rental('2025-03-05', '2025-03-12', [
                    ['unitId' => 's1', 'articleId' => 'speaker', 'from' => '2025-03-05', 'until' => '2025-03-12'],
                    ['unitId' => 's2', 'articleId' => 'speaker', 'from' => '2024-12-20', 'until' => '2025-12-05'],
                ]),
                // Never issued: planned quantity 2, 1 of it subrented → 1 unit × 5 days.
                'r3' => self::rental('2025-05-01', '2025-05-05', [], ['speaker' => 2], ['speaker' => 1]),
                'r4' => self::rental('2026-02-01', '2026-02-03', [], ['speaker' => 1]),
            ],
            rmaPeriods: [['unitId' => 's1', 'from' => '2025-04-01', 'until' => '2025-04-07']],
        );

        $row = self::calculate($data, null, '2025-01-01', '2025-12-31')->find('speaker');
        self::assertNotNull($row);
        $units = self::unitsById($row->units);
        self::assertSame(365, $units['s1']->availableDays);
        self::assertSame(12, $units['s1']->rentedDays);
        self::assertSame(2, $units['s1']->rentals);
        self::assertSame(7, $units['s1']->rmaDays);
        self::assertSame(30, $units['s2']->availableDays);
        self::assertSame(4, $units['s2']->rentedDays, 'Only days the unit was available count.');
        self::assertSame(10, $units['s3']->availableDays);
        self::assertSame(5, $row->plannedRentedDays);
        self::assertSame(3, $row->rentals, 'Future events do not count.');
        self::assertEqualsWithDelta((12 + 4 + 5) / 405, (float) $row->utilisation(), 0.0001);
        self::assertSame('2025-12-05', $row->lastRentalOn);
        self::assertSame(26, $row->daysSinceLastRental(new DateTimeImmutable('2025-12-31')));
    }

    public function testSellAndBuyCandidates(): void
    {
        $articles = self::ARTICLES + [
            'mic' => ['name' => 'Mikrofon', 'category' => 'Audio', 'purchasePrice' => 300.0, 'dailyPrice' => 15.0, 'active' => true, 'isBundle' => false],
        ];
        $data = new ProfitabilityData(
            articles: $articles,
            units: [
                's1' => self::unit('S-1', '2020-01-01'),
                'st1' => self::unit('ST-1', '2020-01-01', 'stand', 100.0),
            ],
            rentals: [
                // Stand rented 300 of 365 days → buy candidate (> 70 %).
                'r1' => self::rental('2025-01-01', '2025-10-27', [['unitId' => 'st1', 'articleId' => 'stand', 'from' => '2025-01-01', 'until' => '2025-10-27']]),
            ],
            // 600 € subrental costs for microphones in 12 months → a 300 € purchase pays for itself after 6 months.
            subrentalCosts: [['articleId' => 'mic', 'from' => '2025-04-01', 'cost' => 600.0], ['articleId' => 'mic', 'from' => '2023-01-01', 'cost' => 999.0]],
        );

        $report = self::calculate($data, null, '2025-01-01', '2025-12-31');
        self::assertTrue($report->find('speaker')?->sellCandidate);
        self::assertTrue($report->find('stand')?->buyCandidate);
        self::assertStringContainsString('Auslastung', (string) $report->find('stand')?->buyReason);
        $mic = $report->find('mic');
        self::assertNotNull($mic);
        self::assertSame(600.0, $mic->subrentalCost);
        self::assertTrue($mic->buyCandidate);
        self::assertSame('Kauf hätte sich nach 6 Monaten amortisiert', $mic->buyReason);
        self::assertFalse($mic->sellCandidate, 'Without own units no sell candidate.');
        self::assertNull($report->find('set'), 'Bundles are not listed.');

        self::assertSame(['speaker'], array_map(static fn ($r) => $r->articleId, $report->filtered('verkaufen')));
        self::assertCount(2, $report->filtered('kaufen'));
        self::assertSame(['mic'], array_map(static fn ($r) => $r->articleId, $report->filtered('alle', '', 'mikro')));
    }

    public function testQueryUsesTheDefaultPeriodOfTheSettingsAndTheArticleFilter(): void
    {
        $readModel = new class () implements ProfitabilityDataReadModelInterface {
            public ?string $requested = 'none';

            public function load(?string $articleId = null): ProfitabilityData
            {
                $this->requested = $articleId;

                return new ProfitabilityData(articles: ArticleProfitabilityTest::articles(), units: ['s1' => ['articleId' => 'speaker', 'number' => 'S-1', 'purchasePrice' => 1.0, 'acquiredOn' => '2020-01-01', 'retiredOn' => null, 'soldOn' => null, 'saleProceeds' => 0.0]]);
            }
        };
        $bus = new QueryBus();
        $bus->register(GetArticleProfitability::class, new ArticleProfitabilityQueryHandler(
            $readModel,
            new InMemoryCostingSettingsRepository(new CostingSettings(profitabilityMonths: 6)),
            new DateTimeImmutable('2026-12-11'),
        ));

        $report = $bus->ask(new GetArticleProfitability(articleId: 'speaker'));
        self::assertInstanceOf(ArticleProfitabilityReport::class, $report);
        self::assertSame('speaker', $readModel->requested);
        self::assertSame('2026-06-12', $report->from->format('Y-m-d'));
        self::assertSame('2026-12-11', $report->to->format('Y-m-d'));
        self::assertNotNull($report->find('speaker'));
    }

    /** @return array<string, array{name: string, category: ?string, purchasePrice: ?float, dailyPrice: ?float, active: bool, isBundle: bool}> */
    public static function articles(): array
    {
        return self::ARTICLES;
    }

    private static function calculate(ProfitabilityData $data, ?CostingSettings $settings = null, string $from = '2025-01-01', string $to = '2025-12-31'): ArticleProfitabilityReport
    {
        return ArticleProfitabilityCalculator::calculate($data, $settings ?? new CostingSettings(), new DateTimeImmutable($from), new DateTimeImmutable($to), new DateTimeImmutable('2025-12-31'));
    }

    /**
     * @param list<array{articleId: string, quantity: int, amount: float}> $lines
     *
     * @return array{id: string, date: string, rentalId: ?string, lines: list<array{articleId: string, quantity: int, amount: float}>, flatRateAmount: ?float, accessoryPercent: ?string, discountType: ?string, discountValue: ?string, freeTextTotal: float, otherTotal: float, correctionTotal: float}
     */
    private static function invoice(array $lines, string $id = 'i', string $date = '2025-06-01', ?string $rentalId = null): array
    {
        return [
            'id' => $id,
            'date' => $date,
            'rentalId' => $rentalId,
            'lines' => $lines,
            'flatRateAmount' => null,
            'accessoryPercent' => null,
            'discountType' => null,
            'discountValue' => null,
            'freeTextTotal' => 0.0,
            'otherTotal' => 0.0,
            'correctionTotal' => 0.0,
        ];
    }

    /** @return array{articleId: string, number: string, purchasePrice: ?float, acquiredOn: string, retiredOn: ?string, soldOn: ?string, saleProceeds: float} */
    private static function unit(string $number, string $acquiredOn, string $articleId = 'speaker', ?float $price = 1000.0, ?string $retiredOn = null, ?string $soldOn = null, float $saleProceeds = 0.0): array
    {
        return ['articleId' => $articleId, 'number' => $number, 'purchasePrice' => $price, 'acquiredOn' => $acquiredOn, 'retiredOn' => $retiredOn, 'soldOn' => $soldOn, 'saleProceeds' => $saleProceeds];
    }

    /**
     * @param list<array{unitId: string, articleId: string, from: string, until: ?string}> $issued
     * @param array<string, int> $planned
     * @param array<string, int> $subrented
     *
     * @return array{start: string, end: string, issued: list<array{unitId: string, articleId: string, from: string, until: ?string}>, planned: array<string, int>, subrented: array<string, int>}
     */
    private static function rental(string $start, string $end, array $issued, array $planned = [], array $subrented = []): array
    {
        return ['start' => $start, 'end' => $end, 'issued' => $issued, 'planned' => $planned, 'subrented' => $subrented];
    }

    /**
     * @param UnitProfitability[] $units
     *
     * @return array<string, UnitProfitability>
     */
    private static function unitsById(array $units): array
    {
        $result = [];
        foreach ($units as $unit) {
            $result[$unit->id] = $unit;
        }

        return $result;
    }
}
