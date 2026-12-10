<?php

declare(strict_types=1);

namespace App\Application\Subrental\Query;

use App\Application\Query\QueryHandlerInterface;
use App\Application\Query\QueryInterface;
use App\Domain\Subrental\SubrentalRepositoryInterface;

final class ListSubrentalsForSupplierHandler implements QueryHandlerInterface
{
    public function __construct(
        private readonly SubrentalRepositoryInterface $subrentals,
        private readonly SubrentalReadModel $readModel,
    ) {
    }

    /** @return SubrentalListEntry[] */
    public function handle(QueryInterface $query): array
    {
        assert($query instanceof ListSubrentalsForSupplier);

        return $this->readModel->entries($this->subrentals->findBySupplier($query->supplierId));
    }
}
