<?php

declare(strict_types=1);

namespace App\Application\Overbooking;

use App\Application\Federation\PartnerMaterialCoverage;
use App\Application\Subrental\ArticleShortage;
use App\Application\Subrental\SubrentalCapacity;
use App\Domain\Article\Article;
use App\Domain\Article\ArticleDisplayName;
use App\Domain\Article\ArticleRepositoryInterface;
use App\Domain\Customer\CustomerRepositoryInterface;
use App\Domain\InventoryNumber\InventoryNumberRepositoryInterface;
use App\Domain\Manufacturer\ManufacturerRepositoryInterface;
use App\Domain\Rental\Rental;
use App\Domain\Rental\RentalIssuedItemRepositoryInterface;
use App\Domain\Rental\RentalItemRepositoryInterface;
use App\Domain\Rental\RentalRepositoryInterface;
use App\Domain\Subrental\SubrentalFilter;
use App\Domain\Subrental\SubrentalRepositoryInterface;
use App\Domain\Subrental\SubrentalStatus;
use App\Domain\Supplier\SupplierRepositoryInterface;
use DateTimeImmutable;

/**
 * Overbooking overview: all events whose occupied period (pickup until
 * return) touches the chosen period and in which at least one planned
 * article is short on its tightest day, counting own stock, subrented
 * material and accepted partner material (see SubrentalCapacity) against
 * what all other events plan. Per short article it suggests alternatives
 * (migration 111) that are free in the period and suppliers the article was
 * subrented from before; open partner requests and subrental drafts are
 * reported as hints only.
 */
final class OverbookingOverviewService
{
    /**
     * Events are looked up by their start/end date; pickups before the start
     * and returns after the end are caught within this margin.
     */
    public const int LOOKAROUND_DAYS = 60;

    public const int DEFAULT_HORIZON_DAYS = 90;

    private const int MAX_SUPPLIERS = 3;

    /** @var array<string, ?Article> */
    private array $articleCache = [];
    /** @var array<string, string> */
    private array $nameCache = [];

    public function __construct(
        private readonly RentalRepositoryInterface $rentals,
        private readonly RentalItemRepositoryInterface $rentalItems,
        private readonly InventoryNumberRepositoryInterface $inventoryNumbers,
        private readonly ArticleRepositoryInterface $articles,
        private readonly ManufacturerRepositoryInterface $manufacturers,
        private readonly SubrentalCapacity $capacity,
        private readonly CustomerRepositoryInterface $customers,
        private readonly ArticleAlternatives $alternatives,
        private readonly RentalIssuedItemRepositoryInterface $issuedItems,
        private readonly SubrentalRepositoryInterface $subrentals,
        private readonly SupplierRepositoryInterface $suppliers,
        private readonly ?PartnerMaterialCoverage $partnerCoverage = null,
    ) {
    }

    public function overview(DateTimeImmutable $from, DateTimeImmutable $to, ?string $search = null): OverbookingOverview
    {
        $from = $from->setTime(0, 0);
        $to = $to->setTime(0, 0);
        [$calculator, $shown, $byId] = $this->calculate($from, $to);
        if ($shown === []) {
            return new OverbookingOverview($from, $to, []);
        }

        $drafts = $this->draftPositions($shown);
        $needle = $search !== null && trim($search) !== '' ? mb_strtolower(trim($search)) : null;
        $result = [];
        foreach ($shown as $rental) {
            $short = $this->shortArticles($calculator, $rental);
            if ($short === []) {
                continue;
            }
            $customerName = $this->customerName($rental->customerId);
            if ($needle !== null && !$this->matches($needle, $rental, $customerName, $short)) {
                continue;
            }
            $pending = $this->partnerCoverage?->pendingForArticles(array_keys($short), $rental->occupiedFrom(), $rental->occupiedUntil()) ?? [];
            $suppliers = $this->supplierSuggestions(array_keys($short));

            $articles = [];
            foreach ($short as $articleId => [$shortage, $coverage]) {
                $movable = $rental->isTour ? 0 : max(0, $shortage->planned - $this->issuedItems->countByRentalAndArticle($rental->id, $articleId));
                $articles[] = new OverbookedArticle(
                    shortage: $shortage,
                    tightestDay: new DateTimeImmutable($coverage['tightestDay']),
                    competitors: $this->competitors($coverage['competitors'], $byId),
                    pendingPartnerRequests: $pending[$articleId] ?? [],
                    subrentalDrafts: $this->draftsFor($drafts, $rental, $articleId),
                    alternatives: $this->alternativeSuggestions($calculator, $rental, $articleId, $shortage->shortage(), $movable),
                    suppliers: $suppliers[$articleId] ?? [],
                    movable: $movable,
                );
            }
            $result[] = new OverbookedRental($rental, $customerName, $articles);
        }

        return new OverbookingOverview($from, $to, $result);
    }

