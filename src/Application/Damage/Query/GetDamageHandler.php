<?php

declare(strict_types=1);

namespace App\Application\Damage\Query;

use App\Application\Damage\DamageLabels;
use App\Application\Damage\TotalLossValue;
use App\Application\Query\QueryHandlerInterface;
use App\Application\Query\QueryInterface;
use App\Domain\Damage\DamageFileRepositoryInterface;
use App\Domain\Damage\DamageRepositoryInterface;
use App\Domain\Exception\NotFoundException;
use App\Domain\Invoice\InvoiceRepositoryInterface;
use App\Domain\InventoryNumber\InventoryNumberRepositoryInterface;
use App\Domain\Rental\RentalRepositoryInterface;
use App\Domain\Rma\RmaRepositoryInterface;

final class GetDamageHandler implements QueryHandlerInterface
{
    public function __construct(
        private readonly DamageRepositoryInterface $damages,
        private readonly DamageFileRepositoryInterface $files,
        private readonly DamageLabels $labels,
        private readonly InventoryNumberRepositoryInterface $inventoryNumbers,
        private readonly RentalRepositoryInterface $rentals,
        private readonly RmaRepositoryInterface $rmas,
        private readonly InvoiceRepositoryInterface $invoices,
        private readonly TotalLossValue $totalLossValue,
    ) {
    }

    public function handle(QueryInterface $query): DamageDetail
    {
        assert($query instanceof GetDamage);

        $damage = $this->damages->findById($query->damageId)
            ?? throw new NotFoundException('Schaden wurde nicht gefunden.');

        return new DamageDetail(
            damage: $damage,
            files: $this->files->findByDamage($damage->id),
            articleLabel: $this->labels->article($damage->articleId),
            inventoryNumber: $damage->inventoryNumberId !== null ? $this->inventoryNumbers->findById($damage->inventoryNumberId) : null,
            rental: $damage->rentalId !== null ? $this->rentals->findById($damage->rentalId) : null,
            customerName: $this->labels->customer($damage->customerId),
            rma: $damage->rmaId !== null ? $this->rmas->findById($damage->rmaId) : null,
            invoice: $damage->invoiceId !== null ? $this->invoices->findById($damage->invoiceId) : null,
            totalLossValue: $damage->inventoryNumberId !== null ? $this->totalLossValue->forInventoryNumber($damage->inventoryNumberId) : null,
        );
    }
}
