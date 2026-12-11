<?php

declare(strict_types=1);

namespace Tests\Unit\Application\InventoryCount;

use App\Application\Audit\AuditLogger;
use App\Application\Damage\Command\RetireInventoryNumberHandler;
use App\Application\Damage\Command\UnretireInventoryNumberHandler;
use App\Application\InventoryCount\Command\CancelInventoryCount;
use App\Application\InventoryCount\Command\CloseInventoryCount;
use App\Application\InventoryCount\Command\FinishInventoryCountHandler;
use App\Application\InventoryCount\Command\RecordInventoryScans;
use App\Application\InventoryCount\Command\RecordInventoryScansHandler;
use App\Application\InventoryCount\Command\ResolveInventoryCountItems;
use App\Application\InventoryCount\Command\ResolveInventoryCountItemsHandler;
use App\Application\InventoryCount\Command\StartInventoryCount;
use App\Application\InventoryCount\Command\StartInventoryCountHandler;
use App\Application\InventoryCount\InventoryCountActor;
use App\Application\InventoryCount\InventoryCountReconciler;
use App\Application\InventoryCount\Query\GetInventoryCount;
use App\Application\InventoryCount\Query\InventoryCountQueryHandler;
use App\Domain\Audit\AuditAction;
use App\Domain\Exception\ValidationException;
use App\Domain\InventoryCount\InventoryCountItem;
use App\Domain\InventoryCount\InventoryCountItemCategory as Category;
use App\Domain\InventoryCount\InventoryCountStatus;
use App\Domain\InventoryCount\InventoryUnitSnapshot;
use App\Domain\InventoryNumber\InventoryNumber;
use App\Domain\InventoryNumber\InventoryNumberRepositoryInterface;
use App\Domain\InventoryNumber\RetirementType;
use App\Domain\Rental\RentalIssuedItem;
use App\Domain\Warehouse\Warehouse;
use App\Domain\Warehouse\WarehouseRepositoryInterface;
use Codeception\Test\Unit;
use DateTimeImmutable;
use Tests\Support\Fakes\FakeInventoryCountReadModel;
use Tests\Support\Fakes\InMemoryAuditLogRepository;
use Tests\Support\Fakes\InMemoryInventoryCountRepository;
use Tests\Support\Fakes\InMemoryRentalIssuedItemRepository;

/** Inventory counts (migration 202): start, scan, close, write off, relocate, reinstate. */
final class InventoryCountModuleTest extends Unit
{
    private InMemoryInventoryCountRepository $counts;
    private FakeInventoryCountReadModel $readModel;
    private InMemoryRentalIssuedItemRepository $issuedItems;
    private InMemoryAuditLogRepository $auditLog;
    private AuditLogger $audit;
    /** @var array<string, InventoryNumber> */
    private array $units = [];
    private InventoryCountActor $actor;

    protected function _before(): void
    {
        $this->counts = new InMemoryInventoryCountRepository();
        $this->readModel = new FakeInventoryCountReadModel();
        $this->issuedItems = new InMemoryRentalIssuedItemRepository();
        $this->auditLog = new InMemoryAuditLogRepository();
        $this->audit = new AuditLogger($this->auditLog);
        $this->actor = new InventoryCountActor('user-1', 'Erika Muster');
        $this->units = [];

        $now = new DateTimeImmutable();
        foreach (['u1' => 'MIK-0001', 'u2' => 'MIK-0002', 'u3' => 'MIK-0003', 'u4' => 'MIK-0004'] as $id => $number) {
            $this->units[$id] = new InventoryNumber($id, 'a1', $number, new DateTimeImmutable('2024-01-15'), null, null, '500.00', null, null, $now, $now, warehouseId: 'w1');
        }
        $this->units['u4']->warehouseId = 'w2';
        $this->syncReadModel();
    }

