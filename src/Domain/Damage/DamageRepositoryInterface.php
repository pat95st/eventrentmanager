<?php

declare(strict_types=1);

namespace App\Domain\Damage;

interface DamageRepositoryInterface
{
    public function save(Damage $damage): void;

    public function findById(string $id): ?Damage;

    /** @return Damage[] newest first */
    public function findByRental(string $rentalId): array;

    /** @return Damage[] newest first */
    public function findByInventoryNumber(string $inventoryNumberId): array;

    /** @return Damage[] damages reported on this entry of the return checklist */
    public function findByIssuedItem(string $issuedItemId): array;

    /** @return Damage[] damages on this invoice */
    public function findByInvoice(string $invoiceId): array;

    /** @return Damage[] newest first, at most $limit from $offset */
    public function search(DamageFilter $filter, int $limit, int $offset): array;

    public function countSearch(DamageFilter $filter): int;

    /** @return array<string, int> status value => number of damages */
    public function countByStatus(): array;

    public function delete(string $id): void;
}
