<?php

declare(strict_types=1);

namespace App\Application\Subrental\Query;

use App\Application\Query\QueryHandlerInterface;
use App\Application\Query\QueryInterface;
use App\Domain\Subrental\SubrentalRepositoryInterface;

/** @return SubrentalListEntry[] subrentals linked to the event */
final class ListSubrentalsForRentalHandler implements QueryHandlerInterface
{
    public function __construct(
        private readonly SubrentalRepositoryInterface $subrentals,
        private readonly SubrentalReadModel $readModel,
    ) {
    }

    /** @return SubrentalListEntry[] */
    public function handle(QueryInterface $query): array
    {
        assert($query instanceof ListSubrentalsForRental);

        return $this->readModel->entries($this->subrentals->findByRental($query->rentalId));
    }
}