    /**
     * Number of overbooked events in the period and the first of them
     * (dashboard tile), without suggestions.
     *
     * @return array{count: int, next: ?Rental}
     */
    public function summary(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        [$calculator, $shown] = $this->calculate($from->setTime(0, 0), $to->setTime(0, 0));
        $count = 0;
        $next = null;
        foreach ($shown as $rental) {
            if ($this->shortArticles($calculator, $rental) !== []) {
                $count++;
                $next ??= $rental;
            }
        }

        return ['count' => $count, 'next' => $next];
    }

    /**
     * Loads the events of the period plus every event they compete with and
     * feeds them into a calculator.
     *
     * @return array{0: OverbookingCalculator, 1: list<Rental>, 2: array<string, Rental>} calculator, events of the period sorted by start, all loaded events by id
     */
    private function calculate(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        $shown = $this->occupying($from, $to);
        usort($shown, static fn (Rental $a, Rental $b) => [$a->startDate, $a->eventName] <=> [$b->startDate, $b->eventName]);

        $rangeFrom = $from;
        $rangeTo = $to;
        foreach ($shown as $rental) {
            $rangeFrom = min($rangeFrom, $rental->occupiedFrom()->setTime(0, 0));
            $rangeTo = max($rangeTo, $rental->occupiedUntil()->setTime(0, 0));
        }
        $pool = $this->occupying($rangeFrom, $rangeTo);
        $byId = [];
        foreach ($pool as $rental) {
            $byId[$rental->id] = $rental;
        }

        $plannedByRental = [];
        $articleIds = [];
        foreach ($pool as $rental) {
            foreach ($this->rentalItems->findByRental($rental->id) as $item) {
                $plannedByRental[$rental->id][$item->articleId] = ($plannedByRental[$rental->id][$item->articleId] ?? 0) + $item->issueQuantity();
                $articleIds[] = $item->articleId;
            }
        }
        $articleIds = array_values(array_unique($articleIds));
        // Bundles are planned via their components; they have no own stock.
        $articleIds = array_values(array_filter($articleIds, fn (string $id) => !($this->article($id)?->isBundle ?? true)));

        $calculator = new OverbookingCalculator(
            $articleIds === [] ? [] : $this->inventoryNumbers->countActiveByArticles($articleIds),
            $articleIds === [] ? [] : $this->capacity->foreignByDayForArticles($articleIds, $rangeFrom, $rangeTo),
        );
        $wanted = array_flip($articleIds);
        foreach ($pool as $rental) {
            $calculator->addRental($rental->id, $rental->occupiedFrom(), $rental->occupiedUntil(), array_intersect_key($plannedByRental[$rental->id] ?? [], $wanted));
        }

        return [$calculator, $shown, $byId];
    }

