<?php

declare(strict_types=1);

namespace App\Application\Subrental\Command;

use App\Application\Command\CommandHandlerInterface;
use App\Application\Command\CommandInterface;
use App\Application\Subrental\SubrentalIssueService;
use App\Domain\Exception\NotFoundException;
use App\Domain\Exception\ValidationException;
use App\Domain\Rental\RentalRepositoryInterface;
use App\Domain\Subrental\SubrentalIssueRepositoryInterface;
use DateTimeImmutable;

/** Takes foreign pieces of an article back from the customer (return checklist), by quantity only. */
final class ReturnSubrentalMaterialHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly RentalRepositoryInterface $rentals,
        private readonly SubrentalIssueRepositoryInterface $issues,
        private readonly SubrentalIssueService $service,
    ) {
    }

    public function handle(CommandInterface $command): mixed
    {
        assert($command instanceof ReturnSubrentalMaterial);
        $rental = $this->rentals->findById($command->rentalId);
        if ($rental === null) {
            throw new NotFoundException("Veranstaltung \"{$command->rentalId}\" wurde nicht gefunden.");
        }
        $quantity = filter_var(trim($command->quantity), FILTER_VALIDATE_INT);
        if ($quantity === false || $quantity < 1) {
            throw new ValidationException(['quantity' => 'Bitte eine gültige Menge von mindestens 1 angeben.']);
        }
        $outstanding = $this->service->foreignOutstanding($rental->id, $command->articleId);
        if ($quantity > $outstanding) {
            throw new ValidationException(['quantity' => "Es sind nur {$outstanding} Stück fremdes Material dieses Artikels beim Kunden."]);
        }

        $now = new DateTimeImmutable();
        $left = $quantity;
        foreach ($this->service->issuesFor($rental->id, $command->articleId) as $issue) {
            $take = min($left, $issue->outstanding());
            if ($take === 0) {
                continue;
            }
            $issue->quantityReturned += $take;
            $issue->updatedAt = $now;
            $this->issues->save($issue);
            $left -= $take;
            if ($left === 0) {
                break;
            }
        }

        return null;
    }
}
