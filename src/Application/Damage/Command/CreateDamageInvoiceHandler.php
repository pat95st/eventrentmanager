<?php

declare(strict_types=1);

namespace App\Application\Damage\Command;

use App\Application\Command\CommandHandlerInterface;
use App\Application\Command\CommandInterface;
use App\Application\Damage\DamageLabels;
use App\Domain\Damage\DamageRepositoryInterface;
use App\Domain\Damage\DamageSettingsRepositoryInterface;
use App\Domain\Damage\DamageStatus;
use App\Domain\Exception\NotFoundException;
use App\Domain\Exception\ValidationException;
use App\Domain\Invoice\Invoice;
use App\Domain\Invoice\InvoiceFreeTextItem;
use App\Domain\Invoice\InvoiceKind;
use App\Domain\Invoice\InvoiceRepositoryInterface;
use App\Domain\Invoice\InvoiceStatus;
use App\Domain\Rental\RentalRepositoryInterface;
use App\Shared\Uuid;
use DateTimeImmutable;

/**
 * Bills damages of one event: a draft invoice of kind "damage" with one free
 * text line per damage (actual cost, otherwise the estimate), without
 * accessory flat rate. Whether it carries VAT is fixed now from
 * Settings › Schäden. The damages become "abgerechnet" and point to the
 * invoice; numbering, sending, payment link and dunning work like for any
 * invoice.
 */
final class CreateDamageInvoiceHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly DamageRepositoryInterface $damages,
        private readonly RentalRepositoryInterface $rentals,
        private readonly InvoiceRepositoryInterface $invoices,
        private readonly DamageSettingsRepositoryInterface $settings,
        private readonly DamageLabels $labels,
    ) {
    }

    public function handle(CommandInterface $command): string
    {
        assert($command instanceof CreateDamageInvoice);

        $rental = $this->rentals->findById($command->rentalId)
            ?? throw new NotFoundException("Veranstaltung \"{$command->rentalId}\" wurde nicht gefunden.");

        $ids = array_values(array_unique(array_filter($command->damageIds, static fn ($id) => is_string($id) && $id !== '')));
        if ($ids === []) {
            throw new ValidationException(['damages' => 'Bitte mindestens einen Schaden auswählen.']);
        }

        $selected = [];
        foreach ($ids as $id) {
            $damage = $this->damages->findById($id);
            if ($damage === null || $damage->rentalId !== $rental->id) {
                throw new ValidationException(['damages' => 'Ein ausgewählter Schaden gehört nicht zu dieser Veranstaltung.']);
            }
            if (!$damage->isBillable()) {
                throw new ValidationException(['damages' => "Der Schaden „{$damage->title}“ kann nicht abgerechnet werden: Er muss bewertet sein, vom Kunden zu tragen sein und einen Betrag haben."]);
            }
            $selected[] = $damage;
        }

        $now = new DateTimeImmutable();
        $invoice = new Invoice(
            id: Uuid::v4(),
            customerId: $rental->customerId,
            eventLocation: $rental->eventLocation,
            venueId: $rental->venueId,
            startDate: $rental->startDate,
            endDate: $rental->endDate,
            invoiceNumber: null,
            invoiceDate: null,
            dueDate: null,
            buyerReference: null,
            status: InvoiceStatus::Draft,
            isSmallBusiness: null,
            vatRatePercent: null,
            paidAt: null,
            note: 'Schadensabrechnung zur Veranstaltung „' . $rental->eventName . '“ vom '
                . $rental->startDate->format('d.m.Y') . ' bis ' . $rental->endDate->format('d.m.Y') . '.',
            sourceOfferId: null,
            sourceRentalId: $rental->id,
            createdAt: $now,
            updatedAt: $now,
            accessoryFlatRateEnabled: false,
            accessoryFlatRatePercent: null,
            kind: InvoiceKind::Damage,
            notTaxable: !$this->settings->get()->invoiceTaxable,
        );
        $this->invoices->save($invoice);

        $items = [];
        foreach ($selected as $index => $damage) {
            $items[] = new InvoiceFreeTextItem(
                id: Uuid::v4(),
                invoiceId: $invoice->id,
                description: $this->labels->invoiceLine($damage),
                quantity: '1',
                unitPrice: (string) $damage->billableAmount(),
                sortOrder: $index,
            );
        }
        $this->invoices->replaceFreeTextItems($invoice->id, $items);

        foreach ($selected as $damage) {
            $damage->status = DamageStatus::Abgerechnet;
            $damage->invoiceId = $invoice->id;
            $damage->updatedAt = $now;
            $this->damages->save($damage);
        }

        return $invoice->id;
    }
}
