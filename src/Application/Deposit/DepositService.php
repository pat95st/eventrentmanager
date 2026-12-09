<?php

declare(strict_types=1);

namespace App\Application\Deposit;

use App\Domain\Deposit\Deposit;
use App\Domain\Deposit\DepositLedger;
use App\Domain\Deposit\DepositOnlinePaymentRepositoryInterface;
use App\Domain\Deposit\DepositRepositoryInterface;
use App\Domain\Deposit\DepositTransactionRepositoryInterface;
use App\Domain\Rental\Rental;
use App\Domain\Rental\RentalIssuedItemRepositoryInterface;
use App\Shared\Uuid;
use DateTimeImmutable;

/** Builds the deposit overview of an event and creates the deposit record on demand. */
final class DepositService
{
    public function __construct(
        private readonly DepositCalculator $calculator,
        private readonly DepositRepositoryInterface $deposits,
        private readonly DepositTransactionRepositoryInterface $transactions,
        private readonly DepositOnlinePaymentRepositoryInterface $onlinePayments,
        private readonly RentalIssuedItemRepositoryInterface $issuedItems,
    ) {
    }

    public function overview(Rental $rental): DepositOverview
    {
        $deposit = $this->deposits->findByRental($rental->id);
        $issued = $this->issuedItems->findByRental($rental->id);
        $returned = $issued !== [] && array_filter($issued, static fn ($item) => $item->returnedAt === null) === [];

        return new DepositOverview(
            $rental,
            $deposit,
            $this->calculator->forRental($rental),
            new DepositLedger($deposit !== null ? $this->transactions->findByDeposit($deposit->id) : []),
            $deposit !== null ? $this->onlinePayments->findByDeposit($deposit->id) : [],
            $returned,
        );
    }

    public function depositFor(Rental $rental): Deposit
    {
        $deposit = $this->deposits->findByRental($rental->id);
        if ($deposit !== null) {
            return $deposit;
        }
        $now = new DateTimeImmutable();
        $deposit = new Deposit(Uuid::v4(), $rental->id, null, null, null, null, $now, $now);
        $this->deposits->save($deposit);

        return $deposit;
    }
}
