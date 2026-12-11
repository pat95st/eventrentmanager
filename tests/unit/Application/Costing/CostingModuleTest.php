<?php

declare(strict_types=1);

namespace Tests\Unit\Application\Costing;

use App\Application\Costing\Command\AddRentalExtraCost;
use App\Application\Costing\Command\CostingCommandHandler;
use App\Application\Costing\Command\RecordWorkTime;
use App\Application\Costing\Command\SaveCostingSettings;
use App\Application\Costing\Command\SaveUserCostRate;
use App\Application\Costing\CostCategory;
use App\Application\Costing\DamageCostSource;
use App\Application\Costing\ExtraCostSource;
use App\Application\Costing\PersonnelCostSource;
use App\Application\Costing\TechnicianPlanDays;
use App\Application\Costing\WearCostSource;
use App\Application\Costing\WearDataReadModelInterface;
use App\Application\Subrental\Query\GetRentalCalculation;
use App\Application\Subrental\Query\GetRentalCalculationHandler;
use App\Application\Subrental\Query\SubrentalReadModel;
use App\Application\Subrental\RentalRevenue;
use App\Application\Subrental\RentalRevenueReadModelInterface;
use App\Domain\Category\Category;
use App\Domain\Category\CategoryRepositoryInterface;
use App\Domain\Costing\CostingSettings;
use App\Domain\Costing\UserCostRate;
use App\Domain\Costing\WorkTimeUnit;
use App\Domain\Damage\Damage;
use App\Domain\Damage\DamageLiability;
use App\Domain\Damage\DamageStatus;
use App\Domain\Depreciation\DepreciationAsset;
use App\Domain\Depreciation\DepreciationFirstYearMode;
use App\Domain\Depreciation\DepreciationRepositoryInterface;
use App\Domain\Depreciation\DepreciationSettings;
use App\Domain\Exception\ValidationException;
use App\Domain\Rental\Rental;
use App\Domain\Technician\RentalTechnician;
use App\Domain\Technician\RentalTechnicianStatus;
use App\Domain\Tour\TourCrewAction;
use App\Domain\Tour\TourStop;
use App\Domain\Tour\TourStopKind;
use App\Domain\Tour\TourStopTechnician;
use App\Domain\User\Permission;
use App\Domain\User\TwoFactorMethod;
use App\Domain\User\User;
use Codeception\Test\Unit;
use DateTimeImmutable;
use Tests\Support\Fakes\InMemoryCostingSettingsRepository;
use Tests\Support\Fakes\InMemoryDamageRepository;
use Tests\Support\Fakes\InMemoryRentalExtraCostRepository;
use Tests\Support\Fakes\InMemoryRentalRepository;
use Tests\Support\Fakes\InMemoryRentalTechnicianRepository;
use Tests\Support\Fakes\InMemorySubrentalRepository;
use Tests\Support\Fakes\InMemoryUserCostRateRepository;
use Tests\Support\Fakes\InMemoryUserRepository;
use Tests\Support\Fakes\InMemoryWorkTimeEntryRepository;

/** Contribution margin per event (migration 203): cost sources, work times and extra costs. */
final class CostingModuleTest extends Unit
{
    private InMemoryRentalRepository $rentals;
    private InMemoryRentalTechnicianRepository $technicians;
    private InMemoryWorkTimeEntryRepository $workTimes;
    private InMemoryUserCostRateRepository $rates;
    private InMemoryCostingSettingsRepository $settings;
    private InMemoryRentalExtraCostRepository $extraCosts;
    private InMemoryUserRepository $users;
    private CostingCommandHandler $commands;

    protected function _before(): void
    {
        $now = new DateTimeImmutable();
        $this->rentals = new InMemoryRentalRepository();
        $this->rentals->save(new Rental('r1', 'c1', new DateTimeImmutable('2026-06-10'), new DateTimeImmutable('2026-06-12'), 'Stadtfest', null, null, 3, $now, $now));
        $this->technicians = new InMemoryRentalTechnicianRepository();
        $this->technicians->save(new RentalTechnician('rt1', 'r1', 'anna', RentalTechnicianStatus::Confirmed, [], null, $now, $now, 0, null, $now, $now));
        $this->technicians->save(new RentalTechnician('rt2', 'r1', 'ben', RentalTechnicianStatus::Requested, [], null, $now, null, 0, null, $now, $now));
        $this->workTimes = new InMemoryWorkTimeEntryRepository();
        $this->rates = new InMemoryUserCostRateRepository();
        $this->settings = new InMemoryCostingSettingsRepository(new CostingSettings('25.00', null, '10.00'));
        $this->extraCosts = new InMemoryRentalExtraCostRepository();
        $this->users = new InMemoryUserRepository();
        foreach (['anna' => 'Anna', 'ben' => 'Ben'] as $id => $name) {
            $this->users->save(new User($id, $id . '@example.org', null, $name, 'Muster', [Permission::Techniker], TwoFactorMethod::None, null, false, false, true, $now, $now));
        }
        $this->commands = new CostingCommandHandler($this->settings, $this->rates, $this->workTimes, $this->extraCosts, $this->rentals, $this->technicians);
    }

