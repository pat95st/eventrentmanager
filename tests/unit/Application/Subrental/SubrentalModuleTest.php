<?php

declare(strict_types=1);

namespace Tests\Unit\Application\Subrental;

use App\Application\Subrental\Command\CancelSubrental;
use App\Application\Subrental\Command\CancelSubrentalHandler;
use App\Application\Subrental\Command\CompleteSubrental;
use App\Application\Subrental\Command\CompleteSubrentalHandler;
use App\Application\Subrental\Command\CreateSubrental;
use App\Application\Subrental\Command\CreateSubrentalHandler;
use App\Application\Subrental\Command\IssueSubrentalMaterial;
use App\Application\Subrental\Command\IssueSubrentalMaterialHandler;
use App\Application\Subrental\Command\MarkSubrentalOrdered;
use App\Application\Subrental\Command\MarkSubrentalOrderedHandler;
use App\Application\Subrental\Command\ReceiveSubrentalItem;
use App\Application\Subrental\Command\ReceiveSubrentalItemHandler;
use App\Application\Subrental\Command\ReturnSubrentalItemToSupplier;
use App\Application\Subrental\Command\ReturnSubrentalItemToSupplierHandler;
use App\Application\Subrental\Command\ReturnSubrentalMaterial;
use App\Application\Subrental\Command\ReturnSubrentalMaterialHandler;
use App\Application\Subrental\Command\SubrentalInput;
use App\Application\Subrental\Query\GetRentalCalculation;
use App\Application\Subrental\Query\GetRentalCalculationHandler;
use App\Application\Subrental\Query\GetSubrentalReport;
use App\Application\Subrental\Query\GetSubrentalReportHandler;
use App\Application\Subrental\Query\SubrentalReadModel;
use App\Application\Subrental\RentalRevenue;
use App\Application\Subrental\RentalRevenueReadModelInterface;
use App\Application\Subrental\SubrentalCapacity;
use App\Application\Subrental\SubrentalCosts;
use App\Application\Subrental\SubrentalIssueService;
use App\Application\Subrental\SubrentalNumberGeneratorInterface;
use App\Application\Subrental\SubrentalReminderSender;
use App\Domain\Mail\MailCategory;
use App\Domain\Subrental\SubrentalSettings;
use App\Domain\User\Permission;
use App\Domain\User\TwoFactorMethod;
use App\Domain\User\User;
use App\Infrastructure\Mail\MailerInterface;
use Tests\Support\Fakes\InMemorySubrentalSettingsRepository;
use Tests\Support\Fakes\InMemoryUserRepository;
use App\Application\Rental\Query\ArticleAvailability;
use App\Domain\Article\Article;
use App\Domain\Article\ArticleRepositoryInterface;
use App\Domain\Category\CategoryRepositoryInterface;
use App\Domain\Exception\ConflictException;
use App\Domain\Exception\ValidationException;
use App\Domain\Manufacturer\ManufacturerRepositoryInterface;
use App\Domain\Rental\Rental;
use App\Domain\Rental\RentalItem;
use App\Domain\Subrental\Subrental;
use App\Domain\Subrental\SubrentalItem;
use App\Domain\Subrental\SubrentalPricingMode;
use App\Domain\Subrental\SubrentalStatus;
use App\Domain\Supplier\Supplier;
use App\Domain\Supplier\SupplierRepositoryInterface;
use App\Domain\Supplier\SupplierType;
use Codeception\Test\Unit;
use DateTimeImmutable;
use Tests\Support\Fakes\InMemoryRentalIssuedItemRepository;
use Tests\Support\Fakes\InMemoryRentalItemRepository;
use Tests\Support\Fakes\InMemoryRentalRepository;
use Tests\Support\Fakes\InMemorySubrentalIssueRepository;
use Tests\Support\Fakes\InMemorySubrentalRepository;

/** Subrentals (migration 199): orders of material from third-party suppliers. */
final class SubrentalModuleTest extends Unit
{
    private InMemorySubrentalRepository $subrentals;
    private InMemorySubrentalIssueRepository $issues;
    private InMemoryRentalRepository $rentals;
    private InMemoryRentalItemRepository $rentalItems;
    private SupplierRepositoryInterface $suppliers;
    private ArticleRepositoryInterface $articles;
    private ManufacturerRepositoryInterface $manufacturers;

