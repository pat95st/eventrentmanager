<?php

declare(strict_types=1);

namespace Tests\Unit\Application\Overbooking;

use App\Application\Federation\PartnerMaterialCoverage;
use App\Application\Overbooking\ArticleAlternatives;
use App\Application\Overbooking\Command\SwapRentalArticle;
use App\Application\Overbooking\Command\SwapRentalArticleHandler;
use App\Application\Overbooking\OverbookingOverviewService;
use App\Application\Rental\RentalBundlePlanner;
use App\Application\Subrental\SubrentalCapacity;
use App\Domain\Article\Article;
use App\Domain\Article\ArticleBundleComponent;
use App\Domain\Article\ArticleBundleComponentRepositoryInterface;
use App\Domain\Article\ArticleRepositoryInterface;
use App\Domain\Customer\Customer;
use App\Domain\Customer\CustomerType;
use App\Domain\Exception\ValidationException;
use App\Domain\Federation\PartnerRequest;
use App\Domain\Federation\PartnerRequestDirection;
use App\Domain\Federation\PartnerRequestItem;
use App\Domain\Federation\PartnerRequestKind;
use App\Domain\Federation\PartnerRequestStatus;
use App\Domain\InventoryNumber\InventoryNumberRepositoryInterface;
use App\Domain\Manufacturer\ManufacturerRepositoryInterface;
use App\Domain\Rental\Rental;
use App\Domain\Rental\RentalBundle;
use App\Domain\Rental\RentalBundleRepositoryInterface;
use App\Domain\Rental\RentalIssuedItem;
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
use Tests\Support\Fakes\InMemoryCustomerRepository;
use Tests\Support\Fakes\InMemoryPartnerRequestItemLinkRepository;
use Tests\Support\Fakes\InMemoryPartnerRequestRepository;
use Tests\Support\Fakes\InMemoryRentalIssuedItemRepository;
use Tests\Support\Fakes\InMemoryRentalItemRepository;
use Tests\Support\Fakes\InMemoryRentalRepository;
use Tests\Support\Fakes\InMemorySubrentalRepository;

/** Overbooking overview: detection across all events, suggestions and moving material to alternatives. */
final class OverbookingTest extends Unit
{
    private InMemoryRentalRepository $rentals;
    private InMemoryRentalItemRepository $rentalItems;
    private InMemoryRentalIssuedItemRepository $issued;
    private InMemorySubrentalRepository $subrentals;
    private InMemoryPartnerRequestRepository $partnerRequests;
    private InMemoryPartnerRequestItemLinkRepository $links;
    private InMemoryCustomerRepository $customers;
    /** @var array<string, Article> */
    private array $articles = [];
    /** @var array<string, int> */
    private array $stock = [];
    /** @var list<ArticleBundleComponent> */
    private array $components = [];
    /** @var array<string, RentalBundle> */
    private array $rentalBundles = [];

    protected function _before(): void
    {
        $this->rentals = new InMemoryRentalRepository();
        $this->rentalItems = new InMemoryRentalItemRepository();
        $this->issued = new InMemoryRentalIssuedItemRepository();
        $this->subrentals = new InMemorySubrentalRepository();
        $this->partnerRequests = new InMemoryPartnerRequestRepository();
        $this->links = new InMemoryPartnerRequestItemLinkRepository();
        $this->customers = new InMemoryCustomerRepository();
        $now = new DateTimeImmutable();
        $this->customers->save(new Customer('cust-1', 'K-1', CustomerType::Geschaeftlich, 'Stadt Musterhausen', 'Max', 'Muster', 'Weg 1', null, '12345', 'Ort', null, null, null, $now, $now));

        $this->addArticle('box', 'Lautsprecher A', 10);
        $this->addArticle('box2', 'Lautsprecher B', 3);
        $this->addArticle('bundle', 'Beschallung klein', 0, isBundle: true);
        // Bundle component "box" may be replaced by "box2" (migration 111).
        $this->components[] = new ArticleBundleComponent('comp-1', 'bundle', 'box', 2, 0, ['box2']);
    }

