<?php

declare(strict_types=1);

namespace Tests\Unit\Application\Damage;

use App\Application\Damage\AccessoryDamages;
use App\Application\Damage\Command\ChangeDamageStatus;
use App\Application\Damage\Command\ChangeDamageStatusHandler;
use App\Application\Damage\Command\EmailMissingAccessories;
use App\Application\Damage\Command\EmailMissingAccessoriesHandler;
use App\Application\Damage\Command\RecordAccessoryReturn;
use App\Application\Damage\Command\RecordAccessoryReturnHandler;
use App\Application\Damage\Command\UpdateDamage;
use App\Application\Damage\Command\UpdateDamageHandler;
use App\Application\Damage\DamageLabels;
use App\Application\Mail\EmailTemplateRenderer;
use App\Application\Rental\Command\ReturnRentalItem;
use App\Application\Rental\Command\ReturnRentalItemHandler;
use App\Application\Rental\Command\UndoReturnRentalItem;
use App\Application\Rental\Command\UndoReturnRentalItemHandler;
use App\Domain\Article\ArticleAccessory;
use App\Domain\Article\ArticleAccessoryRepositoryInterface;
use App\Domain\Article\ArticleRepositoryInterface;
use App\Domain\Customer\CustomerRepositoryInterface;
use App\Domain\Damage\Damage;
use App\Domain\Damage\DamageFilter;
use App\Domain\Damage\DamageSettings;
use App\Domain\Damage\DamageStatus;
use App\Domain\Exception\ValidationException;
use App\Domain\InventoryNumber\InventoryNumberRepositoryInterface;
use App\Domain\Mail\EmailTemplate;
use App\Domain\Mail\EmailTemplateKey;
use App\Domain\Mail\EmailTemplateRepositoryInterface;
use App\Domain\Mail\MailCategory;
use App\Domain\Manufacturer\ManufacturerRepositoryInterface;
use App\Domain\Rental\Rental;
use App\Domain\Rental\RentalIssuedItem;
use App\Domain\Rma\Rma;
use App\Domain\Rma\RmaRepositoryInterface;
use App\Domain\Rma\RmaStatus;
use App\Infrastructure\FileStorage\LocalFileStorage;
use App\Infrastructure\Mail\MailerInterface;
use Codeception\Test\Unit;
use DateTimeImmutable;
use Tests\Support\Fakes\InMemoryCompanySettingsRepository;
use Tests\Support\Fakes\InMemoryDamageRepository;
use Tests\Support\Fakes\InMemoryDamageSettingsRepository;
use Tests\Support\Fakes\InMemoryInvoiceRepository;
use Tests\Support\Fakes\InMemoryRentalIssuedItemRepository;
use Tests\Support\Fakes\InMemoryRentalRepository;

/** Missing accessories with quantities at return (migration 209). */
final class MissingAccessoriesTest extends Unit
{
    private InMemoryDamageRepository $damages;
    private InMemoryDamageSettingsRepository $settings;
    private InMemoryRentalRepository $rentals;
    private InMemoryRentalIssuedItemRepository $issuedItems;
    /** @var array<string, ArticleAccessory> */
    private array $accessories = [];
    /** @var array<string, Rma> */
    private array $rmas = [];
    private AccessoryDamages $service;

    protected function _before(): void
    {
        $this->damages = new InMemoryDamageRepository();
        $this->settings = new InMemoryDamageSettingsRepository();
        $this->rentals = new InMemoryRentalRepository();
        $this->issuedItems = new InMemoryRentalIssuedItemRepository();
        $this->accessories = [];
        $this->rmas = [];

        $now = new DateTimeImmutable();
        $this->rentals->save(new Rental('r1', 'c1', new DateTimeImmutable('2026-12-01'), new DateTimeImmutable('2026-12-03'), 'Stadtfest', 'Marktplatz', null, 3, $now, $now));
        $this->issuedItems->save(new RentalIssuedItem('i1', 'r1', 'a1', 'u1', $now));
        $this->accessories['cable'] = new ArticleAccessory('cable', 'a1', 2, 'Netzkabel', $now, $now, '12.50');
        $this->accessories['bag'] = new ArticleAccessory('bag', 'a1', 1, 'Tasche', $now, $now);

        $this->service = new AccessoryDamages($this->accessoryRepository(), $this->damages, $this->rmaRepository(), $this->settings);
    }

