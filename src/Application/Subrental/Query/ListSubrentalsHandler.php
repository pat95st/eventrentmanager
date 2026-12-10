<?php

declare(strict_types=1);

namespace App\Application\Subrental\Query;

use App\Application\Common\PaginatedResult;
use App\Application\Query\QueryHandlerInterface;
use App\Application\Query\QueryInterface;
use App\Domain\Subrental\SubrentalRepositoryInterface;

final class ListSubrentalsHandler implements QueryHandlerInterface
{
    public function __construct(
        private readonly SubrentalRepositoryInterface $subrentals,
        private readonly SubrentalReadModel $readModel,
    ) {
    }

    public function handle(QueryInterface $query): PaginatedResult
    {
        assert($query instanceof ListSubrentals);
        $offset = PaginatedResult::offsetFor($query->page, $query->pageSize);
        $rows = $this->subrentals->search($query->filter, $query->pageSize, $offset);

        return new PaginatedResult($this->readModel->entries($rows), $this->subrentals->countSearch($query->filter), $query->page, $query->pageSize);
    }
}
