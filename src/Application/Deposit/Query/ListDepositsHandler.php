<?php

declare(strict_types=1);

namespace App\Application\Deposit\Query;

use App\Application\Deposit\DepositOverview;
use App\Application\Deposit\DepositService;
use App\Application\Deposit\DepositStatus;
use App\Application\Query\QueryHandlerInterface;
use App\Application\Query\QueryInterface;
use App\Domain\Deposit\DepositRepositoryInterface;
use App\Domain\Rental\RentalRepositoryInterface;
use DateTimeImmutable;

/** @return DepositOverview[] sorted by event start */
final class ListDepositsHandler implements QueryHandlerInterface
{
    public function __construct(
        private readonly RentalRepositoryInterface $rentals,
        private readonly DepositRepositoryInterface $deposits,
        private readonly DepositService $service,
    ) {
    }

    /** @return DepositOverview[] */
    public function handle(QueryInterface $query): array
    {
        assert($query instanceof ListDeposits);

        $filter = $query->status !== null ? DepositStatus::tryFrom($query->status) : null;
        $today = new DateTimeImmutable('today');
        $rentals = [];
        foreach ($this->rentals->findOverlapping($today->modify('-90 days'), $today->modify('+180 days')) as $rental) {
            $rentals[$rental->id] = $rental;
        }
        foreach ($this->deposits->findAll() as $deposit) {
            if (!isset($rentals[$deposit->rentalId])) {
                $rental = $this->rentals->findById($deposit->rentalId);
                if ($rental !== null) {
                    $rentals[$rental->id] = $rental;
                }
            }
        }

        $result = [];
        foreach ($rentals as $rental) {
            $overview = $this->service->overview($rental);
            $status = $overview->status();
            if ($status === DepositStatus::None || ($filter !== null && $status !== $filter)) {
                continue;
            }
            // Settled deposits of past events only clutter the list unless asked for.
            if ($filter === null && $status === DepositStatus::Settled && $rental->endDate < $today->modify('-30 days')) {
                continue;
            }
            $result[] = $overview;
        }
        usort($result, static fn (DepositOverview $a, DepositOverview $b) => $a->rental->startDate <=> $b->rental->startDate);

        return $result;
    }
}
