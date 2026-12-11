<?php

declare(strict_types=1);

namespace Tests\Unit\Application\RoutineMaintenance;

use App\Application\RoutineMaintenance\RoutineMaintenanceConfigService;
use App\Application\RoutineMaintenance\RoutineMaintenanceIssueGate;
use App\Application\RoutineMaintenance\RoutineMaintenanceService;
use App\Domain\Exception\ValidationException;
use App\Domain\InventoryNumber\InventoryNumber;
use App\Domain\InventoryNumber\InventoryNumberRepositoryInterface;
use App\Domain\Rental\Rental;
use App\Domain\Rental\RentalIssuedItem;
use App\Domain\Rma\Rma;
use App\Domain\Rma\RmaKind;
use App\Domain\Rma\RmaRepositoryInterface;
use App\Domain\RoutineMaintenance\CounterReading;
use App\Domain\RoutineMaintenance\DuePolicy;
use App\Domain\RoutineMaintenance\HourCounter;
use App\Domain\RoutineMaintenance\MaintenanceCycle;
use App\Domain\RoutineMaintenance\MaintenanceStatus;
use App\Domain\RoutineMaintenance\ReadingSource;
use App\Domain\RoutineMaintenance\RoutineMaintenanceAssignment;
use App\Domain\RoutineMaintenance\RoutineMaintenanceTemplate;
use App\Domain\RoutineMaintenance\Thresholds;
use Codeception\Test\Unit;
use DateTimeImmutable;
use Tests\Support\Fakes\InMemoryRoutineMaintenanceConfigRepository;
use Tests\Support\Fakes\InMemoryRoutineMaintenanceSettingsRepository;
use Tests\Support\Fakes\InMemoryRoutineMaintenanceUnitRepository;

/** Routine maintenance (migration 208): readings, due rules -> RMA, completion, issue gate, configuration. */
final class RoutineMaintenanceServiceTest extends Unit
{
    private InMemoryRoutineMaintenanceConfigRepository $config;
    private InMemoryRoutineMaintenanceUnitRepository $unitData;
    private RoutineMaintenanceService $service;
    private InventoryNumber $unit;
    private RoutineMaintenanceTemplate $template;
    /** @var array<string, Rma> */
    private array $rmas = [];

    protected function _before(): void
    {
        $this->config = new InMemoryRoutineMaintenanceConfigRepository();
        $this->unitData = new InMemoryRoutineMaintenanceUnitRepository();
        $this->rmas = [];

        $this->unit = new InventoryNumber('u1', 'a1', 'NEB-0001', null, null, null, null, null, null, $this->ago(400), $this->ago(400));
        $this->config->saveCounter(new HourCounter('c1', 'a1', 'Lampe', true, 0));
        $this->template = $this->template('t1', 'Lampenwechsel', new Thresholds(500.0, null, null));
        $this->template->rmaKind = RmaKind::Extern;
        $this->template->instructions = 'Lampe tauschen, Reflektor reinigen';
        $this->config->saveAssignment(new RoutineMaintenanceAssignment('as1', 'a1', 't1', 'c1', new Thresholds(null, null, null), $this->ago(300)));
        $this->unitData->unitsWithAssignments = [['inventoryNumberId' => 'u1', 'number' => 'NEB-0001', 'articleId' => 'a1', 'articleLabel' => 'Nebelmaschine']];

        $inventoryNumbers = $this->createMock(InventoryNumberRepositoryInterface::class);
        $inventoryNumbers->method('findById')->willReturnCallback(fn (string $id) => $id === 'u1' ? $this->unit : null);
        $rmas = $this->createMock(RmaRepositoryInterface::class);
        $rmas->method('findById')->willReturnCallback(fn (string $id) => $this->rmas[$id] ?? null);
        $rmas->method('save')->willReturnCallback(function (Rma $rma): void {
            $this->rmas[$rma->id] = $rma;
        });

        $this->service = new RoutineMaintenanceService($this->config, $this->unitData, $rmas, $inventoryNumbers);
    }

    // --- Due rules -> RMA ----------------------------------------------------------

    public function testDueRuleCreatesOneRmaWithTemplateSettings(): void
    {
        $this->addReading(100, $this->ago(290));
        $this->addReading(610, $this->ago(10));

        $created = $this->service->evaluateUnit($this->unit);

        self::assertCount(1, $created);
        $rma = $this->rmas[$created[0]];
        self::assertSame(RmaKind::Extern, $rma->kind);
        self::assertStringContainsString('Routine-Wartung „Lampenwechsel“ fällig', (string) $rma->reason);
        self::assertStringContainsString('510 h', (string) $rma->reason);
        self::assertSame('Lampe tauschen, Reflektor reinigen', $rma->notes);
        self::assertSame('t1', $this->unitData->findRmaLink($rma->id)?->templateId);
        self::assertCount(1, $this->service->pullNotices());

        self::assertSame([], $this->service->evaluateUnit($this->unit), 'no second RMA while one is open');
        self::assertSame(MaintenanceStatus::InProgress, $this->service->statesForUnit($this->unit)[0]->status());
    }