    public function testDetectsOverbookingOnTheTightestDayAndListsCompetingEvents(): void
    {
        $this->rental('a', 'Stadtfest', '2026-06-10', '2026-06-12', ['box' => 8]);
        $this->rental('b', 'Hochzeit', '2026-06-12', '2026-06-14', ['box' => 4]);
        $this->rental('c', 'Firmenfeier', '2026-06-20', '2026-06-20', ['box' => 2]);

        $overview = $this->service()->overview(new DateTimeImmutable('2026-06-01'), new DateTimeImmutable('2026-06-30'));

        self::assertSame(['a', 'b'], array_map(static fn ($r) => $r->rental->id, $overview->rentals));
        $first = $overview->rentals[0];
        self::assertSame('Stadt Musterhausen', $first->customerName);
        self::assertCount(1, $first->articles);
        $article = $first->articles[0];
        self::assertSame(2, $article->shortage->shortage());
        self::assertSame(4, $article->shortage->reservedByOthers);
        self::assertSame('2026-06-12', $article->tightestDay->format('Y-m-d'));
        self::assertSame([['b', 4]], array_map(static fn ($c) => [$c['rentalId'], $c['quantity']], $article->competitors));
        self::assertSame(2, $overview->rentals[1]->articles[0]->shortage->shortage());

        $summary = $this->service()->summary(new DateTimeImmutable('2026-06-01'), new DateTimeImmutable('2026-06-30'));
        self::assertSame(2, $summary['count']);
        self::assertSame('a', $summary['next']?->id);

        // Only events whose occupied period touches the period are listed …
        $later = $this->service()->overview(new DateTimeImmutable('2026-06-13'), new DateTimeImmutable('2026-06-30'));
        self::assertSame(['b'], array_map(static fn ($r) => $r->rental->id, $later->rentals));
        // … but they still compete with events outside of it.
        self::assertSame(2, $later->rentals[0]->articles[0]->shortage->shortage());

        $filtered = $this->service()->overview(new DateTimeImmutable('2026-06-01'), new DateTimeImmutable('2026-06-30'), 'hochzeit');
        self::assertSame(['b'], array_map(static fn ($r) => $r->rental->id, $filtered->rentals));
    }

    public function testEarlierPickupCountsAndForeignOrPartnerMaterialCovers(): void
    {
        $this->rental('a', 'Stadtfest', '2026-06-10', '2026-06-11', ['box' => 8]);
        // Starts after "a", but the material is picked up during "a".
        $this->rental('b', 'Hochzeit', '2026-06-13', '2026-06-14', ['box' => 4], pickupAt: '2026-06-11 16:00');
        self::assertCount(2, $this->overview()->rentals);

        // Ordered subrental of one piece plus one accepted partner piece close the gap.
        $this->subrental('sr-1', SubrentalStatus::Ordered, 'box', 1);
        $this->partnerRequest('pr-1', PartnerRequestStatus::Accepted, 1, ['p-box' => 'box']);
        // A pending request is only a hint.
        $this->partnerRequest('pr-2', PartnerRequestStatus::Pending, 5, ['p-box' => 'box']);
        self::assertSame([], $this->overview()->rentals);

        $this->partnerRequests->requests['pr-1']->status = PartnerRequestStatus::Cancelled;
        $overview = $this->overview();
        self::assertCount(2, $overview->rentals);
        $article = $overview->rentals[0]->articles[0];
        self::assertSame(1, $article->shortage->shortage());
        self::assertSame(1, $article->shortage->foreign);
        self::assertSame([['requestId' => 'pr-2', 'partnerName' => 'Partner', 'quantity' => 5]], $article->pendingPartnerRequests);
    }

