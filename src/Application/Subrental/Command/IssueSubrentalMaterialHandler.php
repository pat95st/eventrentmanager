<?php

declare(strict_types=1);

namespace App\Application\Subrental\Command;

use App\Application\Command\CommandHandlerInterface;
use App\Application\Command\CommandInterface;
use App\Application\Subrental\SubrentalIssueService;
use App\Domain\Exception\NotFoundException;
use App\Domain\Exception\ValidationException;
use App\Domain\Rental\RentalRepositoryInterface;
use App\Domain\Subrental\SubrentalIssue;
use App\Domain\Subrental\SubrentalIssueRepositoryInterface;
use App\Shared\Uuid;
use DateTimeImmutable;

/**
 * Hands out foreign (subrented) pieces of an article to an event, by
 * quantity only. Without an explicit position the pieces are taken from
 * the subrental linked to the event first, then from the other subrentals
 * covering the event period.
 */
final class IssueSubrentalMaterialHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly RentalRepositoryInterface $rentals,
        private readonly SubrentalIssueRepositoryInterface $issues,
        private readonly SubrentalIssueService $service,
    ) {
    }

    public function handle(CommandInterface $command): mixed
    {
        assert($command instanceof IssueSubrentalMaterial);
        $rental = $this->rentals->findById($command->rentalId);
        if ($rental === null) {
            throw new NotFoundException("Veranstaltung \"{$command->rentalId}\" wurde nicht gefunden.");
        }
        $quantity = filter_var(trim($command->quantity), FILTER_VALIDATE_INT);
        if ($quantity === false || $quantity < 1) {
            throw new ValidationException(['quantity' => 'Bitte eine gültige Menge von mindestens 1 angeben.']);
        }
        $remaining = $this->service->remainingToIssue($rental, $command->articleId);
        if ($quantity > $remaining) {
            throw new ValidationException(['quantity' => "Für diesen Artikel sind nur noch {$remaining} Stück auszugeben."]);
        }

        $candidates = $this->service->candidates($rental, $command->articleId);
        if ($command->subrentalItemId !== '') {
            $candidates = array_values(array_filter($candidates, static fn (array $c) => $c['item']->id === $command->subrentalItemId));
            if ($candidates === []) {
                throw new ValidationException(['subrentalItemId' => 'Die gewählte Fremdanmietung deckt diese Veranstaltung nicht ab.']);
            }
        }
        $free = array_sum(array_map(static fn (array $c) => $c['free'], $candidates));
        if ($quantity > $free) {
            throw new ValidationException(['quantity' => "Es ist nur noch {$free} Stück fremdes Material für diesen Zeitraum frei."]);
        }

        $now = new DateTimeImmutable();
        $left = $quantity;
        foreach ($candidates as $candidate) {
            if ($left === 0) {
                break;
            }
            $take = min($left, $candidate['free']);
            if ($take === 0) {
                continue;
            }
            $issue = $this->issues->findByRentalAndItem($rental->id, $candidate['item']->id)
                ?? new SubrentalIssue(Uuid::v4(), $rental->id, $candidate['item']->id, $command->articleId, 0, 0, $now, $now);
            $issue->quantityIssued += $take;
            $issue->updatedAt = $now;
            $this->issues->save($issue);
            $left -= $take;
        }

        return null;
    }
}