    public function testMissingPiecesBecomeProvisionalDamageWithReplacementValue(): void
    {
        $this->returnHandler()->handle(new ReturnRentalItem('i1', true, accessoryReturns: ['cable' => ['returned' => '1'], 'bag' => ['returned' => '1']]));

        $damage = $this->onlyDamage();
        self::assertSame('Zubehör fehlt: 1× Netzkabel', $damage->title);
        self::assertSame(DamageStatus::Vorlaeufig, $damage->status);
        self::assertSame('12.50', $damage->estimatedAmount);
        self::assertSame('12.50', $damage->accessoryUnitValue);
        self::assertSame(1, $damage->accessoryQuantity);
        self::assertSame('cable', $damage->accessoryId);
        self::assertSame('c1', $damage->customerId);
        self::assertSame('u1', $damage->inventoryNumberId);
        self::assertSame('i1', $damage->issuedItemId);
        self::assertFalse($damage->blocksUnit, 'not blocked by default');
        self::assertNull($damage->rmaId);
        self::assertSame((new DateTimeImmutable('today'))->modify('+14 days')->format('Y-m-d'), $damage->accessoryReturnDeadline?->format('Y-m-d'));
        self::assertTrue($damage->status->isOpen());
        self::assertFalse($damage->isBillable(), 'provisional damages are not billable');
        self::assertNotNull($this->issuedItems->findById('i1')?->returnedAt);
    }

    public function testDefinitiveDamageIsAssessedWhenValueKnownAndReportedOtherwise(): void
    {
        $this->settings->save(new DamageSettings(accessoryReturnDays: 7));
        $this->returnHandler()->handle(new ReturnRentalItem(
            'i1',
            true,
            accessoryReturns: ['cable' => ['returned' => '0', 'unit_value' => '9,90'], 'bag' => ['returned' => '0']],
            accessoryProvisional: false,
            accessoryBlockUnit: true,
        ));

        $byAccessory = [];
        foreach ($this->damages->all() as $damage) {
            $byAccessory[(string) $damage->accessoryId] = $damage;
        }
        self::assertCount(2, $byAccessory);
        self::assertSame(DamageStatus::Bewertet, $byAccessory['cable']->status);
        self::assertSame('19.80', $byAccessory['cable']->estimatedAmount, 'overridden value per piece × 2');
        self::assertTrue($byAccessory['cable']->isBillable());
        self::assertTrue($byAccessory['cable']->blocksUnit);
        self::assertNull($byAccessory['cable']->accessoryReturnDeadline);
        self::assertSame(DamageStatus::Gemeldet, $byAccessory['bag']->status, 'no replacement value, needs an assessment');
        self::assertNull($byAccessory['bag']->estimatedAmount);
    }

    public function testCompleteOrUnlistedAccessoriesCreateNothing(): void
    {
        $this->returnHandler()->handle(new ReturnRentalItem('i1', true, accessoryReturns: ['cable' => ['returned' => '2']]));

        self::assertSame([], $this->damages->all());
    }

    public function testInvalidQuantityIsRefusedBeforeTheReturnIsSaved(): void
    {
        foreach (['3', '-1', 'zwei'] as $returned) {
            try {
                $this->returnHandler()->handle(new ReturnRentalItem('i1', true, accessoryReturns: ['cable' => ['returned' => $returned]]));
                self::fail('expected ValidationException for ' . $returned);
            } catch (ValidationException $e) {
                self::assertArrayHasKey('accessory_cable', $e->errors());
            }
        }
        self::assertNull($this->issuedItems->findById('i1')?->returnedAt);
        self::assertSame([], $this->damages->all());
    }

    public function testFunctionTestAndAccessoriesAreIndependent(): void
    {
        $damageId = $this->returnHandler()->handle(new ReturnRentalItem('i1', false, accessoryReturns: ['bag' => ['returned' => '0']]));

        self::assertIsString($damageId);
        self::assertCount(2, $this->damages->all());
        self::assertFalse($this->damages->findById($damageId)?->isAccessoryDamage());
    }

