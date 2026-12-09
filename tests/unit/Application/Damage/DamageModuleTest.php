<?php

declare(strict_types=1);

namespace Tests\Unit\Application\Damage;

use App\Application\Damage\Command\ChangeDamageStatus;
use App\Application\Damage\Command\ChangeDamageStatusHandler;
use App\Application\Damage\Command\CreateDamageInvoice;
use App\Application\Damage\Command\CreateDamageInvoiceHandler;
use App\Application\Damage\Command\ReportDamage;
use App\Application\Damage\Command\ReportDamageHandler;
use App\Application\Damage\Command\RetireInventoryNumber;
use App\Application\Damage\Command\RetireInventoryNumberHandler;
use App\Application\Damage\DamageIssueGate;
use App\Application\Damage\DamageLabels;
use App\Application\Damage\TotalLossValue;
use App\Application\Rental\Command\ReturnRentalItem;
use App\Application\Rental\Command\ReturnRentalItemHandler;
use App\Domain\Article\ArticleRepositoryInterface;
use App\Domain\Customer\CustomerRepositoryInterface;
use App\Domain\Damage\Damage;
use App\Domain\Damage\DamageLiability;
use App\Domain\Damage\DamageSettings;
use App\Domain\Damage\DamageStatus;
use App\Domain\Damage\ReplacementValueRepositoryInterface;
use App\Domain\Exception\ValidationException;
use App\Domain\InventoryNumber\InventoryNumber;
use App\Domain\InventoryNumber\InventoryNumberRepositoryInterface;
use App\Domain\Invoice\InvoiceKind;
use App\Domain\Invoice\InvoiceStatus;
use App\Domain\Manufacturer\ManufacturerRepositoryInterface;
use App\Domain\Rental\Rental;
use App\Domain\Rental\RentalIssuedItem;
use App\Domain\Rma\Rma;
use App\Domain\Rma\RmaKind;
use App\Domain\Rma\RmaRepositoryInterface;
use Codeception\Test\Unit;
use DateTimeImmutable;
use Tests\Support\Fakes\InMemoryDamageRepository;
use Tests\Support\Fakes\InMemoryDamageSettingsRepository;
use Tests\Support\Fakes\InMemoryInvoiceRepository;
use Tests\Support\Fakes\InMemoryRentalIssuedItemRepository;
use Tests\Support\Fakes\InMemoryRentalRepository;

/** Damage module (migration 192): reporting, status rules, damage invoice, issue gate, retirement. */
final class DamageModuleTest extends Unit
{
    private InMemoryDamageRepository $damages;
    private InMemoryDamageSettingsRepository $settings;
    private InMemoryRentalRepository $rentals;
    private InMemoryRentalIssuedItemRepository $issuedItems;
    private InMemoryInvoiceRepository $invoices;
    /** @var array<string, InventoryNumber> */
    private array $units = [];
    /** @var array<string, Rma> */
    private array $rmas = [];

    protected function _before(): void
    {
        $this->damages = new InMemoryDamageRepository();
        $this->settings = new InMemoryDamageSettingsRepository();
        $this->rentals = new InMemoryRentalRepository();
        $this->issuedItems = new InMemoryRentalIssuedItemRepository();
        $this->invoices = new InMemoryInvoiceRepository();
        $this->units = [];
        $this->rmas = [];

        $now = new DateTimeImmutable();
        $this->rentals->save(new Rental('r1', 'c1', new DateTimeImmutable('2026-12-01'), new DateTimeImmutable('2026-12-03'), 'Stadtfest', 'Marktplatz', null, 3, $now, $now));
        $this->units['u1'] = new InventoryNumber('u1', 'a1', 'MIK-0001', null, null, null, null, null, null, $now, $now);
        $this->issuedItems->save(new RentalIssuedItem('i1', 'r1', 'a1', 'u1', $now));
    }

    public function testReportFromIssuedItemTakesRentalCustomerAndUnit(): void
    {
        $id = $this->reportHandler()->handle(new ReportDamage(null, null, 'i1', 'Gehäuse eingedrückt'));

        $damage = $this->damages->findById($id);
        self::assertNotNull($damage);
        self::assertSame('r1', $damage->rentalId);
        self::assertSame('c1', $damage->customerId);
        self::assertSame('u1', $damage->inventoryNumberId);
        self::assertSame('a1', $damage->articleId);
        self::assertSame(DamageStatus::Gemeldet, $damage->status);
        self::assertSame(DamageLiability::Kunde, $damage->liability);
        self::assertTrue($damage->blocksUnit, 'blocks the unit by default');
    }

