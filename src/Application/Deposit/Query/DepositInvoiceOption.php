<?php

declare(strict_types=1);

namespace App\Application\Deposit\Query;

use App\Domain\Invoice\Invoice;
use App\Domain\Invoice\InvoiceStatus;

/** A damage invoice of the event the deposit can be offset against. */
final class DepositInvoiceOption
{
    public function __construct(
        public readonly Invoice $invoice,
        public readonly int $openCents,
        public readonly int $offsetCents,
    ) {
    }

    public function canOffset(): bool
    {
        return in_array($this->invoice->status, [InvoiceStatus::Draft, InvoiceStatus::Sent], true) && $this->openCents > 0;
    }

    public function label(): string
    {
        return $this->invoice->invoiceNumber ?? 'Entwurf vom ' . $this->invoice->createdAt->format('d.m.Y');
    }
}
