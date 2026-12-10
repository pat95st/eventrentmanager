<?php

declare(strict_types=1);

namespace App\Application\Supplier\Command;

use App\Application\Command\CommandHandlerInterface;
use App\Application\Command\CommandInterface;
use App\Domain\Exception\ConflictException;
use App\Domain\Exception\NotFoundException;
use App\Domain\Supplier\SupplierRepositoryInterface;

final class DeleteSupplierHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly SupplierRepositoryInterface $suppliers,
        // Subrentals (migration 195) reference the supplier (FK RESTRICT).
        private readonly ?\App\Domain\Subrental\SubrentalRepositoryInterface $subrentals = null,
    ) {
    }

    public function handle(CommandInterface $command): mixed
    {
        assert($command instanceof DeleteSupplier);

        $supplier = $this->suppliers->findById($command->id);
        if ($supplier === null) {
            throw new NotFoundException("Lieferant \"{$command->id}\" wurde nicht gefunden.");
        }

        if ($this->suppliers->isUsedByInventoryNumbers($command->id)) {
            throw new ConflictException('Dieser Lieferant ist noch mindestens einer Inventurnummer zugeordnet. Bitte zuerst die Zuordnung entfernen.');
        }

        if ($this->suppliers->isUsedByReceipts($command->id)) {
            throw new ConflictException('Dieser Lieferant ist noch mindestens einem Beleg zugeordnet. Bitte zuerst die Zuordnung entfernen.');
        }

        if ($this->subrentals !== null && $this->subrentals->countSearch(new \App\Domain\Subrental\SubrentalFilter(supplierId: $command->id)) > 0) {
            throw new ConflictException('Bei diesem Lieferanten gibt es noch Fremdanmietungen. Lieferanten mit Fremdanmietungen können nicht gelöscht werden.');
        }

        $this->suppliers->delete($command->id);

        return null;
    }
}