    public function testInternalDamageNeedsUnitAndCannotBeChargedToCustomer(): void
    {
        try {
            $this->reportHandler()->handle(new ReportDamage(null, null, null, 'Kratzer', liability: 'kunde'));
            self::fail('expected ValidationException');
        } catch (ValidationException $e) {
            self::assertArrayHasKey('inventory_number', $e->errors());
        }

        try {
            $this->reportHandler()->handle(new ReportDamage(null, 'u1', null, 'Kratzer', liability: 'kunde'));
            self::fail('expected ValidationException');
        } catch (ValidationException $e) {
            self::assertArrayHasKey('liability', $e->errors());
        }

        $id = $this->reportHandler()->handle(new ReportDamage(null, 'u1', null, 'Kratzer'));
        self::assertSame(DamageLiability::Intern, $this->damages->findById($id)?->liability);
    }

    public function testBlockUnitFollowsSettingWhenNotGiven(): void
    {
        $this->settings->save(new DamageSettings(blockUnitDefault: false));

        $id = $this->reportHandler()->handle(new ReportDamage('r1', 'u1', null, 'Kratzer'));
        self::assertFalse($this->damages->findById($id)?->blocksUnit);
    }

    public function testTotalLossSuggestsReplacementValue(): void
    {
        $id = $this->reportHandler('420.00')->handle(new ReportDamage('r1', 'u1', null, 'Verloren', isTotalLoss: true));

        self::assertSame('420.00', $this->damages->findById($id)?->estimatedAmount);
    }

    public function testAssessingCustomerDamageRequiresAmount(): void
    {
        $damage = $this->damage();
        $handler = new ChangeDamageStatusHandler($this->damages, $this->invoices);

        try {
            $handler->handle(new ChangeDamageStatus($damage->id, 'bewertet'));
            self::fail('expected ValidationException');
        } catch (ValidationException $e) {
            self::assertArrayHasKey('status', $e->errors());
        }

        $damage->estimatedAmount = '80.00';
        $handler->handle(new ChangeDamageStatus($damage->id, 'bewertet'));
        self::assertSame(DamageStatus::Bewertet, $damage->status);
    }

    public function testDiscardingNeedsReasonAndIsNotPossibleAfterBilling(): void
    {
        $damage = $this->damage();
        $handler = new ChangeDamageStatusHandler($this->damages, $this->invoices);

        $this->expectValidation(fn () => $handler->handle(new ChangeDamageStatus($damage->id, 'verworfen', ' ')));

        $handler->handle(new ChangeDamageStatus($damage->id, 'verworfen', 'War schon vorher so'));
        self::assertSame(DamageStatus::Verworfen, $damage->status);
        self::assertSame('War schon vorher so', $damage->discardReason);

        $billed = $this->damage(status: DamageStatus::Abgerechnet, amount: '50.00');
        $billed->invoiceId = 'inv1';
        $this->expectValidation(fn () => $handler->handle(new ChangeDamageStatus($billed->id, 'verworfen', 'Grund')));
        // "abgerechnet" is only set by the damage invoice
        $this->expectValidation(fn () => $handler->handle(new ChangeDamageStatus($this->damage(status: DamageStatus::Bewertet, amount: '5.00')->id, 'abgerechnet')));
    }

    public function testDamageInvoiceIsNotTaxableByDefaultAndMarksDamagesAsBilled(): void
    {
        $billable = $this->damage(status: DamageStatus::Bewertet, amount: '80.50');
        $second = $this->damage(status: DamageStatus::Bewertet, amount: '19.50');

        $invoiceId = $this->invoiceHandler()->handle(new CreateDamageInvoice('r1', [$billable->id, $second->id]));

        $invoice = $this->invoices->findById($invoiceId);
        self::assertNotNull($invoice);
        self::assertSame(InvoiceKind::Damage, $invoice->kind);
        self::assertTrue($invoice->notTaxable);
        self::assertSame(InvoiceStatus::Draft, $invoice->status);
        self::assertSame('c1', $invoice->customerId);
        self::assertSame('r1', $invoice->sourceRentalId);
        self::assertFalse($invoice->accessoryFlatRateEnabled);
        self::assertSame('0.00', $invoice->effectiveVatRatePercent('19.00'));

        $items = $this->invoices->findFreeTextItemsByInvoice($invoiceId);
        self::assertCount(2, $items);
        self::assertSame('80.50', $items[0]->unitPrice);
        self::assertStringStartsWith('Schaden: ', $items[0]->description);

        self::assertSame(DamageStatus::Abgerechnet, $billable->status);
        self::assertSame($invoiceId, $billable->invoiceId);
    }