    protected function _before(): void
    {
        $this->subrentals = new InMemorySubrentalRepository();
        $this->issues = new InMemorySubrentalIssueRepository();
        $this->rentals = new InMemoryRentalRepository();
        $this->rentalItems = new InMemoryRentalItemRepository();

        $now = new DateTimeImmutable();
        $supplier = new Supplier('sup-1', 'Verleih GmbH', SupplierType::Zumietung, 'Weg 1', '12345', 'Stadt', null, null, null, $now, $now);
        $suppliers = $this->createStub(SupplierRepositoryInterface::class);
        $suppliers->method('findById')->willReturnCallback(static fn (string $id) => $id === 'sup-1' ? $supplier : null);
        $this->suppliers = $suppliers;

        $articles = $this->createStub(ArticleRepositoryInterface::class);
        $articles->method('findById')->willReturnCallback(static fn (string $id) => $id === 'art-1' ? self::article('art-1', '400.00') : null);
        $this->articles = $articles;

        $manufacturers = $this->createStub(ManufacturerRepositoryInterface::class);
        $manufacturers->method('findById')->willReturn(null);
        $this->manufacturers = $manufacturers;
    }

    public function testCreateValidatesAndDefaultsTheReturnDeadline(): void
    {
        $handler = $this->createHandler();

        try {
            $handler->handle(new CreateSubrental($this->input(supplierId: '', directBilling: true)));
            self::fail('Expected a validation error.');
        } catch (ValidationException $e) {
            self::assertArrayHasKey('supplierId', $e->errors());
            self::assertArrayHasKey('directBilling', $e->errors(), 'Direct billing needs a linked event.');
        }

        $id = $handler->handle(new CreateSubrental($this->input()));
        $subrental = $this->subrentals->findById($id);
        self::assertNotNull($subrental);
        self::assertSame('FA-2026-0001', $subrental->subrentalNumber);
        self::assertSame(SubrentalStatus::Draft, $subrental->status);
        self::assertSame('2026-06-12 18:00', $subrental->returnDueAt->format('Y-m-d H:i'), 'Defaults to the rent end at 18:00.');
        self::assertCount(2, $this->subrentals->findItemsBySubrental($id));
    }

    public function testOnlyOrderedSubrentalsCountTowardsAvailabilityInTheirPeriod(): void
    {
        $draft = $this->seedSubrental(SubrentalStatus::Draft, quantity: 5);
        $ordered = $this->seedSubrental(SubrentalStatus::Ordered, quantity: 3);
        $this->seedSubrental(SubrentalStatus::Cancelled, quantity: 7);

        $capacity = new SubrentalCapacity($this->subrentals);
        $byDay = $capacity->foreignByDay('art-1', new DateTimeImmutable('2026-06-09'), new DateTimeImmutable('2026-06-13'));

        self::assertSame(['2026-06-10' => 3, '2026-06-11' => 3, '2026-06-12' => 3], $byDay);
        self::assertSame(0, $capacity->foreignForPeriod('art-1', new DateTimeImmutable('2026-06-09'), new DateTimeImmutable('2026-06-11')));
        self::assertSame(3, $capacity->foreignForPeriod('art-1', new DateTimeImmutable('2026-06-10'), new DateTimeImmutable('2026-06-12')));
        self::assertNotSame($draft->id, $ordered->id);

        // The calendar adds the foreign quantity to the own stock.
        $availability = new ArticleAvailability(2, [], $byDay);
        self::assertSame(5, $availability->capacityForDay('2026-06-11'));
        self::assertSame(2, $availability->capacityForDay('2026-06-13'));
    }