    public function testDueSoonCreatesNoRma(): void
    {
        $this->addReading(100, $this->ago(290));
        $this->addReading(560, $this->ago(10));

        self::assertSame([], $this->service->evaluateUnit($this->unit));
        self::assertSame(MaintenanceStatus::DueSoon, $this->service->statesForUnit($this->unit)[0]->status());
    }

    public function testCompletionStartsNewCycleWithReadingAsBaseline(): void
    {
        $this->addReading(100, $this->ago(290));
        $this->addReading(610, $this->ago(10));
        $rma = $this->rmas[$this->service->evaluateUnit($this->unit)[0]];

        $rma->returnedAt = new DateTimeImmutable();
        self::assertTrue($this->service->completeMaintenance($rma, '612,5', 'usr1', 'Max'));
        self::assertFalse($this->service->completeMaintenance($rma, '612,5', 'usr1', 'Max'), 'only once');

        $cycle = $this->unitData->findCycle('u1', 't1');
        self::assertSame(612.5, $cycle?->baselineReading);
        self::assertNotNull($this->unitData->findRmaLink($rma->id)?->completedAt);
        self::assertSame(612.5, $this->service->latestReadings($this->unit)['c1']?->value);

        $this->addReading(650.5, new DateTimeImmutable('+1 hour'));
        $state = $this->service->statesForUnit($this->unit)[0];
        self::assertSame(38.0, $state->progress->hoursUsed);
        self::assertSame(MaintenanceStatus::Ok, $state->status());
    }

    public function testCompletionResetsCounterWhenTemplateSaysSo(): void
    {
        $this->template->resetCounter = true;
        $this->addReading(610, $this->ago(10));
        $this->unitData->saveCycle(new MaintenanceCycle('u1', 't1', $this->ago(20), 0.0, 'manual'));
        $rma = $this->rmas[$this->service->evaluateUnit($this->unit)[0]];
        $rma->returnedAt = new DateTimeImmutable();

        $this->service->completeMaintenance($rma, null, null, null);

        $latest = $this->service->latestReadings($this->unit)['c1'];
        self::assertSame(0.0, $latest?->value);
        self::assertTrue($latest?->isReset);
        self::assertSame(ReadingSource::Rma, $latest?->source);
        self::assertSame(0.0, $this->unitData->findCycle('u1', 't1')?->baselineReading);
    }

    public function testRmaClosedElsewhereIsCompletedByDailyCheck(): void
    {
        $this->addReading(0, $this->ago(290));
        $this->addReading(600, $this->ago(10));
        $rma = $this->rmas[$this->service->evaluateUnit($this->unit)[0]];
        $rma->returnedAt = $this->ago(1);

        $result = $this->service->checkAll();

        self::assertSame(1, $result['units']);
        self::assertSame([], $result['created'], 'new cycle starts after the completion');
        self::assertNotNull($this->unitData->findRmaLink($rma->id)?->completedAt);
        self::assertSame(600.0, $this->unitData->findCycle('u1', 't1')?->baselineReading);
    }

    public function testUnitWithoutHourMeterUsesRentalsFallback(): void
    {
        $this->service->saveUnitSettings($this->unit, true, '3', '');
        self::assertSame([], $this->service->countersForUnit($this->unit));

        $this->unitData->returns['u1'] = [$this->ago(30), $this->ago(20)];
        $state = $this->service->statesForUnit($this->unit)[0];
        self::assertTrue($state->usesFallback);
        self::assertNull($state->progress->thresholds->hours);
        self::assertSame(MaintenanceStatus::Ok, $state->status());

        $this->unitData->returns['u1'][] = $this->ago(5);
        self::assertCount(1, $this->service->evaluateUnit($this->unit));
    }

    public function testNoHourMeterNeedsFallback(): void
    {
        try {
            $this->service->saveUnitSettings($this->unit, true, '', '');
            self::fail('expected ValidationException');
        } catch (ValidationException $e) {
            self::assertArrayHasKey('fallback', $e->errors());
        }
    }

