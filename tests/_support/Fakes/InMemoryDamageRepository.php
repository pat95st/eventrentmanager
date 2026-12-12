<?php

declare(strict_types=1);

namespace Tests\Support\Fakes;

use App\Domain\Damage\Damage;
use App\Domain\Damage\DamageFilter;
use App\Domain\Damage\DamageRepositoryInterface;

/** In-memory test double for DamageRepositoryInterface (search filters are not modelled). */
final class InMemoryDamageRepository implements DamageRepositoryInterface
{
    /** @var array<string, Damage> */
    private array $damages = [];

    public function save(Damage $damage): void
    {
        $this->damages[$damage->id] = $damage;
    }

    public function findById(string $id): ?Damage
    {
        return $this->damages[$id] ?? null;
    }

    public function findByRental(string $rentalId): array
    {
        return array_values(array_filter($this->damages, static fn (Damage $d) => $d->rentalId === $rentalId));
    }

    public function findByInventoryNumber(string $inventoryNumberId): array
    {
        return array_values(array_filter($this->damages, static fn (Damage $d) => $d->inventoryNumberId === $inventoryNumberId));
    }

    public function findByIssuedItem(string $issuedItemId): array
    {
        return array_values(array_filter($this->damages, static fn (Damage $d) => $d->issuedItemId === $issuedItemId));
    }

    public function findByInvoice(string $invoiceId): array
    {
        return array_values(array_filter($this->damages, static fn (Damage $d) => $d->invoiceId === $invoiceId));
    }

    public function search(DamageFilter $filter, int $limit, int $offset): array
    {
        return array_slice(array_values($this->damages), $offset, $limit);
    }

    public function countSearch(DamageFilter $filter): int
    {
        return count($this->damages);
    }

    public function countByStatus(): array
    {
        $counts = [];
        foreach ($this->damages as $damage) {
            $counts[$damage->status->value] = ($counts[$damage->status->value] ?? 0) + 1;
        }

        return $counts;
    }

    public function delete(string $id): void
    {
        unset($this->damages[$id]);
    }

    /** @return Damage[] */
    public function all(): array
    {
        return array_values($this->damages);
    }
}