    public function testOneRmaPerUnitIsClosedWhenEverythingIsDelivered(): void
    {
        $this->returnHandler()->handle(new ReturnRentalItem(
            'i1',
            true,
            accessoryReturns: ['cable' => ['returned' => '0'], 'bag' => ['returned' => '0']],
            accessoryRmaKind: 'eigenreparatur',
        ));
        self::assertCount(1, $this->rmas);
        $rma = array_values($this->rmas)[0];
        foreach ($this->damages->all() as $damage) {
            self::assertSame($rma->id, $damage->rmaId);
        }

        $cable = $this->damageFor('cable');
        $this->recordHandler()->handle(new RecordAccessoryReturn($cable->id, '2'));
        self::assertSame(RmaStatus::Offen, $rma->status(), 'the bag is still missing');

        $notices = $this->recordHandler()->handle(new RecordAccessoryReturn($this->damageFor('bag')->id, '1'));
        self::assertSame(RmaStatus::Abgeschlossen, $rma->status());
        self::assertSame(['Der RMA-Vorgang zu diesem Exemplar wurde abgeschlossen.'], $notices);
    }

    public function testSentRmaIsNotClosedAutomatically(): void
    {
        $this->returnHandler()->handle(new ReturnRentalItem('i1', true, accessoryReturns: ['bag' => ['returned' => '0']], accessoryRmaKind: 'extern'));
        $rma = array_values($this->rmas)[0];
        $rma->sentAt = new DateTimeImmutable('-1 day');

        $notices = $this->recordHandler()->handle(new RecordAccessoryReturn($this->onlyDamage()->id, '1'));

        self::assertSame(RmaStatus::Unterwegs, $rma->status());
        self::assertCount(1, $notices);
        self::assertStringContainsString('bereits unterwegs', $notices[0]);
    }

    public function testPartialLateDeliveryReducesQuantityAndAmount(): void
    {
        $this->returnHandler()->handle(new ReturnRentalItem('i1', true, accessoryReturns: ['cable' => ['returned' => '0']], accessoryBlockUnit: true));
        $damage = $this->onlyDamage();
        self::assertSame('25.00', $damage->estimatedAmount);

        $this->recordHandler()->handle(new RecordAccessoryReturn($damage->id, '1', 'Erika'));

        self::assertSame(1, $damage->accessoryQuantity);
        self::assertSame('12.50', $damage->estimatedAmount);
        self::assertSame('Zubehör fehlt: 1× Netzkabel', $damage->title);
        self::assertSame(DamageStatus::Vorlaeufig, $damage->status);
        self::assertStringContainsString('1× Netzkabel nachgeliefert (erfasst von Erika)', (string) $damage->description);
        self::assertTrue($damage->blocksIssue(false));

        $this->recordHandler()->handle(new RecordAccessoryReturn($damage->id, '1'));

        self::assertSame(DamageStatus::Verworfen, $damage->status);
        self::assertSame(AccessoryDamages::LATE_DELIVERY_REASON, $damage->discardReason);
        self::assertFalse($damage->blocksIssue(false), 'a discarded damage no longer blocks the unit');
    }

    public function testLateDeliveryIsRefusedForTooManyPiecesOrBilledDamages(): void
    {
        $this->returnHandler()->handle(new ReturnRentalItem('i1', true, accessoryReturns: ['cable' => ['returned' => '1']]));
        $damage = $this->onlyDamage();

        $this->expectValidation(fn () => $this->recordHandler()->handle(new RecordAccessoryReturn($damage->id, '2')));
        $this->expectValidation(fn () => $this->recordHandler()->handle(new RecordAccessoryReturn($damage->id, '0')));

        $damage->status = DamageStatus::Abgerechnet;
        $this->expectValidation(fn () => $this->recordHandler()->handle(new RecordAccessoryReturn($damage->id, '1')));
    }

    public function testConfirmingAndReopeningProvisionalDamages(): void
    {
        $this->returnHandler()->handle(new ReturnRentalItem('i1', true, accessoryReturns: ['cable' => ['returned' => '1'], 'bag' => ['returned' => '0']]));
        $cable = $this->damageFor('cable');
        $bag = $this->damageFor('bag');
        $handler = $this->statusHandler();

        self::assertSame(DamageStatus::Bewertet, $cable->confirmationTarget());
        self::assertSame(DamageStatus::Gemeldet, $bag->confirmationTarget());
        $handler->handle(new ChangeDamageStatus($cable->id, $cable->confirmationTarget()->value));
        $handler->handle(new ChangeDamageStatus($bag->id, $bag->confirmationTarget()->value));
        self::assertSame(DamageStatus::Bewertet, $cable->status);
        self::assertTrue($cable->isBillable());
        self::assertSame(DamageStatus::Gemeldet, $bag->status);

        // made provisional again; a deadline that was cleared is set anew
        $cable->accessoryReturnDeadline = null;
        $handler->handle(new ChangeDamageStatus($cable->id, DamageStatus::Vorlaeufig->value));
        self::assertSame(DamageStatus::Vorlaeufig, $cable->status);
        self::assertNotNull($cable->accessoryReturnDeadline);

        $this->expectValidation(fn () => $handler->handle(new ChangeDamageStatus($cable->id, DamageStatus::Verworfen->value)));
        $handler->handle(new ChangeDamageStatus($cable->id, DamageStatus::Verworfen->value, 'Kulanz'));
        self::assertSame(DamageStatus::Verworfen, $cable->status);
    }

