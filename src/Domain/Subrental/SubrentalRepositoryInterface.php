<?php

declare(strict_types=1);

namespace App\Domain\Subrental;

use DateTimeImmutable;

interface SubrentalRepositoryInterface
{
    public function save(Subrental $subrental): void;

    public function findById(string $id): ?Subrental;

    public function delete(string $id): void;

    /** @return Subrental[] newest rental period first, at most $limit rows from $offset */
    public function search(SubrentalFilter $filter, int $limit, int $offset): array;

    public function countSearch(SubrentalFilter $filter): int;

    /** @return Subrental[] linked to the event, oldest first */
    public function findByRental(string $rentalId): array;

    /** @return Subrental[] of the supplier, newest first */
    public function findBySupplier(string $supplierId): array;

    /**
     * Active subrentals (see SubrentalStatus::isActive()) whose rental period
     * overlaps $from..$until.
     *
     * @return Subrental[]
     */
    public function findActiveOverlapping(DateTimeImmutable $from, DateTimeImmutable $until): array;

    /**
     * Subrentals still awaiting return (ordered/received) with a return
     * deadline before $before, earliest deadline first.
     *
     * @return Subrental[]
     */
    public function findAwaitingReturnDueBefore(DateTimeImmutable $before): array;

    /** @return SubrentalItem[] sorted by sortOrder */
    public function findItemsBySubrental(string $subrentalId): array;

    /**
     * Items of several subrentals at once.
     *
     * @param string[] $subrentalIds
     * @return array<string, SubrentalItem[]> subrental id => items
     */
    public function findItemsBySubrentals(array $subrentalIds): array;

    public function findItemById(string $id): ?SubrentalItem;

    /**
     * Latest article positions of not cancelled subrentals that ordered the
     * article (overbooking overview: supplier suggestions), newest rental
     * period first, at most $limitPerArticle per article.
     *
     * @param string[] $articleIds
     * @return array<string, list<array{0: Subrental, 1: SubrentalItem}>> article id => positions
     */
    public function findLatestPositionsForArticles(array $articleIds, int $limitPerArticle): array;

    /** Whether any subrental position references the article (blocks deleting it). */
    public function isArticleUsed(string $articleId): bool;

    public function saveItem(SubrentalItem $item): void;

    /** @param SubrentalItem[] $items replaces all positions of the subrental */
    public function replaceItems(string $subrentalId, array $items): void;
}
