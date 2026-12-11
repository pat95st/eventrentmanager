<?php

declare(strict_types=1);

namespace App\Application\Article\Command;

use App\Domain\Exception\ValidationException;
use App\Domain\Warehouse\WarehouseRepositoryInterface;

/** Validates the home warehouse of a unit (migration 202). */
trait ResolvesUnitWarehouse
{
    private function resolveWarehouseId(?string $warehouseId, ?WarehouseRepositoryInterface $warehouses): ?string
    {
        $warehouseId = $warehouseId !== null && trim($warehouseId) !== '' ? trim($warehouseId) : null;
        if ($warehouseId !== null && $warehouses !== null && $warehouses->findById($warehouseId) === null) {
            throw new ValidationException(['warehouseId' => 'Bitte ein gültiges Lager auswählen.']);
        }

        return $warehouseId;
    }
}
