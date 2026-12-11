<?php

declare(strict_types=1);

namespace App\Application\Costing;

use DateTimeImmutable;

/** Raw data for the wear of an event's equipment (migration 203). */
interface WearDataReadModelInterface
{
    /**
     * Units issued to the event: purchase price of the unit (else of the
     * article; null if unknown), category of the article, issue and return.
     *
     * @return list<array{price: ?float, categoryId: ?string, issuedAt: DateTimeImmutable, returnedAt: ?DateTimeImmutable}>
     */
    public function issuedUnits(string $rentalId): array;

    /**
     * Planned articles of the event (incl. tour extras) with the quantity
     * rented from suppliers for it, the purchase price of the article (else
     * the average of its units; null if unknown) and its category.
     *
     * @return list<array{articleId: string, quantity: int, subrented: int, price: ?float, categoryId: ?string}>
     */
    public function plannedArticles(string $rentalId): array;
}