    public function testOnlyOneOpenCountPerWarehouse(): void
    {
        $id = $this->start();
        $count = $this->counts->findById($id);
        self::assertNotNull($count);
        self::assertSame('Hauptlager', $count->warehouseName);
        self::assertSame(12, $count->notSeenMonths, 'global default');
        self::assertSame([AuditAction::CREATED], $this->actions());

        $this->expectValidation(fn () => $this->start());

        $this->finishHandler()->handle(new CancelInventoryCount($id, $this->actor));
        self::assertSame(InventoryCountStatus::Abgebrochen, $this->counts->findById($id)?->status);
        self::assertNotSame($id, $this->start('6'), 'a new count can be started after cancelling');
    }

    public function testInvalidMonthsAreRejected(): void
    {
        $this->expectValidation(fn () => $this->start('0'));
        $this->expectValidation(fn () => $this->start('abc'));
    }

    public function testScansGiveFeedbackAndResubmittedQueueIsIdempotent(): void
    {
        $id = $this->start();
        $handler = $this->scanHandler();

        $results = $handler->handle(new RecordInventoryScans($id, [
            ['code' => ' mik-0001 ', 'client_id' => 'client-0001'],
            ['code' => 'MIK-0004', 'client_id' => 'client-0002'],
            ['code' => 'FREMD-1', 'client_id' => 'client-0003'],
            ['code' => ''],
        ], $this->actor));

        self::assertCount(3, $results);
        self::assertSame(Category::Found->value, $results[0]->category);
        self::assertSame(Category::WrongLocation->value, $results[1]->category);
        self::assertStringContainsString('Lager w2', $results[1]->message);
        self::assertSame(Category::Unknown->value, $results[2]->category);

        // The offline queue is sent again (e.g. response lost): nothing is counted twice.
        $again = $handler->handle(new RecordInventoryScans($id, [['code' => 'MIK-0001', 'client_id' => 'client-0001']], $this->actor));
        self::assertTrue($again[0]->duplicate);
        self::assertCount(3, $this->counts->findScans($id));
        self::assertSame('Erika Muster', $this->counts->findScans($id)[0]->userName);
    }

    public function testScansAfterClosingAreRefused(): void
    {
        $id = $this->start();
        $this->finishHandler()->handle(new CloseInventoryCount($id, $this->actor));

        $this->expectValidation(fn () => $this->scanHandler()->handle(new RecordInventoryScans($id, [['code' => 'MIK-0001']], $this->actor)));
    }

    public function testClosingFreezesTheReconciliation(): void
    {
        $id = $this->start();
        $this->scanHandler()->handle(new RecordInventoryScans($id, [['code' => 'MIK-0001'], ['code' => 'MIK-0004']], $this->actor));

        $live = $this->queryHandler()->handle(new GetInventoryCount($id));
        self::assertTrue($live->live);

        $this->finishHandler()->handle(new CloseInventoryCount($id, $this->actor));
        $count = $this->counts->findById($id);
        self::assertSame(InventoryCountStatus::Abgeschlossen, $count?->status);
        self::assertSame('Erika Muster', $count?->closedByName);

        // Later changes of the units do not change a closed count.
        $this->units['u2']->warehouseId = 'w2';
        $this->syncReadModel();
        $detail = $this->queryHandler()->handle(new GetInventoryCount($id));
        self::assertFalse($detail->live);
        self::assertSame(1, $detail->counts()[Category::Found->value]);
        self::assertSame(2, $detail->counts()[Category::Missing->value]);
        self::assertSame(1, $detail->counts()[Category::WrongLocation->value]);
        self::assertSame(AuditAction::CLOSED, $this->lastAction());
    }

