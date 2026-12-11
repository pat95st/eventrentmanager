<?php

declare(strict_types=1);

namespace Tests\Support\Fakes;

use App\Domain\Costing\RentalExtraCost;
use App\Domain\Costing\RentalExtraCostRepositoryInterface;

final class InMemoryRentalExtraCostRepository implements RentalExtraCostRepositoryInterface
{
    /** @var array<string, RentalExtraCost> */
    private array $costs = [];

    public function findById(string $id): ?RentalExtraCost
    {
        return $this->costs[$id] ?? null;
    }

    public function findByRental(string $rentalId): array
    {
        return array_values(array_filter($this->costs, static fn (RentalExtraCost $c) => $c->rentalId === $rentalId));
    }

    public function save(RentalExtraCost $cost): void
    {
        $this->costs[$cost->id] = $cost;
    }

    public function delete(string $id): void
    {
        unset($this->costs[$id]);
    }
}
