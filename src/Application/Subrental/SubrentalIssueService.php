<?php

declare(strict_types=1);

namespace App\Application\Subrental;

use App\Domain\Rental\Rental;
use App\Domain\Rental\RentalIssuedItemRepositoryInterface;
use App\Domain\Rental\RentalItemRepositoryInterface;
use App\Domain\Subrental\Subrental;
use App\Domain\Subrental\SubrentalIssue;
use App\Domain\Subrental\SubrentalIssueRepositoryInterface;
use App\Domain\Subrental\SubrentalItem;

/**
 * Foreign material on the issue/return pages of an event: which subrental
 * positions can serve the event (positions of active subrentals covering
 * the event period, the linked subrental first) and how many pieces are
 * physically free (ordered quantity minus pieces still out at customers).
 */
final class SubrentalIssueService
{
    public function __construct(
        private readonly SubrentalCapacity $capacity,
        private readonly SubrentalIssueRepositoryInterface $issues,
        private readonly RentalItemRepositoryInterface $rentalItems,
        private readonly RentalIssuedItemRepositoryInterface $issuedItems,
    ) {
    }

    /**
     * Candidate positions for the event and article with their free quantity.
     *
     * @return list<array{subrental: Subrental, item: SubrentalItem, free: int}>
     */
    public function candidates(Rental $rental, string $articleId): array
    {
        $result = [];
        foreach ($this->capacity->coveringItems($articleId, $rental->startDate, $rental->endDate, $rental->id) as [$subrental, $item]) {
            $outstanding = 0;
            foreach ($this->issues->findByItems([$item->id]) as $issue) {
                $outstanding += $issue->outstanding();
            }
            $result[] = ['subrental' => $subrental, 'item' => $item, 'free' => max(0, $item->quantity - $outstanding)];
        }

        return $result;
    }

    /** Pieces of the article still to hand out to the event (planned minus own and foreign pieces issued). */
    public function remainingToIssue(Rental $rental, string $articleId): int
    {
        $planned = $this->rentalItems->findByRentalAndArticle($rental->id, $articleId)?->issueQuantity() ?? 0;
        $own = $this->issuedItems->countByRentalAndArticle($rental->id, $articleId);

        return max(0, $planned - $own - $this->foreignIssued($rental->id, $articleId));
    }

    public function foreignIssued(string $rentalId, string $articleId): int
    {
        $sum = 0;
        foreach ($this->issuesFor($rentalId, $articleId) as $issue) {
            $sum += $issue->quantityIssued;
        }

        return $sum;
    }

    public function foreignOutstanding(string $rentalId, string $articleId): int
    {
        $sum = 0;
        foreach ($this->issuesFor($rentalId, $articleId) as $issue) {
            $sum += $issue->outstanding();
        }

        return $sum;
    }

    /** @return SubrentalIssue[] */
    public function issuesFor(string $rentalId, string $articleId): array
    {
        return array_values(array_filter(
            $this->issues->findByRental($rentalId),
            static fn (SubrentalIssue $issue) => $issue->articleId === $articleId
        ));
    }
}