    /** @return list<Rental> events whose occupied period overlaps $from..$to */
    private function occupying(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        $margin = '+' . self::LOOKAROUND_DAYS . ' days';
        $candidates = $this->rentals->findOverlapping($from->modify('-' . self::LOOKAROUND_DAYS . ' days'), $to->modify($margin));

        return array_values(array_filter(
            $candidates,
            static fn (Rental $r) => $r->occupiedFrom()->setTime(0, 0) <= $to && $r->occupiedUntil()->setTime(0, 0) >= $from,
        ));
    }

    /** @return array<string, array{0: ArticleShortage, 1: array<string, mixed>}> article id => shortage and raw coverage */
    private function shortArticles(OverbookingCalculator $calculator, Rental $rental): array
    {
        $result = [];
        foreach ($calculator->plannedOf($rental->id) as $articleId => $planned) {
            $coverage = $calculator->coverage($rental->id, $articleId);
            $shortage = new ArticleShortage(
                articleId: $articleId,
                articleName: $this->articleName($articleId),
                planned: $coverage['planned'],
                own: $coverage['own'],
                foreign: $coverage['foreign'],
                reservedByOthers: $coverage['reservedByOthers'],
                available: $coverage['available'],
            );
            if ($shortage->isShort()) {
                $result[$articleId] = [$shortage, $coverage];
            }
        }
        uasort($result, static fn (array $a, array $b) => strcasecmp($a[0]->articleName, $b[0]->articleName));

        return $result;
    }

    /** @return list<AlternativeSuggestion> */
    private function alternativeSuggestions(OverbookingCalculator $calculator, Rental $rental, string $articleId, int $shortage, int $movable): array
    {
        $result = [];
        foreach ($this->alternatives->for($articleId) as $alternativeId) {
            $article = $this->article($alternativeId);
            if ($article === null || $article->isBundle) {
                continue;
            }
            $free = $calculator->hasArticle($alternativeId) ? $calculator->freeDuring($rental->id, $alternativeId) : $this->freeWithoutPlanning($alternativeId, $rental);
            if ($free <= 0) {
                continue;
            }
            $result[] = new AlternativeSuggestion($alternativeId, $this->articleName($alternativeId), $free, max(0, min($free, $shortage, $movable)));
        }

        return $result;
    }

    /** Free quantity of an article that no loaded event plans: own stock plus foreign material on the tightest day. */
    private function freeWithoutPlanning(string $articleId, Rental $rental): int
    {
        $own = $this->inventoryNumbers->countActiveByArticles([$articleId])[$articleId] ?? 0;

        return max(0, $own + $this->capacity->foreignForPeriod($articleId, $rental->occupiedFrom(), $rental->occupiedUntil()));
    }

    /**
     * @param array<string, int> $competitors rental id => quantity
     * @param array<string, Rental> $byId
     * @return list<array{rentalId: string, eventName: string, startDate: DateTimeImmutable, endDate: DateTimeImmutable, quantity: int}>
     */
    private function competitors(array $competitors, array $byId): array
    {
        $result = [];
        foreach ($competitors as $rentalId => $quantity) {
            $rental = $byId[$rentalId] ?? null;
            if ($rental === null || $quantity <= 0) {
                continue;
            }
            $result[] = ['rentalId' => $rental->id, 'eventName' => $rental->eventName, 'startDate' => $rental->startDate, 'endDate' => $rental->endDate, 'quantity' => $quantity];
        }
        usort($result, static fn (array $a, array $b) => $a['startDate'] <=> $b['startDate']);

        return $result;
    }