    public function testOnlyAccessoryDamagesCanBeProvisional(): void
    {
        $this->returnHandler()->handle(new ReturnRentalItem('i1', false));
        $damage = $this->onlyDamage();

        $this->expectValidation(fn () => $this->statusHandler()->handle(new ChangeDamageStatus($damage->id, DamageStatus::Vorlaeufig->value)));
    }

    public function testDeadlineCanBeChangedOnAccessoryDamages(): void
    {
        $this->returnHandler()->handle(new ReturnRentalItem('i1', true, accessoryReturns: ['bag' => ['returned' => '0']]));
        $damage = $this->onlyDamage();
        $handler = new UpdateDamageHandler($this->damages);
        $update = static fn (?string $deadline) => new UpdateDamage($damage->id, $damage->title, null, 'kunde', false, null, null, false, $deadline);

        $handler->handle($update('2027-01-15'));
        self::assertSame('2027-01-15', $damage->accessoryReturnDeadline?->format('Y-m-d'));
        $handler->handle($update(null));
        self::assertSame('2027-01-15', $damage->accessoryReturnDeadline?->format('Y-m-d'), 'null keeps the deadline');
        $this->expectValidation(fn () => $handler->handle($update('15.01.2027')));
        $handler->handle($update(''));
        self::assertNull($damage->accessoryReturnDeadline);
    }

    public function testOverdueOnlyAfterTheDeadline(): void
    {
        $this->returnHandler()->handle(new ReturnRentalItem('i1', true, accessoryReturns: ['bag' => ['returned' => '0']]));
        $damage = $this->onlyDamage();
        $deadline = $damage->accessoryReturnDeadline;
        self::assertNotNull($deadline);

        self::assertFalse($damage->isReturnOverdue($deadline));
        self::assertTrue($damage->isReturnOverdue($deadline->modify('+1 day')));
        $damage->status = DamageStatus::Gemeldet;
        self::assertFalse($damage->isReturnOverdue($deadline->modify('+1 day')), 'confirmed damages are not waiting for a delivery');
    }

    public function testUndoReturnRemovesUnprocessedAccessoryDamagesAndTheirOpenRma(): void
    {
        $this->returnHandler()->handle(new ReturnRentalItem(
            'i1',
            false,
            accessoryReturns: ['cable' => ['returned' => '1'], 'bag' => ['returned' => '0']],
            accessoryRmaKind: 'eigenreparatur',
        ));
        self::assertCount(3, $this->damages->all());
        $this->damageFor('cable')->status = DamageStatus::Bewertet;

        (new UndoReturnRentalItemHandler($this->issuedItems, null, $this->service))->handle(new UndoReturnRentalItem('i1'));

        $remaining = $this->damages->all();
        self::assertCount(2, $remaining, 'the function test damage and the assessed accessory damage stay');
        self::assertNull($this->issuedItems->findById('i1')?->returnedAt);
        self::assertCount(1, $this->rmas, 'the RMA is still used by the assessed damage');

        $this->damageFor('cable')->status = DamageStatus::Gemeldet;
        $this->service->removeForUndoneReturn('i1');
        self::assertSame([], $this->rmas);
    }

    public function testMailListsOpenAccessoryDamages(): void
    {
        $this->returnHandler()->handle(new ReturnRentalItem('i1', true, accessoryReturns: ['cable' => ['returned' => '0'], 'bag' => ['returned' => '0']]));
        $mailer = $this->mailer();
        $handler = $this->mailHandler($mailer);

        $handler->handle(new EmailMissingAccessories('r1', 'kunde@example.org'));

        self::assertCount(1, $mailer->sent);
        self::assertSame(MailCategory::MissingAccessories, $mailer->sent[0]['category']);
        self::assertSame('Fehlendes Zubehör: Stadtfest', $mailer->sent[0]['subject']);
        $html = (string) $mailer->sent[0]['html'];
        self::assertStringContainsString('2× Netzkabel', $html);
        self::assertStringContainsString('1× Tasche', $html);
        self::assertStringContainsString('25,00 €', $html);
        self::assertStringContainsString((new DateTimeImmutable('today'))->modify('+14 days')->format('d.m.Y'), $html);

        foreach ($this->damages->all() as $damage) {
            $damage->status = DamageStatus::Verworfen;
        }
        $this->expectValidation(fn () => $handler->handle(new EmailMissingAccessories('r1', 'kunde@example.org')));
        $this->expectValidation(fn () => $handler->handle(new EmailMissingAccessories('r1', 'keine-adresse')));
    }