    public function testWriteOffRetiresMissingUnitsAsLostAndRefusesIssuedOnes(): void
    {
        $id = $this->start();
        $this->scanHandler()->handle(new RecordInventoryScans($id, [['code' => 'MIK-0001']], $this->actor));
        $this->finishHandler()->handle(new CloseInventoryCount($id, $this->actor));
        $missing = $this->items($id, Category::Missing);
        self::assertCount(2, $missing);

        // u3 has been issued to an event in the meantime: refused, u2 is written off.
        $this->issuedItems->save(new RentalIssuedItem('i1', 'r1', 'a1', 'u3', new DateTimeImmutable()));
        $result = $this->resolveHandler()->handle(new ResolveInventoryCountItems($id, ResolveInventoryCountItems::ACTION_WRITE_OFF, array_map(static fn ($i) => $i->id, $missing), $this->actor, '2026-12-11'));

        self::assertSame(1, $result->done);
        self::assertCount(1, $result->errors);
        self::assertStringContainsString('MIK-0003', $result->errors[0]);
        $u2 = $this->units['u2'];
        self::assertTrue($u2->isRetired());
        self::assertSame('2026-12-11', $u2->retiredAt?->format('Y-m-d'));
        self::assertSame(RetirementType::Verloren, $u2->retirementType);
        self::assertSame($id, $u2->retiredInventoryCountId);
        self::assertStringContainsString('nicht auffindbar', (string) $u2->retiredReason);
        self::assertFalse($this->units['u3']->isRetired());

        $resolved = array_values(array_filter($this->items($id, Category::Missing), static fn (InventoryCountItem $i) => $i->isResolved()));
        self::assertCount(1, $resolved);
        self::assertSame(InventoryCountItem::RESOLVED_WRITTEN_OFF, $resolved[0]->resolution);
        self::assertContains(AuditAction::RETIRED, $this->actions());

        // Already resolved rows cannot be resolved twice.
        $this->expectValidation(fn () => $this->resolveHandler()->handle(new ResolveInventoryCountItems($id, ResolveInventoryCountItems::ACTION_WRITE_OFF, [$resolved[0]->id], $this->actor)));
    }

    public function testActionsNeedAClosedCountAndMatchingCategory(): void
    {
        $id = $this->start();
        $this->expectValidation(fn () => $this->resolveHandler()->handle(new ResolveInventoryCountItems($id, ResolveInventoryCountItems::ACTION_WRITE_OFF, ['x'], $this->actor)));

        $this->finishHandler()->handle(new CloseInventoryCount($id, $this->actor));
        $missing = $this->items($id, Category::Missing);
        // Relocating is not offered for missing units.
        $this->expectValidation(fn () => $this->resolveHandler()->handle(new ResolveInventoryCountItems($id, ResolveInventoryCountItems::ACTION_RELOCATE, [$missing[0]->id], $this->actor)));
    }

    public function testRelocateAssignsWrongLocationAndUnassignedUnitsToTheWarehouse(): void
    {
        $this->units['u3']->warehouseId = null;
        $this->syncReadModel();
        $id = $this->start();
        $this->scanHandler()->handle(new RecordInventoryScans($id, [['code' => 'MIK-0004'], ['code' => 'MIK-0003']], $this->actor));
        $this->finishHandler()->handle(new CloseInventoryCount($id, $this->actor));

        $rows = array_merge($this->items($id, Category::WrongLocation), $this->items($id, Category::NoWarehouse));
        self::assertCount(2, $rows);
        $result = $this->resolveHandler()->handle(new ResolveInventoryCountItems($id, ResolveInventoryCountItems::ACTION_RELOCATE, array_map(static fn ($i) => $i->id, $rows), $this->actor));

        self::assertSame(2, $result->done);
        self::assertSame('w1', $this->units['u4']->warehouseId);
        self::assertSame('w1', $this->units['u3']->warehouseId);
        self::assertSame(InventoryCountItem::RESOLVED_RELOCATED, $this->items($id, Category::WrongLocation)[0]->resolution);
        self::assertSame(InventoryCountItem::RESOLVED_ASSIGNED, $this->items($id, Category::NoWarehouse)[0]->resolution);
    }

