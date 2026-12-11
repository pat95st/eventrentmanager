<?php

declare(strict_types=1);

namespace App\Application\Subrental\Command;

/**
 * Raw form input of a subrental (header + positions), shared by
 * CreateSubrental and UpdateSubrental. $items = null keeps the positions
 * unchanged (form without position editor).
 */
final class SubrentalInput
{
    /**
     * @param array<int, array{id?: string, article_id?: string, description?: string, quantity?: string, pricing_mode?: string, unit_price?: string, supplier_serials?: string}>|null $items
     */
    public function __construct(
        public readonly string $supplierId,
        public readonly string $rentalId,
        public readonly string $rentFrom,
        public readonly string $rentUntil,
        public readonly string $returnDueDate,
        public readonly string $returnDueTime,
        public readonly bool $directBilling,
        public readonly string $extraCosts,
        public readonly string $extraCostsNote,
        public readonly string $note,
        public readonly ?array $items,
    ) {
    }
}