    public function testStatusFollowsPartialReceiptsAndReturns(): void
    {
        $id = $this->createHandler()->handle(new CreateSubrental($this->input()));
        (new MarkSubrentalOrderedHandler($this->subrentals))->handle(new MarkSubrentalOrdered($id));
        $articleItem = $this->articleItem($id);

        $receive = new ReceiveSubrentalItemHandler($this->subrentals);
        $receive->handle(new ReceiveSubrentalItem($articleItem->id, '2'));
        self::assertSame(SubrentalStatus::Ordered, $this->subrentals->findById($id)?->status);

        try {
            $receive->handle(new ReceiveSubrentalItem($articleItem->id, '3'));
            self::fail('Only 2 pieces are still open.');
        } catch (ValidationException) {
        }

        // The free text position (transport) is not received on its own.
        $receive->handle(new ReceiveSubrentalItem($articleItem->id, '2'));
        self::assertSame(SubrentalStatus::Received, $this->subrentals->findById($id)?->status);

        try {
            (new CancelSubrentalHandler($this->subrentals, $this->issues))->handle(new CancelSubrental($id));
            self::fail('Received material cannot be cancelled.');
        } catch (ConflictException) {
        }

        $return = new ReturnSubrentalItemToSupplierHandler($this->subrentals, $this->issues);
        $return->handle(new ReturnSubrentalItemToSupplier($articleItem->id, '1'));
        self::assertSame(SubrentalStatus::Received, $this->subrentals->findById($id)?->status);
        $return->handle(new ReturnSubrentalItemToSupplier($articleItem->id, '3'));
        $subrental = $this->subrentals->findById($id);
        self::assertSame(SubrentalStatus::Returned, $subrental?->status);
        self::assertNotNull($subrental?->returnedAt);

        (new CompleteSubrentalHandler($this->subrentals))->handle(new CompleteSubrental($id));
        self::assertSame(SubrentalStatus::Completed, $this->subrentals->findById($id)?->status);
    }

    public function testOrderingNeedsPositions(): void
    {
        $subrental = $this->seedSubrental(SubrentalStatus::Draft, quantity: 0);

        $this->expectException(ValidationException::class);
        (new MarkSubrentalOrderedHandler($this->subrentals))->handle(new MarkSubrentalOrdered($subrental->id));
    }

    public function testForeignMaterialIsIssuedAndTakenBackByQuantity(): void
    {
        $now = new DateTimeImmutable();
        $rental = new Rental('rent-1', 'cust-1', new DateTimeImmutable('2026-06-10'), new DateTimeImmutable('2026-06-12'), 'Stadtfest', null, null, 3, $now, $now);
        $this->rentals->save($rental);
        $this->rentalItems->save(new RentalItem('ri-1', 'rent-1', 'art-1', 5, false, $now, $now));
        $subrental = $this->seedSubrental(SubrentalStatus::Received, quantity: 3);
        $item = $this->articleItem($subrental->id);

        $service = new SubrentalIssueService(new SubrentalCapacity($this->subrentals), $this->issues, $this->rentalItems, new InMemoryRentalIssuedItemRepository());
        $issue = new IssueSubrentalMaterialHandler($this->rentals, $this->issues, $service);

        try {
            $issue->handle(new IssueSubrentalMaterial('rent-1', 'art-1', '4'));
            self::fail('Only 3 foreign pieces are available.');
        } catch (ValidationException) {
        }

        $issue->handle(new IssueSubrentalMaterial('rent-1', 'art-1', '3'));
        self::assertSame(3, $service->foreignIssued('rent-1', 'art-1'));
        self::assertSame(2, $service->remainingToIssue($rental, 'art-1'));

        (new ReturnSubrentalMaterialHandler($this->rentals, $this->issues, $service))->handle(new ReturnSubrentalMaterial('rent-1', 'art-1', '2'));
        self::assertSame(1, $service->foreignOutstanding('rent-1', 'art-1'));

        // Returning to the supplier is still allowed, but reports the missing piece.
        $outstanding = (new ReturnSubrentalItemToSupplierHandler($this->subrentals, $this->issues))
            ->handle(new ReturnSubrentalItemToSupplier($item->id, '3'));
        self::assertSame(1, $outstanding);
    }

