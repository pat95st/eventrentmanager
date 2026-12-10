<?php

declare(strict_types=1);

namespace App\Application\Subrental\Command;

use App\Application\Command\CommandHandlerInterface;
use App\Application\Command\CommandInterface;
use App\Application\Subrental\SubrentalRules;
use App\Domain\Exception\ConflictException;
use App\Domain\Exception\NotFoundException;
use App\Domain\Exception\ValidationException;
use App\Domain\Subrental\SubrentalRepositoryInterface;
use DateTimeImmutable;

/** Records a (partial) delivery of one position from the supplier. */
final class ReceiveSubrentalItemHandler implements CommandHandlerInterface
{
    public function __construct(private readonly SubrentalRepositoryInterface $subrentals)
    {
    }

    public function handle(CommandInterface $command): mixed
    {
        assert($command instanceof ReceiveSubrentalItem);
        $item = $this->subrentals->findItemById($command->itemId);
        if ($item === null) {
            throw new NotFoundException('Position wurde nicht gefunden.');
        }
        $subrental = SubrentalRules::require($this->subrentals, $item->subrentalId);
        if (!$subrental->status->awaitsReturn()) {
            throw new ConflictException('Ein Wareneingang kann nur bei einer bestellten Fremdanmietung erfasst werden.');
        }
        $quantity = filter_var(trim($command->quantity), FILTER_VALIDATE_INT);
        if ($quantity === false || $quantity < 1) {
            throw new ValidationException(['quantity' => 'Bitte eine gültige Menge von mindestens 1 angeben.']);
        }
        if ($quantity > $item->openToReceive()) {
            throw new ValidationException(['quantity' => "Es sind nur noch {$item->openToReceive()} von {$item->quantity} Stück offen."]);
        }
        $item->receivedQuantity += $quantity;
        $this->subrentals->saveItem($item);
        SubrentalRules::advanceStatus($this->subrentals, $subrental, new DateTimeImmutable());

        return null;
    }
}
