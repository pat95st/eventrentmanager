<?php

declare(strict_types=1);

namespace App\Application\Subrental\Command;

use App\Application\Command\CommandHandlerInterface;
use App\Application\Command\CommandInterface;
use App\Application\Subrental\SubrentalRules;
use App\Domain\Exception\ConflictException;
use App\Domain\Subrental\SubrentalIssueRepositoryInterface;
use App\Domain\Subrental\SubrentalItem;
use App\Domain\Subrental\SubrentalRepositoryInterface;
use App\Domain\Subrental\SubrentalStatus;
use DateTimeImmutable;

/**
 * Books the return of everything received to the supplier and sets the
 * status "returned". Returns the number of pieces still with customers
 * (or missing) for a warning.
 */
final class MarkSubrentalReturnedHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly SubrentalRepositoryInterface $subrentals,
        private readonly SubrentalIssueRepositoryInterface $issues,
    ) {
    }

    public function handle(CommandInterface $command): int
    {
        assert($command instanceof MarkSubrentalReturned);
        $subrental = SubrentalRules::require($this->subrentals, $command->id);
        if (!$subrental->status->awaitsReturn()) {
            throw new ConflictException('Nur eine bestellte oder erhaltene Fremdanmietung kann als zurückgegeben markiert werden.');
        }
        $items = $this->subrentals->findItemsBySubrental($subrental->id);
        foreach ($items as $item) {
            if ($item->receivedQuantity === 0 && $subrental->status === SubrentalStatus::Ordered) {
                $item->receivedQuantity = $item->quantity; // nothing booked as received: assume it arrived
            }
            $item->returnedQuantity = max($item->returnedQuantity, $item->receivedQuantity);
            $this->subrentals->saveItem($item);
        }
        $now = new DateTimeImmutable();
        $subrental->status = SubrentalStatus::Returned;
        $subrental->returnedAt = $now;
        $subrental->updatedAt = $now;
        $this->subrentals->save($subrental);

        $outstanding = 0;
        foreach ($this->issues->findByItems(array_map(static fn (SubrentalItem $i) => $i->id, $items)) as $issue) {
            $outstanding += $issue->outstanding();
        }

        return $outstanding;
    }
}
