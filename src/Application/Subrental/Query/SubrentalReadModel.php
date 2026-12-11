<?php

declare(strict_types=1);

namespace App\Application\Subrental\Query;

use App\Application\Subrental\SubrentalCosts;
use App\Domain\Article\ArticleDisplayName;
use App\Domain\Article\ArticleRepositoryInterface;
use App\Domain\Manufacturer\ManufacturerRepositoryInterface;
use App\Domain\Rental\RentalRepositoryInterface;
use App\Domain\Subrental\Subrental;
use App\Domain\Subrental\SubrentalIssueRepositoryInterface;
use App\Domain\Subrental\SubrentalItem;
use App\Domain\Subrental\SubrentalRepositoryInterface;
use App\Domain\Supplier\SupplierRepositoryInterface;

/** Builds SubrentalListEntry objects (shared by the subrental queries). */
final class SubrentalReadModel
{
    /** @var array<string, string> */
    private array $articleLabels = [];

    public function __construct(
        private readonly SubrentalRepositoryInterface $subrentals,
        private readonly SubrentalIssueRepositoryInterface $issues,
        private readonly SupplierRepositoryInterface $suppliers,
        private readonly RentalRepositoryInterface $rentals,
        private readonly ArticleRepositoryInterface $articles,
        private readonly ManufacturerRepositoryInterface $manufacturers,
    ) {
    }

    /**
     * @param Subrental[] $subrentals
     * @return SubrentalListEntry[]
     */
    public function entries(array $subrentals): array
    {
        $itemsBySubrental = $this->subrentals->findItemsBySubrentals(array_map(static fn (Subrental $s) => $s->id, $subrentals));
        $allItemIds = [];
        foreach ($itemsBySubrental as $items) {
            foreach ($items as $item) {
                $allItemIds[] = $item->id;
            }
        }
        $outstanding = [];
        $issued = [];
        foreach ($this->issues->findByItems($allItemIds) as $issue) {
            $outstanding[$issue->subrentalItemId] = ($outstanding[$issue->subrentalItemId] ?? 0) + $issue->outstanding();
            $issued[$issue->subrentalItemId] = ($issued[$issue->subrentalItemId] ?? 0) + $issue->quantityIssued;
        }

        $entries = [];
        foreach ($subrentals as $subrental) {
            $items = $itemsBySubrental[$subrental->id] ?? [];
            $views = array_map(
                fn (SubrentalItem $item) => new SubrentalItemView(
                    $item,
                    $this->label($item),
                    $item->lineTotal($subrental->days()),
                    $outstanding[$item->id] ?? 0,
                    $issued[$item->id] ?? 0,
                ),
                $items
            );
            $entries[] = new SubrentalListEntry(
                subrental: $subrental,
                supplier: $this->suppliers->findById($subrental->supplierId),
                rental: $subrental->rentalId !== null ? $this->rentals->findById($subrental->rentalId) : null,
                items: $views,
                plannedCost: SubrentalCosts::planned($subrental, $items),
                effectiveCost: SubrentalCosts::effective($subrental, $items),
            );
        }

        return $entries;
    }

    public function entry(Subrental $subrental): SubrentalListEntry
    {
        return $this->entries([$subrental])[0];
    }

    public function label(SubrentalItem $item): string
    {
        if ($item->articleId === null) {
            return (string) $item->description;
        }
        if (!isset($this->articleLabels[$item->articleId])) {
            $article = $this->articles->findById($item->articleId);
            $manufacturer = $article?->manufacturerId !== null ? $this->manufacturers->findById($article->manufacturerId) : null;
            $this->articleLabels[$item->articleId] = $article !== null ? ArticleDisplayName::of($article, $manufacturer) : 'Unbekannter Artikel';
        }

        return $this->articleLabels[$item->articleId];
    }
}
