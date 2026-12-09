<?php

declare(strict_types=1);

namespace App\Application\Damage\Command;

use App\Application\Command\CommandHandlerInterface;
use App\Application\Command\CommandInterface;
use App\Domain\Exception\NotFoundException;
use App\Domain\InventoryNumber\InventoryNumberRepositoryInterface;
use DateTimeImmutable;

final class UnretireInventoryNumberHandler implements CommandHandlerInterface
{
    public function __construct(private readonly InventoryNumberRepositoryInterface $inventoryNumbers)
    {
    }

    public function handle(CommandInterface $command): mixed
    {
        assert($command instanceof UnretireInventoryNumber);

        $unit = $this->inventoryNumbers->findById($command->inventoryNumberId)
            ?? throw new NotFoundException('Inventarnummer wurde nicht gefunden.');
        $unit->retiredAt = null;
        $unit->retiredReason = null;
        $unit->updatedAt = new DateTimeImmutable();
        $this->inventoryNumbers->save($unit);

        return null;
    }
}