    public function testReappearedUnitCanBeReinstated(): void
    {
        $unit = $this->units['u2'];
        $unit->retiredAt = new DateTimeImmutable('2026-03-01');
        $unit->retirementType = RetirementType::Verloren;
        $unit->retiredReason = 'Inventur: nicht auffindbar';
        $this->syncReadModel();

        $id = $this->start();
        $this->scanHandler()->handle(new RecordInventoryScans($id, [['code' => 'MIK-0002']], $this->actor));
        $this->finishHandler()->handle(new CloseInventoryCount($id, $this->actor));
        $rows = $this->items($id, Category::Reappeared);
        self::assertCount(1, $rows);

        $this->resolveHandler()->handle(new ResolveInventoryCountItems($id, ResolveInventoryCountItems::ACTION_REINSTATE, [$rows[0]->id], $this->actor));

        self::assertFalse($unit->isRetired());
        self::assertNull($unit->retirementType);
        self::assertNull($unit->retiredReason);
        self::assertSame(InventoryCountItem::RESOLVED_REINSTATED, $this->items($id, Category::Reappeared)[0]->resolution);
        self::assertSame(AuditAction::UNRETIRED, $this->lastAction());
    }

    private function start(?string $months = null): string
    {
        $warehouses = $this->createMock(WarehouseRepositoryInterface::class);
        $warehouses->method('findById')->willReturnCallback(static fn (string $id) => $id === 'w1'
            ? new Warehouse('w1', 'Hauptlager', 'Str. 1', '12345', 'Stadt', null, null, null, null, new DateTimeImmutable(), new DateTimeImmutable())
            : null);

        return (new StartInventoryCountHandler($this->counts, $warehouses, $this->audit))->handle(new StartInventoryCount('w1', $months, null, $this->actor));
    }

    private function scanHandler(): RecordInventoryScansHandler
    {
        return new RecordInventoryScansHandler($this->counts, $this->readModel);
    }

    private function finishHandler(): FinishInventoryCountHandler
    {
        return new FinishInventoryCountHandler($this->counts, new InventoryCountReconciler($this->counts, $this->readModel), $this->audit);
    }

    private function queryHandler(): InventoryCountQueryHandler
    {
        return new InventoryCountQueryHandler($this->counts, $this->readModel, new InventoryCountReconciler($this->counts, $this->readModel));
    }

    private function resolveHandler(): ResolveInventoryCountItemsHandler
    {
        $units = $this->unitRepository();

        return new ResolveInventoryCountItemsHandler(
            $this->counts,
            $units,
            new RetireInventoryNumberHandler($units, $this->issuedItems, $this->audit),
            new UnretireInventoryNumberHandler($units, $this->audit),
            $this->audit,
        );
    }

    /** @return InventoryCountItem[] */
    private function items(string $countId, Category $category): array
    {
        return array_values(array_filter($this->counts->findItems($countId), static fn (InventoryCountItem $i) => $i->category === $category));
    }

    private function unitRepository(): InventoryNumberRepositoryInterface
    {
        $repository = $this->createMock(InventoryNumberRepositoryInterface::class);
        $repository->method('findById')->willReturnCallback(fn (string $id) => $this->units[$id] ?? null);
        $repository->method('save')->willReturnCallback(function (InventoryNumber $unit): void {
            $this->units[$unit->id] = $unit;
            $this->syncReadModel();
        });

        return $repository;
    }

    private function syncReadModel(): void
    {
        $this->readModel->units = [];
        foreach ($this->units as $unit) {
            $this->readModel->put(new InventoryUnitSnapshot(
                $unit->id,
                $unit->number,
                $unit->articleId,
                'Funkmikrofon',
                $unit->warehouseId,
                $unit->warehouseId !== null ? 'Lager ' . $unit->warehouseId : null,
                $unit->isRetired(),
                false,
                $this->issuedItems->isInventoryNumberIssued($unit->id),
                false,
                new DateTimeImmutable('2025-01-01'),
            ));
        }
    }

    /** @return string[] */
    private function actions(): array
    {
        return array_values(array_map(static fn (array $row) => (string) $row['action'], $this->auditLog->rows));
    }

    private function lastAction(): ?string
    {
        $actions = $this->actions();

        return $actions === [] ? null : end($actions);
    }

    private function expectValidation(callable $callback): void
    {
        try {
            $callback();
            self::fail('expected ValidationException');
        } catch (ValidationException) {
            self::assertTrue(true);
        }
    }
}