    public function testCalculationDeductsOwnCostsOnlyAndPrefersTheActualCost(): void
    {
        $now = new DateTimeImmutable();
        $this->rentals->save(new Rental('rent-1', 'cust-1', new DateTimeImmutable('2026-06-10'), new DateTimeImmutable('2026-06-12'), 'Stadtfest', null, null, 3, $now, $now));
        $own = $this->seedSubrental(SubrentalStatus::Ordered, quantity: 2, rentalId: 'rent-1');
        // 2 pieces × 10.00 × 3 days + 20.00 extra costs
        self::assertSame(80.0, SubrentalCosts::planned($own, $this->subrentals->findItemsBySubrental($own->id)));
        $own->actualCost = '70.00';
        $this->subrentals->save($own);
        $direct = $this->seedSubrental(SubrentalStatus::Ordered, quantity: 1, rentalId: 'rent-1');
        $direct->directBilling = true;
        $this->subrentals->save($direct);
        $this->seedSubrental(SubrentalStatus::Cancelled, quantity: 9, rentalId: 'rent-1');

        $revenue = new class () implements RentalRevenueReadModelInterface {
            public function forRental(string $rentalId): RentalRevenue
            {
                return new RentalRevenue(500.0, 'offer');
            }
        };
        $calculation = (new GetRentalCalculationHandler($this->subrentals, $this->readModel(), $revenue))->handle(new GetRentalCalculation('rent-1'));

        self::assertCount(1, $calculation->costs);
        self::assertSame(70.0, $calculation->totalCosts());
        self::assertFalse($calculation->costs[0]->planned);
        self::assertSame(430.0, $calculation->margin());
        self::assertCount(1, $calculation->directBilled, 'Direct billed costs are listed for information only.');
    }

    public function testReportShowsPieceDaysAndPurchaseComparison(): void
    {
        $this->seedSubrental(SubrentalStatus::Returned, quantity: 2);
        $this->seedSubrental(SubrentalStatus::Ordered, quantity: 4);
        $this->seedSubrental(SubrentalStatus::Draft, quantity: 50);

        $categories = $this->createStub(CategoryRepositoryInterface::class);
        $report = (new GetSubrentalReportHandler($this->subrentals, $this->readModel(), $this->articles, $categories))
            ->handle(new GetSubrentalReport(new DateTimeImmutable('2026-06-01'), new DateTimeImmutable('2026-06-30')));

        self::assertSame(2, $report->subrentalCount);
        self::assertCount(1, $report->articleRows);
        $row = $report->articleRows[0];
        self::assertSame(6, $row->quantity);
        self::assertSame(18, $row->pieceDays);
        self::assertSame(180.0, $row->ownCost);
        self::assertSame(10.0, $row->costPerPieceDay());
        self::assertSame(0.45, $row->purchaseRatio());
        self::assertSame(40, $row->breakEvenPieceDays());
        self::assertCount(1, $report->freeTextRows);
        self::assertSame(40.0, $report->extraCostsOwn);
    }

    public function testRemindersAreSentOncePerStageToUsersWithThePermission(): void
    {
        $subrental = $this->seedSubrental(SubrentalStatus::Received, quantity: 2);
        $this->seedSubrental(SubrentalStatus::Draft, quantity: 2);
        $now = new DateTimeImmutable();
        $users = new InMemoryUserRepository();
        $users->save(new User('u1', 'lager@example.org', null, 'A', 'B', [Permission::Fremdanmietungen], TwoFactorMethod::None, null, false, false, true, $now, $now));
        $users->save(new User('u2', 'technik@example.org', null, 'C', 'D', [Permission::AusgabeRuecknahme], TwoFactorMethod::None, null, false, false, true, $now, $now));
        $mailer = new class () implements MailerInterface {
            /** @var list<string> */
            public array $sent = [];

            public function send(string $toAddress, string $subject, string $textBody, array $attachments = [], ?string $htmlBody = null, ?MailCategory $category = null): void
            {
                $this->sent[] = $toAddress . ': ' . $subject;
            }
        };
        $sender = new SubrentalReminderSender($this->subrentals, new InMemorySubrentalSettingsRepository(new SubrentalSettings(2, false)), $this->suppliers, $users, $mailer);

        // Two days before the deadline (2026-06-12 18:00): due reminder.
        self::assertSame(1, $sender->run(new DateTimeImmutable('2026-06-10 20:00'))['sent']);
        self::assertCount(1, $mailer->sent);
        self::assertStringStartsWith('lager@example.org', $mailer->sent[0]);
        self::assertSame(0, $sender->run(new DateTimeImmutable('2026-06-11 08:00'))['sent'], 'Not sent twice.');

        // After the deadline: one overdue warning.
        self::assertSame(1, $sender->run(new DateTimeImmutable('2026-06-13 08:00'))['sent']);
        self::assertSame(0, $sender->run(new DateTimeImmutable('2026-06-14 08:00'))['sent']);
        self::assertNotNull($this->subrentals->findById($subrental->id)?->overdueReminderSentAt);
    }

