<?php

declare(strict_types=1);

namespace App\Application\Subrental\Query;

use App\Application\Query\QueryHandlerInterface;
use App\Application\Query\QueryInterface;
use App\Domain\Subrental\SubrentalRepositoryInterface;
use App\Domain\Subrental\SubrentalSettingsRepositoryInterface;
use DateTimeImmutable;

final class ListSubrentalReturnsDueHandler implements QueryHandlerInterface
{
    public function __construct(
        private readonly SubrentalRepositoryInterface $subrentals,
        private readonly SubrentalSettingsRepositoryInterface $settings,
        private readonly SubrentalReadModel $readModel,
    ) {
    }

    /** @return SubrentalListEntry[] earliest deadline first */
    public function handle(QueryInterface $query): array
    {
        assert($query instanceof ListSubrentalReturnsDue);
        $limit = (new DateTimeImmutable())->modify('+' . max(0, $this->settings->get()->reminderDaysBefore) . ' days');

        return $this->readModel->entries($this->subrentals->findAwaitingReturnDueBefore($limit));
    }
}