    public function testDamageInvoiceIsTaxableWhenSwitchedOn(): void
    {
        $this->settings->save(new DamageSettings(invoiceTaxable: true));
        $invoiceId = $this->invoiceHandler()->handle(new CreateDamageInvoice('r1', [$this->damage(status: DamageStatus::Bewertet, amount: '10.00')->id]));

        self::assertFalse($this->invoices->findById($invoiceId)?->notTaxable);
        self::assertSame('19.00', $this->invoices->findById($invoiceId)?->effectiveVatRatePercent('19.00'));
    }

    public function testDamageInvoiceRejectsUnassessedOrInternalDamages(): void
    {
        $handler = $this->invoiceHandler();
        $this->expectValidation(fn () => $handler->handle(new CreateDamageInvoice('r1', [$this->damage(amount: '10.00')->id])));

        $goodwill = $this->damage(status: DamageStatus::Bewertet, amount: '10.00');
        $goodwill->liability = DamageLiability::Kulanz;
        $this->expectValidation(fn () => $handler->handle(new CreateDamageInvoice('r1', [$goodwill->id])));

        $this->expectValidation(fn () => $handler->handle(new CreateDamageInvoice('r1', [])));
        self::assertSame([], $this->invoices->invoices);
    }

    public function testCancelledDamageInvoiceAllowsReassessment(): void
    {
        $damage = $this->damage(status: DamageStatus::Bewertet, amount: '10.00');
        $invoiceId = $this->invoiceHandler()->handle(new CreateDamageInvoice('r1', [$damage->id]));
        $handler = new ChangeDamageStatusHandler($this->damages, $this->invoices);

        $this->expectValidation(fn () => $handler->handle(new ChangeDamageStatus($damage->id, 'bewertet')));

        $this->invoices->findById($invoiceId)->status = InvoiceStatus::Cancelled;
        $handler->handle(new ChangeDamageStatus($damage->id, 'bewertet'));
        self::assertSame(DamageStatus::Bewertet, $damage->status);
        self::assertNull($damage->invoiceId);
    }

    public function testGateBlocksRetiredUnitsAndOpenBlockingDamages(): void
    {
        $gate = new DamageIssueGate($this->damages, $this->rmaRepository());
        $unit = $this->units['u1'];
        $gate->assertIssuable($unit);

        $damage = $this->damage();
        $this->expectValidation(fn () => $gate->assertIssuable($unit));

        // a closed RMA (repaired unit back) lifts the block
        $now = new DateTimeImmutable();
        $this->rmas['rma1'] = new Rma('rma1', 'u1', RmaKind::Extern, null, null, null, $now, null, null, null, $now, $now);
        $damage->rmaId = 'rma1';
        $this->expectValidation(fn () => $gate->assertIssuable($unit));
        $this->rmas['rma1']->returnedAt = $now;
        $gate->assertIssuable($unit);

        // done damages never block
        $other = $this->damage();
        $other->status = DamageStatus::Erledigt;
        $gate->assertIssuable($unit);

        $unit->retiredAt = new DateTimeImmutable('2026-12-05');
        $this->expectValidation(fn () => $gate->assertIssuable($unit));
    }

    public function testRetireIsRefusedWhileUnitIsIssued(): void
    {
        $handler = new RetireInventoryNumberHandler($this->unitRepository(), $this->issuedItems);

        $this->expectValidation(fn () => $handler->handle(new RetireInventoryNumber('u1', null, 'Totalschaden')));

        $this->issuedItems->findById('i1')->returnedAt = new DateTimeImmutable();
        $handler->handle(new RetireInventoryNumber('u1', '2026-12-05', 'Totalschaden'));
        self::assertSame('2026-12-05', $this->units['u1']->retiredAt?->format('Y-m-d'));
        self::assertSame('Totalschaden', $this->units['u1']->retiredReason);
        self::assertTrue($this->units['u1']->isRetired());
    }