    // ------------------------------------------------------------------

    private function createHandler(): CreateSubrentalHandler
    {
        $numbers = new class () implements SubrentalNumberGeneratorInterface {
            private int $next = 1;

            public function next(): string
            {
                return sprintf('FA-2026-%04d', $this->next++);
            }
        };

        return new CreateSubrentalHandler($this->subrentals, $this->suppliers, $this->rentals, $this->articles, $numbers);
    }

    private function readModel(): SubrentalReadModel
    {
        return new SubrentalReadModel($this->subrentals, $this->issues, $this->suppliers, $this->rentals, $this->articles, $this->manufacturers);
    }

    private function input(string $supplierId = 'sup-1', bool $directBilling = false): SubrentalInput
    {
        return new SubrentalInput(
            supplierId: $supplierId,
            rentalId: '',
            rentFrom: '2026-06-10',
            rentUntil: '2026-06-12',
            returnDueDate: '',
            returnDueTime: '',
            directBilling: $directBilling,
            extraCosts: '',
            extraCostsNote: '',
            note: '',
            items: [
                ['article_id' => 'art-1', 'quantity' => '4', 'pricing_mode' => 'daily', 'unit_price' => '10,00'],
                ['description' => 'Transport', 'quantity' => '1', 'pricing_mode' => 'flat', 'unit_price' => '50'],
            ],
        );
    }

    private function seedSubrental(SubrentalStatus $status, int $quantity, ?string $rentalId = null): Subrental
    {
        static $counter = 0;
        $counter++;
        $now = new DateTimeImmutable();
        $subrental = new Subrental(
            'sr-' . $counter,
            sprintf('FA-2026-%04d', 100 + $counter),
            'sup-1',
            $rentalId,
            $status,
            new DateTimeImmutable('2026-06-10'),
            new DateTimeImmutable('2026-06-12'),
            new DateTimeImmutable('2026-06-12 18:00'),
            false,
            '20.00',
            'Transport',
            null,
            null,
            null,
            $status === SubrentalStatus::Draft ? null : $now,
            null,
            $now,
            $now,
        );
        $this->subrentals->save($subrental);
        $items = [];
        if ($quantity > 0) {
            $items[] = new SubrentalItem('it-' . $counter, $subrental->id, 0, 'art-1', null, $quantity, SubrentalPricingMode::Daily, '10.00', $status === SubrentalStatus::Received ? $quantity : 0);
            $items[] = new SubrentalItem('it-' . $counter . '-text', $subrental->id, 1, null, 'Kabelpauschale', 1, SubrentalPricingMode::Flat, '0.00');
        }
        $this->subrentals->replaceItems($subrental->id, $items);

        return $subrental;
    }

    private function articleItem(string $subrentalId): SubrentalItem
    {
        foreach ($this->subrentals->findItemsBySubrental($subrentalId) as $item) {
            if ($item->isArticle()) {
                return $item;
            }
        }
        self::fail('No article position.');
    }

    private static function article(string $id, string $purchasePrice): Article
    {
        $now = new DateTimeImmutable();

        return new Article(
            id: $id,
            name: 'Funkstrecke',
            manufacturerId: 'man-1',
            prefix: 'FUNK',
            categoryId: null,
            description: null,
            weightValue: null,
            weightUnit: null,
            dimensions: null,
            is19Inch: false,
            heightUnits: null,
            installDepthCm: null,
            purchasePrice: $purchasePrice,
            protectionClass: null,
            hasFirmware: false,
            isBillable: true,
            isActive: true,
            dailyRentalPrice: null,
            createdAt: $now,
            updatedAt: $now,
        );
    }
}