    public function testLastMaintenanceCanBeEnteredManually(): void
    {
        $this->addReading(100, $this->ago(290));
        $this->addReading(610, $this->ago(10));

        $this->service->recordLastMaintenance($this->unit, 't1', $this->ago(100)->format('Y-m-d'), '400');

        self::assertSame([], $this->rmas, '210 h since the last maintenance');
        self::assertSame(210.0, $this->service->statesForUnit($this->unit)[0]->progress->hoursUsed);
    }

    // --- Readings -----------------------------------------------------------------

    public function testLowerReadingNeedsResetFlag(): void
    {
        $this->addReading(300, $this->ago(10));

        try {
            $this->service->validateReadings($this->unit, ['c1' => ['value' => '250']], false, false);
            self::fail('expected ValidationException');
        } catch (ValidationException $e) {
            self::assertArrayHasKey('counter.c1', $e->errors());
        }

        $result = $this->service->validateReadings($this->unit, ['c1' => ['value' => '12', 'reset' => '1']], false, false);
        self::assertSame(['c1' => ['value' => 12.0, 'reset' => true]], $result);
    }

    public function testRequiredCounterAtReturnAndImplausibleIncrease(): void
    {
        $this->addReading(300, new DateTimeImmutable('2026-06-01 10:00'));

        try {
            $this->service->validateReadings($this->unit, [], true, false);
            self::fail('expected ValidationException');
        } catch (ValidationException $e) {
            self::assertArrayHasKey('counter.c1', $e->errors());
        }
        self::assertSame([], $this->service->validateReadings($this->unit, [], false, false), 'optional outside the return');

        $issuedAt = new DateTimeImmutable('2026-06-10 08:00');
        $now = new DateTimeImmutable('2026-06-11 08:00'); // only 24 h possible since the issue
        try {
            $this->service->validateReadings($this->unit, ['c1' => ['value' => '330']], true, false, $issuedAt, $now);
            self::fail('expected ValidationException');
        } catch (ValidationException $e) {
            self::assertArrayHasKey(RoutineMaintenanceService::CONFIRM_ERROR_KEY, $e->errors());
        }
        self::assertSame(330.0, $this->service->validateReadings($this->unit, ['c1' => ['value' => '330']], true, true, $issuedAt, $now)['c1']['value']);
        self::assertSame(320.0, $this->service->validateReadings($this->unit, ['c1' => ['value' => '320']], true, false, $issuedAt, $now)['c1']['value']);
    }

    public function testReturnRecordsReadingsAndUndoRemovesThem(): void
    {
        $item = new RentalIssuedItem('i1', 'r1', 'a1', 'u1', $this->ago(3));
        $readings = $this->service->prepareReturn($item, ['c1' => ['value' => '42']], false);
        $item->returnedAt = new DateTimeImmutable();
        $this->service->completeReturn($item, $readings, 'usr1', 'Max');

        $latest = $this->service->latestReadings($this->unit)['c1'];
        self::assertSame(42.0, $latest?->value);
        self::assertSame(ReadingSource::Return, $latest?->source);
        self::assertSame('r1', $latest?->rentalId);

        $this->service->undoReturn('i1');
        self::assertNull($this->service->latestReadings($this->unit)['c1']);
    }

    public function testOnlyLatestReadingCanBeDeleted(): void
    {
        $old = $this->addReading(100, $this->ago(20));
        $new = $this->addReading(120, $this->ago(10));

        try {
            $this->service->deleteReading($this->unit, $old->id);
            self::fail('expected ValidationException');
        } catch (ValidationException) {
        }
        $this->service->deleteReading($this->unit, $new->id);
        self::assertSame(100.0, $this->service->latestReadings($this->unit)['c1']?->value);
    }

    public function testParseHours(): void
    {
        self::assertSame(1234.5, RoutineMaintenanceService::parseHours('1234,5'));
        self::assertNull(RoutineMaintenanceService::parseHours('-1'));
        self::assertNull(RoutineMaintenanceService::parseHours('abc'));
        self::assertNull(RoutineMaintenanceService::parseHours('1000000'));
    }

    // --- Issue gate -------------------------------------------------------------------

    public function testDueMaintenanceWarnsAtIssueUntilConfirmed(): void
    {
        $gate = new RoutineMaintenanceIssueGate($this->service, $this->unitData);
        $rental = $this->rental();
        $gate->assertIssuable($rental, $this->unit);

        $this->addReading(0, $this->ago(290));
        $this->addReading(600, $this->ago(10));
        try {
            $gate->assertIssuable($rental, $this->unit);
            self::fail('expected ValidationException');
        } catch (ValidationException $e) {
            self::assertStringContainsString('bestätigen', $e->errors()['inventoryNumberId']);
        }

        self::assertSame(1, $gate->confirm($rental, [$this->unit], 'usr1'));
        $gate->assertIssuable($rental, $this->unit);
    }

