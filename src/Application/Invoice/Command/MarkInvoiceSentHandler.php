<?php

declare(strict_types=1);

namespace App\Application\Invoice\Command;

use App\Application\Command\CommandHandlerInterface;
use App\Application\Command\CommandInterface;
use App\Domain\Exception\ConflictException;
use App\Domain\Exception\NotFoundException;
use App\Domain\Exception\ValidationException;
use App\Domain\Invoice\InvoiceRepositoryInterface;
use App\Domain\Invoice\InvoiceStatus;
use App\Domain\Numbering\NumberedDocumentType;
use App\Application\Settings\PaymentSelection;
use App\Domain\Settings\BankAccountRepositoryInterface;
use App\Domain\Settings\InvoiceSettingsRepositoryInterface;
use App\Domain\Settings\PaymentMethodRepositoryInterface;
use App\Infrastructure\Persistence\Pdo\DocumentNumberSequence;
use DateTimeImmutable;
use PDO;

/**
 * Entwurf -> Versendet. Der einzige Moment, in dem eine Rechnung eine
 * gesetzlich verbindliche Rechnungsnummer erhält (siehe DocumentNumberSequence
 * für die Race-Condition-sichere Vergabe): invoiceNumber wird vergeben,
 * invoiceDate auf heute gesetzt, dueDate = heute + InvoiceSettings::
 * $paymentTermDays, und der aktuelle Stand von InvoiceSettings::
 * $isSmallBusiness/$vatRatePercent wird auf die Rechnung SELBST
 * gesnapshotet (siehe Invoice-Klassen-Doc), damit eine spätere Änderung der
 * firmenweiten Steuereinstellungen diese Rechnung nie rückwirkend verändert.
 *
 * Verlangt zwingend einen zugeordneten Kunden und mindestens eine Position
 * (ValidationException sonst) — eine Rechnung ohne Kunde oder Positionen
 * darf nie eine echte Nummer erhalten.
 *
 * Nummernvergabe UND Speichern der Rechnung laufen in derselben
 * Transaktion: schlägt das Speichern fehl, wird auch die Nummernvergabe
 * zurückgerollt (siehe DocumentNumberSequence-Klassen-Doc).
 */
final class MarkInvoiceSentHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly InvoiceRepositoryInterface $invoices,
        private readonly InvoiceSettingsRepositoryInterface $invoiceSettings,
        private readonly DocumentNumberSequence $numberSequence,
        private readonly PDO $pdo,
        private readonly ?PaymentMethodRepositoryInterface $paymentMethods = null,
        private readonly ?BankAccountRepositoryInterface $bankAccounts = null,
    ) {
    }

    public function handle(CommandInterface $command): mixed
    {
        assert($command instanceof MarkInvoiceSent);

        $invoice = $this->invoices->findById($command->id);
        if ($invoice === null) {
            throw new NotFoundException("Rechnung \"{$command->id}\" wurde nicht gefunden.");
        }

        if ($invoice->status !== InvoiceStatus::Draft) {
            throw new ConflictException('Nur eine Rechnung im Status "Entwurf" kann als versendet markiert werden.');
        }

        if ($invoice->customerId === null) {
            throw new ValidationException(['customerId' => 'Für das Versenden muss der Rechnung zuerst ein Kunde zugeordnet werden.']);
        }

        // Free-text and labor items count as well: damage invoices (migration
        // 192) consist of free-text items only.
        $hasItems = $this->invoices->findItemsByInvoice($invoice->id) !== []
            || $this->invoices->findFreeTextItemsByInvoice($invoice->id) !== []
            || $this->invoices->findLaborItemsByInvoice($invoice->id) !== [];
        if (!$hasItems) {
            throw new ValidationException(['items' => 'Eine Rechnung ohne Positionen kann nicht versendet werden.']);
        }

        $settings = $this->invoiceSettings->get();
        $now = new DateTimeImmutable();

        $this->pdo->beginTransaction();

        try {
            $invoiceNumber = $this->numberSequence->allocateNext(NumberedDocumentType::Invoice);

            $invoice->invoiceNumber = $invoiceNumber;
            $invoice->invoiceDate = $now;
            // Zahlungsziel aus der gewählten (bzw. Standard-)Zahlungsart
            // (Migration 106); nur ohne angelegte Zahlungsart greift noch das
            // alte firmenweite Zahlungsziel aus InvoiceSettings. Zahlungsart
            // und Bankverbindung werden dabei fest auf die Rechnung
            // geschrieben, damit spätere Änderungen des Standards eine
            // versendete Rechnung nicht mehr verändern.
            $paymentMethod = PaymentSelection::resolvePaymentMethod($this->paymentMethods, $invoice->paymentMethodId);
            $paymentTermDays = $paymentMethod?->paymentTermDays ?? $settings->paymentTermDays;
            $invoice->paymentMethodId = $paymentMethod?->id;
            $invoice->bankAccountId = PaymentSelection::resolveBankAccount($this->bankAccounts, $invoice->bankAccountId)?->id;
            $invoice->dueDate = $now->modify('+' . $paymentTermDays . ' days');
            $invoice->isSmallBusiness = $settings->isSmallBusiness;
            // Invoices without VAT (migration 192, e.g. damage invoices) keep 0 %.
            $invoice->vatRatePercent = $invoice->notTaxable ? '0.00' : $settings->vatRatePercent;
            $invoice->status = InvoiceStatus::Sent;
            $invoice->updatedAt = $now;

            $this->invoices->save($invoice);

            $this->pdo->commit();
        } catch (\Throwable $e) {
            $this->pdo->rollBack();

            throw $e;
        }

        return $invoice->invoiceNumber;
    }
}