    /**
     * Article positions of subrental drafts overlapping the shown events.
     *
     * @param list<Rental> $shown
     * @return list<array{from: DateTimeImmutable, until: DateTimeImmutable, id: string, number: string, articleId: string, quantity: int}>
     */
    private function draftPositions(array $shown): array
    {
        $from = min(array_map(static fn (Rental $r) => $r->occupiedFrom()->setTime(0, 0), $shown));
        $until = max(array_map(static fn (Rental $r) => $r->occupiedUntil()->setTime(0, 0), $shown));
        $drafts = $this->subrentals->search(new SubrentalFilter(status: SubrentalStatus::Draft, from: $from, until: $until), 500, 0);
        if ($drafts === []) {
            return [];
        }
        $items = $this->subrentals->findItemsBySubrentals(array_map(static fn ($s) => $s->id, $drafts));
        $result = [];
        foreach ($drafts as $draft) {
            foreach ($items[$draft->id] ?? [] as $item) {
                if ($item->articleId !== null) {
                    $result[] = ['from' => $draft->rentFrom->setTime(0, 0), 'until' => $draft->rentUntil->setTime(0, 0), 'id' => $draft->id, 'number' => $draft->subrentalNumber, 'articleId' => $item->articleId, 'quantity' => $item->quantity];
                }
            }
        }

        return $result;
    }

    /**
     * @param list<array{from: DateTimeImmutable, until: DateTimeImmutable, id: string, number: string, articleId: string, quantity: int}> $drafts
     * @return list<array{id: string, number: string, quantity: int}>
     */
    private function draftsFor(array $drafts, Rental $rental, string $articleId): array
    {
        $result = [];
        foreach ($drafts as $draft) {
            if ($draft['articleId'] === $articleId && $draft['from'] <= $rental->occupiedUntil()->setTime(0, 0) && $draft['until'] >= $rental->occupiedFrom()->setTime(0, 0)) {
                $result[] = ['id' => $draft['id'], 'number' => $draft['number'], 'quantity' => $draft['quantity']];
            }
        }

        return $result;
    }

    /**
     * @param string[] $articleIds
     * @return array<string, list<SupplierSuggestion>>
     */
    private function supplierSuggestions(array $articleIds): array
    {
        $result = [];
        foreach ($this->subrentals->findLatestPositionsForArticles($articleIds, 20) as $articleId => $positions) {
            $seen = [];
            foreach ($positions as [$subrental, $item]) {
                if (isset($seen[$subrental->supplierId]) || count($seen) >= self::MAX_SUPPLIERS) {
                    continue;
                }
                $supplier = $this->suppliers->findById($subrental->supplierId);
                if ($supplier === null) {
                    continue;
                }
                $seen[$subrental->supplierId] = true;
                $result[$articleId][] = new SupplierSuggestion(
                    supplierId: $supplier->id,
                    supplierName: $supplier->name,
                    unitPrice: $item->unitPrice,
                    pricingModeLabel: $item->pricingMode->label(),
                    subrentalId: $subrental->id,
                    subrentalNumber: $subrental->subrentalNumber,
                    rentFrom: $subrental->rentFrom,
                );
            }
        }

        return $result;
    }

    /** @param array<string, array{0: ArticleShortage, 1: array<string, mixed>}> $short */
    private function matches(string $needle, Rental $rental, string $customerName, array $short): bool
    {
        $haystack = [$rental->eventName, $rental->eventLocation ?? '', $customerName];
        foreach ($short as [$shortage]) {
            $haystack[] = $shortage->articleName;
        }

        return str_contains(mb_strtolower(implode("\n", $haystack)), $needle);
    }

    private function customerName(string $customerId): string
    {
        return $this->customers->findById($customerId)?->displayName() ?? '–';
    }

    private function article(string $articleId): ?Article
    {
        if (!array_key_exists($articleId, $this->articleCache)) {
            $this->articleCache[$articleId] = $this->articles->findById($articleId);
        }

        return $this->articleCache[$articleId];
    }

    private function articleName(string $articleId): string
    {
        if (!isset($this->nameCache[$articleId])) {
            $article = $this->article($articleId);
            $manufacturer = $article?->manufacturerId !== null ? $this->manufacturers->findById($article->manufacturerId) : null;
            $this->nameCache[$articleId] = $article !== null ? ArticleDisplayName::of($article, $manufacturer) : $articleId;
        }

        return $this->nameCache[$articleId];
    }
}