    public function testSuggestsFreeAlternativesSuppliersAndReportsDrafts(): void
    {
        $this->rental('a', 'Stadtfest', '2026-06-10', '2026-06-12', ['box' => 12]);
        $this->rental('b', 'Lesung', '2026-06-11', '2026-06-11', ['box2' => 1]);
        $this->subrental('sr-old', SubrentalStatus::Completed, 'box', 4, from: '2026-03-01', unitPrice: '15.00');
        $this->subrental('sr-draft', SubrentalStatus::Draft, 'box', 2, unitPrice: '12.00');

        $article = $this->overview()->rentals[0]->articles[0];
        self::assertSame(2, $article->shortage->shortage());
        self::assertSame(12, $article->movable);

        self::assertCount(1, $article->alternatives);
        self::assertSame('box2', $article->alternatives[0]->articleId);
        self::assertSame(2, $article->alternatives[0]->free, '3 own minus 1 for "Lesung".');
        self::assertSame(2, $article->alternatives[0]->suggestedQuantity);

        // One entry per supplier, from its latest not cancelled subrental.
        self::assertCount(1, $article->suppliers);
        self::assertSame('Verleih GmbH', $article->suppliers[0]->supplierName);
        self::assertSame('12.00', $article->suppliers[0]->unitPrice);
        self::assertSame('FA-sr-draft', $article->suppliers[0]->subrentalNumber);
        self::assertSame([['id' => 'sr-draft', 'number' => 'FA-sr-draft', 'quantity' => 2]], $article->subrentalDrafts);

        // Issued pieces cannot be moved any more.
        for ($i = 0; $i < 11; $i++) {
            $this->issued->save(new RentalIssuedItem('iss-' . $i, 'a', 'box', 'inv-' . $i, new DateTimeImmutable()));
        }
        $article = $this->overview()->rentals[0]->articles[0];
        self::assertSame(1, $article->movable);
        self::assertSame(1, $article->alternatives[0]->suggestedQuantity);
    }

    public function testSwapMovesStandalonePiecesFirstThenBundleAllocations(): void
    {
        $this->rental('a', 'Stadtfest', '2026-06-10', '2026-06-12', ['box' => 5]);
        // 4 of the 5 pieces belong to two booked bundles.
        $this->rentalBundles['rb-1'] = new RentalBundle('rb-1', 'a', 'bundle', 2, new DateTimeImmutable(), new DateTimeImmutable());

        $moved = $this->swapHandler()->handle(new SwapRentalArticle('a', 'box', 'box2', '1'));
        self::assertSame(1, $moved);
        self::assertSame(4, $this->rentalItems->findByRentalAndArticle('a', 'box')?->quantity);
        self::assertSame(1, $this->rentalItems->findByRentalAndArticle('a', 'box2')?->quantity);
        self::assertSame([], $this->rentalBundles['rb-1']->allocations, 'Standalone piece moved, bundle untouched.');

        $this->swapHandler()->handle(new SwapRentalArticle('a', 'box', 'box2', '2'));
        self::assertSame(2, $this->rentalItems->findByRentalAndArticle('a', 'box')?->quantity);
        self::assertSame(3, $this->rentalItems->findByRentalAndArticle('a', 'box2')?->quantity);
        self::assertSame(['box' => 2, 'box2' => 2], $this->rentalBundles['rb-1']->allocations);

        $this->swapHandler()->handle(new SwapRentalArticle('a', 'box', 'box2', '2'));
        self::assertNull($this->rentalItems->findByRentalAndArticle('a', 'box'));
        self::assertSame(['box2' => 4], $this->rentalBundles['rb-1']->allocations);
    }

    public function testSwapIsValidated(): void
    {
        $this->rental('a', 'Stadtfest', '2026-06-10', '2026-06-12', ['box' => 2, 'box2' => 1]);
        $this->rental('t', 'Tour', '2026-06-10', '2026-06-12', ['box' => 2], isTour: true);
        $this->issued->save(new RentalIssuedItem('iss-1', 'a', 'box', 'inv-1', new DateTimeImmutable()));

        $cases = [
            'more than not issued' => new SwapRentalArticle('a', 'box', 'box2', '2'),
            'no alternative' => new SwapRentalArticle('a', 'box2', 'box', '1'),
            'invalid quantity' => new SwapRentalArticle('a', 'box', 'box2', '0'),
            'tour' => new SwapRentalArticle('t', 'box', 'box2', '1'),
        ];
        foreach ($cases as $label => $command) {
            try {
                $this->swapHandler()->handle($command);
                self::fail('Expected a validation error: ' . $label);
            } catch (ValidationException) {
            }
        }
        self::assertSame(2, $this->rentalItems->findByRentalAndArticle('a', 'box')?->quantity);
    }

