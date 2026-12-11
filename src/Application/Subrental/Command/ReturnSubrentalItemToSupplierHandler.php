<?php

declare(strict_types=1);

namespace App\Application\Subrental\Command;

use App\Application\Command\CommandHandlerInterface;
use App\Application\Command\CommandInterface;
use App\Application\Subrental\SubrentalRules;
use App\Domain\Exception\ConflictException;
use App\Domain\Exception\NotFoundException;
use App\Domain\Exception\ValidationException;
use App\Domain\Subrental\SubrentalIssueRepositoryInterface;
use App\Domain\Subrental\SubrentalRepositoryInterface;
use DateTimeImmutable;

/**
 * Records a (partial) return of one position to the supplier. Returns the
 * number of pieces of this position that are still with customers (or
 * missing): booking the return is allowed anyway (e.g. a loss settled with
 * the supplier), the caller shows a warning.
 */
final class ReturnSubrentalItemToSupplierHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly SubrentalRepositoryInterface $subrentals,
        private readonly SubrentalIssueRepositoryInterface $issues,
    ) {
    }

    public function handle(CommandInterface $command): int
    {
        assert($command instanceof ReturnSubrentalItemToSupplier);
        $item = $this->subrentals->findItemById($command->itemId);
        if ($item === null) {
            throw new NotFoundException('Position wurde nicht gefunden.');
        }
        $subrental = SubrentalRules::require($this->subrentals, $item->subrentalId);
        if (!$subrental->status->awaitsReturn()) {
            throw new ConflictException('Eine Rückgabe kann nur bei einer bestellten oder erhaltenen Fremdanmietung erfasst werden.');
        }
        $quantity = filter_var(trim($command->quantity), FILTER_VALIDATE_INT);
        if ($quantity === false || $quantity < 1) {
            throw new ValidationException(['quantity' => 'Bitte eine gültige Menge von mindestens 1 angeben.']);
        }
        if ($quantity > $item->openToReturn()) {
            throw new ValidationException(['quantity' => "Es sind nur {$item->openToReturn()} erhaltene Stück noch nicht zurückgegeben."]);
        }
        $item->returnedQuantity += $quantity;
        $this->subrentals->saveItem($item);
        SubrentalRules::advanceStatus($this->subrentals, $subrental, new DateTimeImmutable());

        $outstanding = 0;
        foreach ($this->issues->findByItems([$item->id]) as $issue) {
            $outstanding += $issue->outstanding();
        }

        return $outstanding;
    }
}