    public function testOnlyConfirmedTechniciansGetWorkTimeAndTheRateIsSaved(): void
    {
        try {
            $this->commands->handle(new RecordWorkTime('r1', 'ben', '', 'hour', '8', ''));
            self::fail('Requested technicians cannot record work time.');
        } catch (ValidationException $e) {
            self::assertArrayHasKey('user_id', $e->errors());
        }
        try {
            $this->commands->handle(new RecordWorkTime('r1', 'anna', '', 'hour', '8,1', ''));
            self::fail('Only quarter hours are allowed.');
        } catch (ValidationException $e) {
            self::assertArrayHasKey('quantity', $e->errors());
        }

        $this->commands->handle(new SaveUserCostRate('anna', '', '240,00'));
        $id = $this->commands->handle(new RecordWorkTime('r1', 'anna', '2026-06-10', 'hour', '8,5', 'Aufbau', 'admin'));
        $entry = $this->workTimes->findById($id);

        self::assertNotNull($entry);
        self::assertSame(WorkTimeUnit::Hour, $entry->unit);
        self::assertSame('8.50', $entry->quantity);
        self::assertSame('24.00', $entry->rate, 'Day rate 240.00 / 10 standard hours, saved with the entry.');
        self::assertSame('2026-06-10', $entry->workDate?->format('Y-m-d'));
    }

    public function testSettingsAreValidated(): void
    {
        try {
            $this->commands->handle(new SaveCostingSettings('abc', '', '30'));
            self::fail('Invalid input must be rejected.');
        } catch (ValidationException $e) {
            self::assertArrayHasKey('default_hourly_rate', $e->errors());
            self::assertArrayHasKey('standard_hours_per_day', $e->errors());
        }

        $this->commands->handle(new SaveCostingSettings('32,50', '', '8'));
        self::assertSame('32.50', $this->settings->get()->defaultHourlyRate);
        self::assertNull($this->settings->get()->defaultDailyRate);
        self::assertSame('8.00', $this->settings->get()->standardHoursPerDay);
        self::assertSame(12, $this->settings->get()->profitabilityMonths);
    }

    public function testProfitabilityThresholdsAreValidated(): void
    {
        try {
            $this->commands->handle(new SaveCostingSettings('', '', '10', '0', '80', '70', 'x'));
            self::fail('Invalid thresholds must be rejected.');
        } catch (ValidationException $e) {
            self::assertArrayHasKey('profitability_months', $e->errors());
            self::assertArrayHasKey('buy_threshold_percent', $e->errors(), 'Buy threshold must be above the sell threshold.');
            self::assertArrayHasKey('buy_payback_months', $e->errors());
        }

        $this->commands->handle(new SaveCostingSettings('', '240', '10', '24', '5,5', '80', '36'));
        $settings = $this->settings->get();
        self::assertSame(24, $settings->profitabilityMonths);
        self::assertSame('5.50', $settings->sellThresholdPercent);
        self::assertSame('80.00', $settings->buyThresholdPercent);
        self::assertSame(36, $settings->buyPaybackMonths);
        self::assertSame(24.0, $settings->hourlyRate(), 'Day rate / standard hours when no hourly rate is set.');
    }

    public function testPersonnelCostsUsePlannedDaysUntilTimeIsRecorded(): void
    {
        $source = new PersonnelCostSource($this->technicians, $this->workTimes, $this->rates, $this->settings, $this->users);
        $rental = $this->rentals->findById('r1');
        self::assertNotNull($rental);

        $planned = $source->costsFor($rental);
        self::assertCount(1, $planned, 'Requested technicians do not count.');
        self::assertTrue($planned[0]->planned);
        // 3 days × 25.00 €/h × 10 h (global default rate)
        self::assertSame(750.0, $planned[0]->amount);
        self::assertSame(CostCategory::Personnel, $planned[0]->category());

        $this->commands->handle(new RecordWorkTime('r1', 'anna', '', 'day', '2', ''));
        $actual = $source->costsFor($rental);
        self::assertFalse($actual[0]->planned);
        self::assertSame(500.0, $actual[0]->amount);
    }