    public function testFailedReturnTestReportsDamageAndOnlyCreatesRmaWhenAsked(): void
    {
        $rmas = $this->rmaRepository();
        $handler = new ReturnRentalItemHandler($this->issuedItems, $this->rentals, $rmas, $this->damages, $this->settings);

        $damageId = $handler->handle(new ReturnRentalItem('i1', false, damageDescription: 'Kein Ton', blockUnit: true));

        $damage = $this->damages->findById((string) $damageId);
        self::assertNotNull($damage);
        self::assertSame('Kein Ton', $damage->description);
        self::assertSame('c1', $damage->customerId);
        self::assertNull($damage->rmaId);
        self::assertSame([], $this->rmas);

        $this->issuedItems->save(new RentalIssuedItem('i2', 'r1', 'a1', 'u1', new DateTimeImmutable()));
        $damageId = $handler->handle(new ReturnRentalItem('i2', false, rmaKind: 'eigenreparatur'));
        $rmaId = $this->damages->findById((string) $damageId)?->rmaId;
        self::assertNotNull($rmaId);
        self::assertSame(RmaKind::Eigenreparatur, $this->rmas[$rmaId]->kind);
    }

    public function testPassedReturnTestReportsNothing(): void
    {
        $handler = new ReturnRentalItemHandler($this->issuedItems, $this->rentals, $this->rmaRepository(), $this->damages, $this->settings);

        self::assertNull($handler->handle(new ReturnRentalItem('i1', true)));
        self::assertSame([], $this->damages->all());
    }

    private function reportHandler(?string $replacementValue = null): ReportDamageHandler
    {
        $articles = $this->createMock(ArticleRepositoryInterface::class);
        $replacementValues = $this->createMock(ReplacementValueRepositoryInterface::class);
        $replacementValues->method('forArticle')->willReturn($replacementValue);

        return new ReportDamageHandler(
            $this->damages,
            $this->settings,
            $this->rentals,
            $this->issuedItems,
            $this->unitRepository(),
            new TotalLossValue($this->unitRepository(), $articles, $replacementValues),
        );
    }

    private function invoiceHandler(): CreateDamageInvoiceHandler
    {
        $labels = new DamageLabels(
            $this->createMock(ArticleRepositoryInterface::class),
            $this->createMock(ManufacturerRepositoryInterface::class),
            $this->unitRepository(),
            $this->createMock(CustomerRepositoryInterface::class),
            $this->rentals,
        );

        return new CreateDamageInvoiceHandler($this->damages, $this->rentals, $this->invoices, $this->settings, $labels);
    }

    private function unitRepository(): InventoryNumberRepositoryInterface
    {
        $repository = $this->createMock(InventoryNumberRepositoryInterface::class);
        $repository->method('findById')->willReturnCallback(fn (string $id) => $this->units[$id] ?? null);
        $repository->method('save')->willReturnCallback(function (InventoryNumber $unit): void {
            $this->units[$unit->id] = $unit;
        });

        return $repository;
    }

    private function rmaRepository(): RmaRepositoryInterface
    {
        $repository = $this->createMock(RmaRepositoryInterface::class);
        $repository->method('findById')->willReturnCallback(fn (string $id) => $this->rmas[$id] ?? null);
        $repository->method('save')->willReturnCallback(function (Rma $rma): void {
            $this->rmas[$rma->id] = $rma;
        });

        return $repository;
    }

    private function damage(DamageStatus $status = DamageStatus::Gemeldet, ?string $amount = null): Damage
    {
        static $counter = 0;
        $counter++;
        $now = new DateTimeImmutable();
        $damage = new Damage(
            'd' . $counter,
            'r1',
            'c1',
            'a1',
            'u1',
            'i1',
            'Schaden ' . $counter,
            null,
            $status,
            DamageLiability::Kunde,
            false,
            $amount,
            null,
            true,
            null,
            null,
            null,
            null,
            $now,
            null,
            $now,
            $now,
        );
        $this->damages->save($damage);

        return $damage;
    }

    private function expectValidation(callable $callback): void
    {
        try {
            $callback();
        } catch (ValidationException) {
            self::assertTrue(true);

            return;
        }
        self::fail('expected ValidationException');
    }
}
