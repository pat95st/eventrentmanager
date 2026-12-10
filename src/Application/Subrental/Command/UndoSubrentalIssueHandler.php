<?php

declare(strict_types=1);

namespace App\Application\Subrental\Command;

use App\Application\Command\CommandHandlerInterface;
use App\Application\Command\CommandInterface;
use App\Domain\Exception\NotFoundException;
use App\Domain\Subrental\SubrentalIssueRepositoryInterface;
use DateTimeImmutable;

/**
 * Undoes the pieces of a foreign issue that were not taken back yet
 * (issued is reduced to the returned quantity; the row disappears when
 * nothing remains). Returns the rental id for the redirect.
 */
final class UndoSubrentalIssueHandler implements CommandHandlerInterface
{
    public function __construct(private readonly SubrentalIssueRepositoryInterface $issues)
    {
    }

    public function handle(CommandInterface $command): string
    {
        assert($command instanceof UndoSubrentalIssue);
        $issue = $this->issues->findById($command->issueId);
        if ($issue === null) {
            throw new NotFoundException('Ausgabe wurde nicht gefunden.');
        }
        if ($issue->quantityReturned === 0) {
            $this->issues->delete($issue->id);
        } else {
            $issue->quantityIssued = $issue->quantityReturned;
            $issue->updatedAt = new DateTimeImmutable();
            $this->issues->save($issue);
        }

        return $issue->rentalId;
    }
}
