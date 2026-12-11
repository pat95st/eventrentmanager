<?php

declare(strict_types=1);

namespace Tests\Support\Fakes;

use App\Domain\Subrental\Subrental;
use App\Domain\Subrental\SubrentalFilter;
use App\Domain\Subrental\SubrentalItem;
use App\Domain\Subrental\SubrentalRepositoryInterface;
use DateTimeImmutable;

final class InMemorySubrentalRepository implements SubrentalRepositoryInterface
{
    /** @var array<string, Subrental> */
    public array $subrentals = [];
    /** @var array<string, SubrentalItem> */
    public array $items = [];

    public function save(Subrental $subrental): void
    {
        $this->subrentals[$subrental->id] = $subrental;
    }

    public function findById(string $id): ?Subrental
    {
        return $this->subrentals[$id] ?? null;
    }

    public function delete(string $id): void
    {
        unset($this->subrentals[$id]);
        $this->items = array_filter($this->items, static fn (SubrentalItem $i) => $i->subrentalId !== $id);
    }

    public function search(SubrentalFilter $filter, int $limit, int $offset): array
    {
        return array_slice($this->filter($filter), $offset, $limit);
    }

    public function countSearch(SubrentalFilter $filter): int
    {
        return count($this->filter($filter));
    }

    public function findByRental(string $rentalId): array
    {
        return array_values(array_filter($this->subrentals, static fn (Subrental $s) => $s->rentalId === $rentalId));
    }

    public function findBySupplier(string $supplierId): array
    {
        return array_values(array_filter($this->subrentals, static fn (Subrental $s) => $s->supplierId === $supplierId));
    }

    public function findActiveOverlapping(DateTimeImmutable $from, DateTimeImmutable $until): array
    {
        return array_values(array_filter(
            $this->subrentals,
            static fn (Subrental $s) => $s->status->isActive() && $s->overlaps($from, $until)
        ));
    }

    public function findAwaitingReturnDueBefore(DateTimeImmutable $before): array
    {
        $result = array_values(array_filter(
            $this->subrentals,
            static fn (Subrental $s) => $s->status->awaitsReturn() && $s->returnDueAt < $before
        ));
        usort($result, static fn (Subrental $a, Subrental $b) => $a->returnDueAt <=> $b->returnDueAt);

        return $result;
    }

    public function findItemsBySubrental(string $subrentalId): array
    {
        $items = array_values(array_filter($this->items, static fn (SubrentalItem $i) => $i->subrentalId === $subrentalId));
        usort($items, static fn (SubrentalItem $a, SubrentalItem $b) => $a->sortOrder <=> $b->sortOrder);

        return $items;
    }

    public function findItemsBySubrentals(array $subrentalIds): array
    {
        $result = [];
        foreach (array_unique($subrentalIds) as $id) {
            $items = $this->findItemsBySubrental($id);
            if ($items !== []) {
                $result[$id] = $items;
            }
        }

        return $result;
    }

    public function findItemById(string $id): ?SubrentalItem
    {
        return $this->items[$id] ?? null;
    }

    public function findLatestPositionsForArticles(array $articleIds, int $limitPerArticle): array
    {
        $result = [];
        foreach (array_unique($articleIds) as $articleId) {
            $rows = [];
            foreach ($this->items as $item) {
                $subrental = $this->subrentals[$item->subrentalId] ?? null;
                if ($item->articleId === $articleId && $subrental !== null && $subrental->status !== \App\Domain\Subrental\SubrentalStatus::Cancelled) {
                    $rows[] = [$subrental, $item];
                }
            }
            usort($rows, static fn (array $a, array $b) => [$b[0]->rentFrom, $b[0]->createdAt] <=> [$a[0]->rentFrom, $a[0]->createdAt]);
            if ($rows !== []) {
                $result[$articleId] = array_slice($rows, 0, $limitPerArticle);
            }
        }

        return $result;
    }

    public function isArticleUsed(string $articleId): bool
    {
        foreach ($this->items as $item) {
            if ($item->articleId === $articleId) {
                return true;
            }
        }

        return false;
    }

    public function saveItem(SubrentalItem $item): void
    {
        $this->items[$item->id] = $item;
    }

    public function replaceItems(string $subrentalId, array $items): void
    {
        $this->items = array_filter($this->items, static fn (SubrentalItem $i) => $i->subrentalId !== $subrentalId);
        foreach ($items as $item) {
            $this->items[$item->id] = $item;
        }
    }

    /** @return Subrental[] */
    private function filter(SubrentalFilter $filter): array
    {
        return array_values(array_filter($this->subrentals, static function (Subrental $s) use ($filter): bool {
            if ($filter->status !== null && $s->status !== $filter->status) {
                return false;
            }
            if ($filter->supplierId !== null && $s->supplierId !== $filter->supplierId) {
                return false;
            }
            if ($filter->returnDueBefore !== null && !($s->status->awaitsReturn() && $s->returnDueAt < $filter->returnDueBefore)) {
                return false;
            }

            return true;
        }));
    }
}
