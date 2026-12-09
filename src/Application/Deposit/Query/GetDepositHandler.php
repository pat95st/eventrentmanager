<?php

declare(strict_types=1);

namespace App\Application\Deposit\Query;

use App\Application\Deposit\DepositService;
use App\Application\OnlinePayment\PayableInvoiceLookupInterface;
use App\Application\Query\QueryHandlerInterface;
use App\Application\Query\QueryInterface;
use App\Domain\Deposit\DepositRepositoryInterface;
use App\Domain\Deposit\DepositSettingsRepositoryInterface;
use App\Domain\Deposit\Money;
use App\Domain\Exception\NotFoundException;
use App\Domain\Invoice\InvoiceRepositoryInterface;
use App\Domain\OnlinePayment\OnlinePaymentSettingsRepositoryInterface;
use App\Domain\Rental\RentalRepositoryInterface;

final class GetDepositHandler implements QueryHandlerInterface
{
    public function __construct(
        private readonly RentalRepositoryInterface $rentals,
        private readonly DepositService $service,
        private readonly DepositRepositoryInterface $deposits,
        private readonly InvoiceRepositoryInterface $invoices,
        private readonly PayableInvoiceLookupInterface $payableInvoices,
        private readonly DepositSettingsRepositoryInterface $settings,
        private readonly OnlinePaymentSettingsRepositoryInterface $onlineSettings,
    ) {
    }

    public function handle(QueryInterface $query): DepositDetail
    {
        assert($query instanceof GetDeposit);

        $rental = $this->rentals->findById($query->rentalId)
            ?? throw new NotFoundException('Veranstaltung wurde nicht gefunden.');
        $overview = $this->service->overview($rental);

        $options = [];
        foreach ($this->deposits->damageInvoiceIds($rental->id) as $invoiceId) {
            $invoice = $this->invoices->findById($invoiceId);
            if ($invoice === null) {
                continue;
            }
            $payable = $this->payableInvoices->find($invoiceId);
            $options[] = new DepositInvoiceOption(
                $invoice,
                (int) Money::toCents($payable?->amountDue ?? '0'),
                $overview->ledger->offsetForInvoice($invoiceId),
            );
        }

        return new DepositDetail($overview, $options, $this->settings->get(), $this->onlineSettings->get()->isAnyProviderUsable());
    }
}
