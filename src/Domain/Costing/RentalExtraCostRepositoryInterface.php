<?php

declare(strict_types=1);

namespace App\Domain\Costing;

interface RentalExtraCostRepositoryInterface
{
    public function findById(string $id): ?RentalExtraCost;

    /** @return RentalExtraCost[] in the order they were entered */
    public function findByRental(string $rentalId): array;

    public function save(RentalExtraCost $cost): void;

    public function delete(string $id): void;
}
