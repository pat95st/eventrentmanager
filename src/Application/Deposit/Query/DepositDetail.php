<?php

declare(strict_types=1);

namespace App\Application\Deposit\Query;

use App\Application\Deposit\DepositOverview;
use App\Domain\Deposit\DepositSettings;

final class DepositDetail
{
    /** @param DepositInvoiceOption[] $invoices */
    public function __construct(
        public readonly DepositOverview $overview,
        public readonly array $invoices,
        public readonly DepositSettings $settings,
        public readonly bool $onlinePaymentAvailable,
    ) {
    }

    /** @return DepositInvoiceOption[] */
    public function offsettableInvoices(): array
    {
        return array_values(array_filter($this->invoices, static fn (DepositInvoiceOption $o) => $o->canOffset()));
    }
}