    public function testBundlePlanningUsesTheOccupiedPeriod(): void
    {
        $this->rental('a', 'Stadtfest', '2026-06-10', '2026-06-11', ['box' => 10]);
        $this->rental('b', 'Hochzeit', '2026-06-13', '2026-06-14', [], pickupAt: '2026-06-11 16:00');

        // "box" is fully used on the pickup day of "b", so the alternative is taken.
        $demand = $this->bundlePlanner()->checkAdd('b', $this->articles['bundle'], 1);
        self::assertSame(['box2' => 2], $demand);
    }

    private function overview(): \App\Application\Overbooking\OverbookingOverview
    {
        return $this->service()->overview(new DateTimeImmutable('2026-06-01'), new DateTimeImmutable('2026-06-30'));
    }

    private function service(): OverbookingOverviewService
    {
        $suppliers = $this->createStub(SupplierRepositoryInterface::class);
        $now = new DateTimeImmutable();
        $supplier = new Supplier('sup-1', 'Verleih GmbH', SupplierType::Zumietung, 'Weg 1', '12345', 'Stadt', null, null, null, $now, $now);
        $suppliers->method('findById')->willReturnCallback(static fn (string $id) => $id === 'sup-1' ? $supplier : null);
        $manufacturers = $this->createStub(ManufacturerRepositoryInterface::class);
        $manufacturers->method('findById')->willReturn(null);
        $coverage = new PartnerMaterialCoverage($this->partnerRequests, $this->links);

        return new OverbookingOverviewService(
            $this->rentals,
            $this->rentalItems,
            $this->inventoryNumbers(),
            $this->articleRepository(),
            $manufacturers,
            new SubrentalCapacity($this->subrentals, $coverage),
            $this->customers,
            new ArticleAlternatives($this->componentRepository()),
            $this->issued,
            $this->subrentals,
            $suppliers,
            $coverage,
        );
    }

    private function swapHandler(): SwapRentalArticleHandler
    {
        return new SwapRentalArticleHandler(
            $this->rentals,
            $this->rentalItems,
            $this->issued,
            $this->articleRepository(),
            new ArticleAlternatives($this->componentRepository()),
            $this->rentalBundleRepository(),
            $this->bundlePlanner(),
            $this->componentRepository(),
        );
    }

    private function bundlePlanner(): RentalBundlePlanner
    {
        return new RentalBundlePlanner($this->rentalItems, $this->rentalBundleRepository(), $this->componentRepository(), $this->inventoryNumbers(), $this->issued, $this->rentals);
    }

    private function articleRepository(): ArticleRepositoryInterface
    {
        $articles = $this->createStub(ArticleRepositoryInterface::class);
        $articles->method('findById')->willReturnCallback(fn (string $id) => $this->articles[$id] ?? null);

        return $articles;
    }

    private function inventoryNumbers(): InventoryNumberRepositoryInterface
    {
        $repository = $this->createStub(InventoryNumberRepositoryInterface::class);
        $repository->method('countActiveByArticles')->willReturnCallback(fn (array $ids) => array_intersect_key($this->stock, array_flip($ids)));
        $repository->method('findActiveByArticle')->willReturnCallback(fn (string $id) => array_fill(0, $this->stock[$id] ?? 0, 'inventory-number'));

        return $repository;
    }

    private function componentRepository(): ArticleBundleComponentRepositoryInterface
    {
        $components = $this->components;

        return new class ($components) implements ArticleBundleComponentRepositoryInterface {
            /** @param list<ArticleBundleComponent> $components */
            public function __construct(private readonly array $components)
            {
            }

            public function findByBundle(string $bundleArticleId): array
            {
                return array_values(array_filter($this->components, static fn ($c) => $c->bundleArticleId === $bundleArticleId));
            }

            public function findByBundles(array $bundleArticleIds): array
            {
                $result = [];
                foreach ($bundleArticleIds as $id) {
                    $result[$id] = $this->findByBundle($id);
                }

                return $result;
            }

            public function findBundleIdsContaining(string $componentArticleId): array
            {
                return array_values(array_unique(array_map(static fn ($c) => $c->bundleArticleId, array_filter($this->components, static fn ($c) => $c->componentArticleId === $componentArticleId))));
            }

            public function replaceForBundle(string $bundleArticleId, array $components): void
            {
            }

            public function findBundleIdsWithAlternative(string $articleId): array
            {
                return [];
            }
        };
    }