    public function testTourTechniciansAreOnlyPlannedForTheirStops(): void
    {
        $now = new DateTimeImmutable();
        $tour = new Rental('tour', 'c1', new DateTimeImmutable('2026-07-01'), new DateTimeImmutable('2026-07-10'), 'Tour', null, null, 3, $now, $now, isTour: true);
        $stops = [
            new TourStop('s1', 'tour', TourStopKind::Stop, setupAt: new DateTimeImmutable('2026-07-01 10:00'), eventStartAt: new DateTimeImmutable('2026-07-01 19:00'), teardownEndAt: new DateTimeImmutable('2026-07-02 02:00')),
            new TourStop('s2', 'tour', TourStopKind::Stop, eventStartAt: new DateTimeImmutable('2026-07-05 19:00')),
            new TourStop('s3', 'tour', TourStopKind::Stop, eventStartAt: new DateTimeImmutable('2026-07-10 19:00')),
        ];
        $deviations = [
            new TourStopTechnician('d1', 's2', TourCrewAction::Replace, 'carl', 'ben'),
        ];

        $days = TechnicianPlanDays::forRental($tour, ['anna', 'ben', 'carl'], $stops, $deviations);

        self::assertSame(4, $days['anna'], 'All stops; the first one spans two calendar days.');
        self::assertSame(3, $days['ben'], 'Replaced at the second stop.');
        self::assertSame(1, $days['carl'], 'Only the stop as replacement.');

        $event = $this->rentals->findById('r1');
        self::assertNotNull($event);
        self::assertSame(['anna' => 3], TechnicianPlanDays::forRental($event, ['anna']));
    }

    public function testWearCountsIssuedUnitsOrPlannedArticlesWithoutSubrentedPieces(): void
    {
        $rental = $this->rentals->findById('r1');
        self::assertNotNull($rental);
        $data = new class () implements WearDataReadModelInterface {
            public array $units = [];
            public array $planned = [];

            public function issuedUnits(string $rentalId): array
            {
                return $this->units;
            }

            public function plannedArticles(string $rentalId): array
            {
                return $this->planned;
            }
        };
        // 1,825.00 € over 5 years = 1.00 € per day; category "light" has 10 years (0.50 € per day)
        $data->planned = [
            ['articleId' => 'a1', 'quantity' => 4, 'subrented' => 1, 'price' => 1825.0, 'categoryId' => null],
            ['articleId' => 'a2', 'quantity' => 2, 'subrented' => 0, 'price' => 1825.0, 'categoryId' => 'moving-heads'],
            ['articleId' => 'a3', 'quantity' => 1, 'subrented' => 0, 'price' => null, 'categoryId' => null],
        ];
        $source = new WearCostSource($data, $this->depreciation(['light' => 10]), $this->categories(), new DateTimeImmutable('2026-06-20'));

        $planned = $source->costsFor($rental)[0];
        self::assertTrue($planned->planned);
        // 3 own pieces × 3 days × 1.00 + 2 pieces × 3 days × 0.50 (inherited from the parent category)
        self::assertSame(12.0, $planned->amount);
        self::assertSame('Einkaufspreis fehlt bei 1 Gerät', $planned->hint);

        $data->units = [
            ['price' => 1825.0, 'categoryId' => null, 'issuedAt' => new DateTimeImmutable('2026-06-09 08:00'), 'returnedAt' => new DateTimeImmutable('2026-06-13 09:00')],
            // not returned yet: counts until today (after the end of the event)
            ['price' => 1825.0, 'categoryId' => null, 'issuedAt' => new DateTimeImmutable('2026-06-10 08:00'), 'returnedAt' => null],
        ];
        $actual = $source->costsFor($rental)[0];
        self::assertFalse($actual->planned);
        self::assertEqualsWithDelta(5.0 + 11.0, $actual->amount, 0.001);
        self::assertSame(CostCategory::Wear, $actual->category());
    }

