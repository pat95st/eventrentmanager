<?php

declare(strict_types=1);

namespace App\Application\Subrental\Query;

use App\Application\Query\QueryHandlerInterface;
use App\Application\Query\QueryInterface;
use App\Application\Subrental\SubrentalRules;
use App\Domain\Receipt\ReceiptRepositoryInterface;
use App\Domain\Subrental\SubrentalIssueRepositoryInterface;
use App\Domain\Subrental\SubrentalRepositoryInterface;

final class GetSubrentalHandler implements QueryHandlerInterface
{
    public function __construct(
        private readonly SubrentalRepositoryInterface $subrentals,
        private readonly SubrentalIssueRepositoryInterface $issues,
        private readonly SubrentalReadModel $readModel,
        private readonly ReceiptRepositoryInterface $receipts,
    ) {
    }

    public function handle(QueryInterface $query): SubrentalDetail
    {
        assert($query instanceof GetSubrental);
        $subrental = SubrentalRules::require($this->subrentals, $query->id);
        $entry = $this->readModel->entry($subrental);

        return new SubrentalDetail(
            entry: $entry,
            receipt: $subrental->receiptId !== null ? $this->receipts->findById($subrental->receiptId) : null,
            receiptOptions: $subrental->directBilling ? [] : $this->receipts->search(null, $subrental->supplierId, null, null, 100, 0),
            itemsEditable: SubrentalRules::itemsEditable($subrental, array_map(static fn ($view) => $view->item, $entry->items), $this->issues),
        );
    }
}