    private function rentalBundleRepository(): RentalBundleRepositoryInterface
    {
        $test = $this;

        return new class ($test) implements RentalBundleRepositoryInterface {
            public function __construct(private readonly OverbookingTest $test)
            {
            }

            public function findByRental(string $rentalId): array
            {
                return array_values(array_filter($this->test->bundles(), static fn ($b) => $b->rentalId === $rentalId));
            }

            public function findById(string $id): ?RentalBundle
            {
                return $this->test->bundles()[$id] ?? null;
            }

            public function findByRentalAndBundle(string $rentalId, string $bundleArticleId): ?RentalBundle
            {
                foreach ($this->findByRental($rentalId) as $bundle) {
                    if ($bundle->bundleArticleId === $bundleArticleId) {
                        return $bundle;
                    }
                }

                return null;
            }

            public function save(RentalBundle $bundle): void
            {
                $this->test->storeBundle($bundle);
            }

            public function delete(string $id): void
            {
            }

            public function existsForBundle(string $bundleArticleId): bool
            {
                return false;
            }
        };
    }

    /** @return array<string, RentalBundle> */
    public function bundles(): array
    {
        return $this->rentalBundles;
    }

    public function storeBundle(RentalBundle $bundle): void
    {
        $this->rentalBundles[$bundle->id] = $bundle;
    }

    /** @param array<string, int> $items */
    private function rental(string $id, string $name, string $from, string $until, array $items, ?string $pickupAt = null, bool $isTour = false): void
    {
        $now = new DateTimeImmutable();
        $rental = new Rental($id, 'cust-1', new DateTimeImmutable($from), new DateTimeImmutable($until), $name, null, null, 1, $now, $now, pickupAt: $pickupAt !== null ? new DateTimeImmutable($pickupAt) : null, isTour: $isTour);
        $this->rentals->save($rental);
        foreach ($items as $articleId => $quantity) {
            $this->rentalItems->save(new RentalItem('ri-' . $id . '-' . $articleId, $id, $articleId, $quantity, false, $now, $now));
        }
    }

    private function subrental(string $id, SubrentalStatus $status, string $articleId, int $quantity, string $from = '2026-06-11', string $unitPrice = '10.00'): void
    {
        $now = new DateTimeImmutable();
        $start = new DateTimeImmutable($from);
        $until = $start->modify('+1 day');
        $this->subrentals->save(new Subrental($id, 'FA-' . $id, 'sup-1', null, $status, $start, $until, $until->setTime(18, 0), false, '0.00', null, null, null, null, null, null, $now, $now));
        $this->subrentals->replaceItems($id, [new SubrentalItem('it-' . $id, $id, 0, $articleId, null, $quantity, SubrentalPricingMode::Flat, $unitPrice)]);
    }

    /** @param array<string, string> $links partner article id => own article id */
    private function partnerRequest(string $id, PartnerRequestStatus $status, int $quantity, array $links): void
    {
        $now = new DateTimeImmutable();
        $this->partnerRequests->save(new PartnerRequest(
            $id, 'partner-1', PartnerRequestDirection::Outgoing, PartnerRequestKind::Material, 'ref-' . $id, $status, 'Stadtfest',
            new DateTimeImmutable('2026-06-10'), new DateTimeImmutable('2026-06-14'), null, null, null, null,
            [new PartnerRequestItem('p-box', 'Box', $quantity)], [], 0, null, [], null, null, null, null, $now, $now, null,
        ));
        $this->links->replaceForRequest($id, $links);
    }

    private function addArticle(string $id, string $name, int $stock, bool $isBundle = false): void
    {
        $now = new DateTimeImmutable();
        $this->articles[$id] = new Article(
            id: $id,
            name: $name,
            manufacturerId: null,
            prefix: null,
            categoryId: null,
            description: null,
            weightValue: null,
            weightUnit: null,
            dimensions: null,
            is19Inch: false,
            heightUnits: null,
            installDepthCm: null,
            purchasePrice: null,
            protectionClass: null,
            hasFirmware: false,
            isBillable: true,
            isActive: true,
            dailyRentalPrice: null,
            createdAt: $now,
            updatedAt: $now,
            isBundle: $isBundle,
        );
        $this->stock[$id] = $stock;
    }
}