    public function testCalculationCombinesAllSourcesPerColumn(): void
    {
        $now = new DateTimeImmutable();
        $damages = new InMemoryDamageRepository();
        $damages->save(new Damage('d1', 'r1', 'c1', null, null, null, 'Kulanz-Kratzer', null, DamageStatus::Bewertet, DamageLiability::Kulanz, false, '40.00', null, false, null, null, null, null, $now, null, $now, $now));
        $damages->save(new Damage('d2', 'r1', 'c1', null, null, null, 'Kunde zahlt', null, DamageStatus::Bewertet, DamageLiability::Kunde, false, '90.00', '90.00', false, null, null, null, null, $now, null, $now, $now));
        $this->commands->handle(new AddRentalExtraCost('r1', 'travel', 'Hotel', '120,00'));
        $this->commands->handle(new AddRentalExtraCost('r1', 'other', 'Catering', '30'));

        $revenue = new class () implements RentalRevenueReadModelInterface {
            public function forRental(string $rentalId): RentalRevenue
            {
                return new RentalRevenue(1500.0, RentalRevenue::SOURCE_INVOICES, [], 60.0, 0);
            }
        };
        $subrentals = new InMemorySubrentalRepository();
        $handler = new GetRentalCalculationHandler(
            $subrentals,
            new SubrentalReadModel(
                $subrentals,
                new \Tests\Support\Fakes\InMemorySubrentalIssueRepository(),
                $this->createMock(\App\Domain\Supplier\SupplierRepositoryInterface::class),
                $this->rentals,
                $this->createMock(\App\Domain\Article\ArticleRepositoryInterface::class),
                $this->createMock(\App\Domain\Manufacturer\ManufacturerRepositoryInterface::class),
            ),
            $revenue,
            $this->rentals,
            [
                new PersonnelCostSource($this->technicians, $this->workTimes, $this->rates, $this->settings, $this->users),
                new DamageCostSource($damages),
                new ExtraCostSource($this->extraCosts),
            ],
        );

        $calculation = $handler->handle(new GetRentalCalculation('r1'));
        $totals = $calculation->totalsByCategory();

        self::assertSame(750.0, $totals['personnel']);
        self::assertSame(120.0, $totals['travel']);
        // goods 60.00 + damage on goodwill 40.00 (planned, estimate) + catering 30.00; the customer's damage is passed on
        self::assertSame(130.0, $totals['other']);
        self::assertSame(1000.0, $calculation->totalCosts());
        self::assertSame(500.0, $calculation->margin());
        self::assertTrue($calculation->isPreliminary());
    }

    /** @param array<string, int> $years */
    private function depreciation(array $years): DepreciationRepositoryInterface
    {
        return new class ($years) implements DepreciationRepositoryInterface {
            public function __construct(private readonly array $years)
            {
            }

            public function getSettings(): DepreciationSettings
            {
                return new DepreciationSettings(5, '800.00', DepreciationFirstYearMode::Monthly, '0.00');
            }

            public function saveSettings(DepreciationSettings $settings): void
            {
            }

            public function categoryUsefulLives(): array
            {
                return $this->years;
            }

            public function replaceCategoryUsefulLives(array $years): void
            {
            }

            /** @return DepreciationAsset[] */
            public function findAssets(?string $inventoryNumberId = null): array
            {
                return [];
            }
        };
    }

    private function categories(): CategoryRepositoryInterface
    {
        $now = new DateTimeImmutable();
        $all = [
            new Category('light', 'Licht', null, $now, $now),
            new Category('moving-heads', 'Moving Heads', 'light', $now, $now),
        ];

        return new class ($all) implements CategoryRepositoryInterface {
            /** @param Category[] $all */
            public function __construct(private readonly array $all)
            {
            }

            public function save(Category $category): void
            {
            }

            public function findById(string $id): ?Category
            {
                foreach ($this->all as $category) {
                    if ($category->id === $id) {
                        return $category;
                    }
                }

                return null;
            }

            public function findAll(): array
            {
                return $this->all;
            }

            public function findChildren(?string $parentId): array
            {
                return [];
            }

            public function findDescendantIds(string $categoryId): array
            {
                return [];
            }

            public function existsByNameAndParent(string $name, ?string $parentId, ?string $excludeId = null): bool
            {
                return false;
            }

            public function delete(string $id): void
            {
            }

            public function findPowerDistributorCategoryId(): ?string
            {
                return null;
            }

            public function findCableCategoryId(): ?string
            {
                return null;
            }

            public function findDigitalStageboxCategoryId(): ?string
            {
                return null;
            }

            public function findMixingConsoleCategoryId(): ?string
            {
                return null;
            }
        };
    }
}