    public function testOverdueFilterIsPartOfTheDamageFilter(): void
    {
        $filter = new DamageFilter(returnOverdueOn: new DateTimeImmutable('2026-12-11'));

        self::assertSame('2026-12-11', $filter->returnOverdueOn?->format('Y-m-d'));
    }

    private function returnHandler(): ReturnRentalItemHandler
    {
        return new ReturnRentalItemHandler($this->issuedItems, $this->rentals, $this->rmaRepository(), $this->damages, $this->settings, null, $this->service);
    }

    private function recordHandler(): RecordAccessoryReturnHandler
    {
        return new RecordAccessoryReturnHandler($this->damages, $this->service);
    }

    private function statusHandler(): ChangeDamageStatusHandler
    {
        return new ChangeDamageStatusHandler($this->damages, new InMemoryInvoiceRepository(), $this->settings);
    }

    /** @return MailerInterface&object{sent: list<array{to: string, subject: string, html: ?string, category: ?MailCategory}>} */
    private function mailer(): MailerInterface
    {
        return new class () implements MailerInterface {
            /** @var list<array{to: string, subject: string, html: ?string, category: ?MailCategory}> */
            public array $sent = [];

            public function send(string $toAddress, string $subject, string $textBody, array $attachments = [], ?string $htmlBody = null, ?MailCategory $category = null): void
            {
                $this->sent[] = ['to' => $toAddress, 'subject' => $subject, 'html' => $htmlBody, 'category' => $category];
            }
        };
    }

    private function mailHandler(MailerInterface $mailer): EmailMissingAccessoriesHandler
    {
        $templates = new class () implements EmailTemplateRepositoryInterface {
            public function get(EmailTemplateKey $key): EmailTemplate
            {
                return new EmailTemplate($key, $key->defaultSubject(), $key->defaultBodyHtml());
            }

            public function getAll(): array
            {
                return [];
            }

            public function save(EmailTemplate $template): void
            {
            }

            public function resetToDefault(EmailTemplateKey $key): void
            {
            }
        };
        $labels = new DamageLabels(
            $this->createMock(ArticleRepositoryInterface::class),
            $this->createMock(ManufacturerRepositoryInterface::class),
            $this->createMock(InventoryNumberRepositoryInterface::class),
            $this->createMock(CustomerRepositoryInterface::class),
            $this->rentals,
        );

        return new EmailMissingAccessoriesHandler(
            $this->rentals,
            $this->damages,
            $labels,
            $mailer,
            new EmailTemplateRenderer($templates, new InMemoryCompanySettingsRepository(), new LocalFileStorage(sys_get_temp_dir())),
        );
    }

    private function accessoryRepository(): ArticleAccessoryRepositoryInterface
    {
        $repository = $this->createMock(ArticleAccessoryRepositoryInterface::class);
        $repository->method('findByArticle')->willReturnCallback(
            fn (string $articleId) => array_values(array_filter($this->accessories, static fn (ArticleAccessory $a) => $a->articleId === $articleId)),
        );

        return $repository;
    }

    private function rmaRepository(): RmaRepositoryInterface
    {
        $repository = $this->createMock(RmaRepositoryInterface::class);
        $repository->method('findById')->willReturnCallback(fn (string $id) => $this->rmas[$id] ?? null);
        $repository->method('save')->willReturnCallback(function (Rma $rma): void {
            $this->rmas[$rma->id] = $rma;
        });
        $repository->method('delete')->willReturnCallback(function (string $id): void {
            unset($this->rmas[$id]);
        });

        return $repository;
    }

    private function onlyDamage(): Damage
    {
        $all = $this->damages->all();
        self::assertCount(1, $all);

        return $all[0];
    }

    private function damageFor(string $accessoryId): Damage
    {
        foreach ($this->damages->all() as $damage) {
            if ($damage->accessoryId === $accessoryId) {
                return $damage;
            }
        }
        self::fail('no damage for accessory ' . $accessoryId);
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
