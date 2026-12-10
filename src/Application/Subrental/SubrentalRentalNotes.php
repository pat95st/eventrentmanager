<?php

declare(strict_types=1);

namespace App\Application\Subrental;

use App\Application\Subrental\Query\SubrentalReadModel;
use App\Domain\Rental\Rental;
use App\Domain\Subrental\SubrentalRepositoryInterface;
use App\Domain\Supplier\SupplierRepositoryInterface;
use DateTimeImmutable;

/**
 * Hints of subrentals for an event: return deadlines before the event
 * ends (or before the material is back in the warehouse) and the material
 * a supplier invoices to the organizer directly (must not be charged again
 * on our offer/invoice).
 */
final class SubrentalRentalNotes
{
    public function __construct(
        private readonly SubrentalRepositoryInterface $subrentals,
        private readonly SupplierRepositoryInterface $suppliers,
        private readonly SubrentalReadModel $readModel,
    ) {
    }

    /** @return list<string> */
    public function deadlineWarnings(Rental $rental): array
    {
        $warnings = [];
        $backAt = $rental->occupiedUntil()->setTime(23, 59);
        if ($rental->returnAt !== null && $rental->returnAt > $rental->endDate) {
            $backAt = $rental->returnAt;
        }
        foreach ($this->subrentals->findByRental($rental->id) as $subrental) {
            if (!$subrental->status->awaitsReturn()) {
                continue;
            }
            if ($subrental->returnDueAt < $backAt) {
                $supplier = $this->suppliers->findById($subrental->supplierId)?->name ?? 'Lieferant';
                $warnings[] = sprintf(
                    'Fremdanmietung %s: Die Rückgabefrist an %s (%s) liegt vor dem Ende der Veranstaltung bzw. der Rückkehr ins Lager.',
                    $subrental->subrentalNumber,
                    $supplier,
                    $subrental->returnDueAt->format('d.m.Y H:i')
                );
            }
            if ($subrental->isReturnOverdue(new DateTimeImmutable())) {
                $warnings[] = sprintf('Fremdanmietung %s: Die Rückgabefrist ist überschritten.', $subrental->subrentalNumber);
            }
        }

        return $warnings;
    }

    /**
     * Lines "4× Article (Supplier)" of the active subrentals of the event the
     * supplier invoices to the organizer directly.
     *
     * @return list<array{supplier: string, lines: list<string>}>
     */
    public function directBilledMaterial(string $rentalId): array
    {
        $result = [];
        $active = array_values(array_filter(
            $this->subrentals->findByRental($rentalId),
            static fn ($s) => $s->directBilling && $s->status->isActive()
        ));
        foreach ($this->readModel->entries($active) as $entry) {
            $lines = [];
            foreach ($entry->items as $view) {
                $lines[] = $view->item->quantity . '× ' . $view->label;
            }
            if ((float) $entry->subrental->extraCosts > 0) {
                $lines[] = $entry->subrental->extraCostsNote ?? 'Nebenkosten';
            }
            if ($lines !== []) {
                $result[] = ['supplier' => $entry->supplierName(), 'lines' => $lines];
            }
        }

        return $result;
    }

    /** Text for offers/order confirmations, null without direct billed material. */
    public function directBillingDocumentNote(string $rentalId): ?string
    {
        $groups = $this->directBilledMaterial($rentalId);
        if ($groups === []) {
            return null;
        }
        $parts = [];
        foreach ($groups as $group) {
            $parts[] = 'Folgendes Material wird direkt von ' . $group['supplier'] . ' berechnet: ' . implode(', ', $group['lines']) . '.';
        }

        return implode(' ', $parts);
    }
}