    public function testBlockPolicyCannotBeConfirmed(): void
    {
        $this->template->onDue = DuePolicy::Block;
        $gate = new RoutineMaintenanceIssueGate($this->service, $this->unitData);
        $this->addReading(0, $this->ago(290));
        $this->addReading(600, $this->ago(10));

        self::assertSame(0, $gate->confirm($this->rental(), [$this->unit], 'usr1'));
        $this->expectException(ValidationException::class);
        $gate->assertIssuable($this->rental(), $this->unit);
    }

    public function testAllowPolicyDoesNotStopIssue(): void
    {
        $this->template->onDue = DuePolicy::Allow;
        $gate = new RoutineMaintenanceIssueGate($this->service, $this->unitData);
        $this->addReading(0, $this->ago(290));
        $this->addReading(600, $this->ago(10));

        $gate->assertIssuable($this->rental(), $this->unit);
        self::assertCount(1, $gate->statesForRental($this->rental(), [$this->unit])['u1']);
    }

    // --- Configuration --------------------------------------------------------------

    public function testTemplateNeedsAtLeastOneThreshold(): void
    {
        $configService = new RoutineMaintenanceConfigService($this->config, new InMemoryRoutineMaintenanceSettingsRepository());

        try {
            $configService->saveTemplate(null, ['name' => 'Motor']);
            self::fail('expected ValidationException');
        } catch (ValidationException $e) {
            self::assertArrayHasKey('thresholds', $e->errors());
        }

        $id = $configService->saveTemplate(null, ['name' => 'Motor', 'interval_rentals' => '50', 'on_due' => 'block']);
        $template = $this->config->findTemplate($id);
        self::assertSame(50, $template?->thresholds->rentals);
        self::assertSame(DuePolicy::Block, $template?->onDue);
        self::assertSame(90, $template?->warnPercent);
    }

    public function testHoursRuleNeedsCounterAndCounterNamesAreUnique(): void
    {
        $configService = new RoutineMaintenanceConfigService($this->config, new InMemoryRoutineMaintenanceSettingsRepository());

        try {
            $configService->saveAssignments('a1', ['t1'], ['t1' => ['counter_id' => '']]);
            self::fail('expected ValidationException');
        } catch (ValidationException $e) {
            self::assertArrayHasKey('assignment.t1', $e->errors());
        }

        $configService->saveAssignments('a1', ['t1'], ['t1' => ['counter_id' => 'c1', 'interval_hours' => '300']]);
        $assignment = $this->config->assignmentsForArticle('a1')[0];
        self::assertSame('as1', $assignment->id, 'existing assignment is kept');
        self::assertSame(300.0, $assignment->effectiveThresholds($this->template)->hours);

        $this->expectException(ValidationException::class);
        $configService->saveCounter('a1', null, 'lampe', false);
    }

    public function testUsedTemplateIsDeactivatedInsteadOfDeleted(): void
    {
        $configService = new RoutineMaintenanceConfigService($this->config, new InMemoryRoutineMaintenanceSettingsRepository());
        self::assertFalse($configService->deleteTemplate('t1'));
        self::assertFalse($this->config->findTemplate('t1')?->isActive);
        self::assertSame([], $this->service->statesForUnit($this->unit), 'inactive templates are not evaluated');
    }

    // --- Helpers ------------------------------------------------------------------------

    private function template(string $id, string $name, Thresholds $thresholds): RoutineMaintenanceTemplate
    {
        $now = new DateTimeImmutable();
        $template = new RoutineMaintenanceTemplate($id, $name, null, $thresholds, RmaKind::Eigenreparatur, false, 90, DuePolicy::Warn, true, 0, $now, $now);
        $this->config->saveTemplate($template);

        return $template;
    }

    private function addReading(float $value, DateTimeImmutable $at, bool $reset = false): CounterReading
    {
        static $n = 0;
        $n++;
        $reading = new CounterReading('rd' . $n, 'u1', 'c1', $value, $reset, ReadingSource::Manual, null, null, null, null, null, null, $at);
        $this->unitData->saveReading($reading);

        return $reading;
    }

    private function rental(): Rental
    {
        $now = new DateTimeImmutable();

        return new Rental('r1', 'c1', $now, $now->modify('+2 days'), 'Stadtfest', 'Marktplatz', null, 3, $now, $now);
    }

    private function ago(int $days): DateTimeImmutable
    {
        return new DateTimeImmutable('-' . $days . ' days');
    }
}
