<?php

declare(strict_types=1);

namespace App\Application\Damage\Query;

use App\Application\Damage\DamageLabels;
use App\Application\Query\QueryHandlerInterface;
use App\Application\Query\QueryInterface;
use App\Domain\Damage\DamageRepositoryInterface;

final class ListDamagesHandler implements QueryHandlerInterface
{
    public function __construct(
        private readonly DamageRepositoryInterface $damages,
        private readonly DamageLabels $labels,
    ) {
    }

    public function handle(QueryInterface $query): DamageListResult
    {
        assert($query instanceof ListDamages);

        $pageSize = max(1, min(500, $query->pageSize));
        $page = max(1, $query->page);
        $entries = [];
        foreach ($this->damages->search($query->filter, $pageSize, ($page - 1) * $pageSize) as $damage) {
            $entries[] = new DamageListEntry(
                damage: $damage,
                articleLabel: $this->labels->article($damage->articleId),
                inventoryNumber: $this->labels->unitNumber($damage->inventoryNumberId),
                customerName: $this->labels->customer($damage->customerId),
                rentalName: $this->labels->rental($damage->rentalId),
            );
        }

        return new DamageListResult(
            entries: $entries,
            total: $this->damages->countSearch($query->filter),
            page: $page,
            pageSize: $pageSize,
            countsByStatus: $this->damages->countByStatus(),
        );
    }
}
