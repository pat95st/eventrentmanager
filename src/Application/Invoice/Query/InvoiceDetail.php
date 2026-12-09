<?php

declare(strict_types=1);

namespace App\Application\Invoice\Query;

use App\Domain\Customer\Customer;
use App\Domain\Customer\CustomerContact;
use App\Domain\Settings\BankAccount;
use App\Domain\Settings\PaymentMethod;
use App\Domain\Invoice\Invoice;
use App\Domain\Pricing\DocumentTotals;
use App\Domain\Settings\InvoiceSettings;

final class InvoiceDetail
{
    /**
     * @param InvoiceItemWithArticle[] $items
     * @param InvoiceLaborItemWithArticle[] $laborItems
     * @param \App\Domain\Invoice\InvoiceFreeTextItem[] $freeTextItems
     * @param \App\Domain\Invoice\InvoiceSectionText[] $sectionTexts
     */
    public function __construct(
        public readonly Invoice $invoice,
        public readonly ?Customer $customer,
        public readonly array $items,
        public readonly array $laborItems,
        public readonly array $freeTextItems = [],
        public readonly array $sectionTexts = [],
        // Ansprechpartner-Auswahl (Migration 104): hat dieser Ansprechpartner
        // eine eigene Adresse (CustomerContact::hasOwnAddress()), zeigen
        // Detailansicht/PDF diese statt der Kundenadresse an — siehe
        // GetInvoiceHandler, InvoicePdfGenerator.
        public readonly ?CustomerContact $contact = null,
        // Aufgelöste Zahlungsart (gewählt oder Standard, siehe
        // PaymentSelection) — für Detailansicht und PDF.
        public readonly ?PaymentMethod $paymentMethod = null,
        // Aufgelöste Bankverbindung (gewählt oder Standardkonto).
        public readonly ?BankAccount $bankAccount = null,
        // Bundles (Migration 107): bundleArticleId => Bestandteile
        // (siehe BundleComponentResolver), für "enthält …" unter der Position.
        /** @var array<string, list<array{articleId: string, label: string, quantity: int}>> */
        public readonly array $bundleComponents = [],
        /** @var array<string, string> Sets (Migration 113): Freitext-Positions-ID => "enthält: …" */
        public readonly array $setContents = [],
        // Travel costs of a tour (migration 182), null = none.
        public readonly ?\App\Domain\TravelCost\TravelCostSection $travelCosts = null,
        // Deposits (migration 194): deposit offset against this (damage) invoice, in cents.
        public readonly int $depositOffsetCents = 0,
    ) {
    }

    /** Zwischensumme reiner Mietpreis-Positionen (VOR Zubehörpauschale/Rabatt) — siehe totals() für die vollständige Berechnung. */
    public function netTotal(): float
    {
        $total = 0.0;
        foreach ($this->items as $entry) {
            $total += $entry->lineTotal();
        }

        return $total;
    }

    /**
     * Zwischensumme der tatsächlichen (nicht pauschalierten) Mietpreis-
     * Positionen — also nur InvoiceItem::$isRentalItem = true. Siehe
     * rentalItemsTotalForDisplay() für den bei aktivem Pauschalpreis
     * (Invoice::$flatRateEnabled) tatsächlich verwendeten Wert.
     */
    public function rentalItemsTotal(): float
    {
        $total = 0.0;
        foreach ($this->items as $entry) {
            if ($entry->item->isRentalItem) {
                $total += $entry->lineTotal();
            }
        }

        return $total;
    }

    /**
     * Zwischensumme der Verkaufs-/Sonstigen Positionen (InvoiceItem::$isRentalItem = false)
     * — bleiben beim Pauschalpreis unberührt und normal einzeln bepreist
     * (siehe DocumentTotals-Klassendoc/Invoice::$flatRateEnabled).
     */
    public function saleItemsTotal(): float
    {
        $total = 0.0;
        foreach ($this->items as $entry) {
            if (!$entry->item->isRentalItem) {
                $total += $entry->lineTotal();
            }
        }

        return $total;
    }

    /** Historisch/legacy Alias — siehe offers/show.php-Äquivalent (grandTotal). Für Rechnungen bewusst als netTotal() benannt, da hier zusätzlich Steuer ausgewiesen wird. */
    public function grandTotal(): float
    {
        return $this->netTotal();
    }

    /** Summe aller Arbeitszeit-Positionen (erscheint auf der Rechnung immer NACH dem Kombirabatt) — siehe totals(). */
    public function laborTimeTotal(): float
    {
        $total = 0.0;
        foreach ($this->laborItems as $entry) {
            $total += $entry->lineTotal();
        }

        return $total;
    }

    /** Summe aller Freitext-Posten (orderedRows()-Konzept) — erscheint wie laborTimeTotal() immer NACH dem Kombirabatt, siehe totals(). */
    public function freeTextTotal(): float
    {
        $total = 0.0;
        foreach ($this->freeTextItems as $entry) {
            $total += $entry->lineTotal();
        }

        return $total;
    }

    /** Sum of the travel cost section (migration 182), added after the discount like labor time. */
    public function travelCostTotal(): float
    {
        return $this->travelCosts?->total() ?? 0.0;
    }

    /**
     * Vollständige Summenberechnung (Mietpreise -> Zubehörpauschale ->
     * Kombirabatt -> Netto/USt/Brutto), siehe App\Domain\Pricing\DocumentTotals.
     * isSmallBusiness/vatRatePercent kommen vom Snapshot der Rechnung
     * (sobald versendet), sonst als Vorschau von den aktuellen InvoiceSettings
     * (identisches Muster wie bisher in invoices/show.php/InvoicePdfGenerator).
     */
    public function totals(InvoiceSettings $invoiceSettings): DocumentTotals
    {
        // Pauschalpreis (siehe Invoice::$flatRateEnabled-Klassendoc): ist er
        // aktiv, zählt flatRateAmount statt der tatsächlichen Summe der
        // Mietpositionen als rentalNetTotal (Zubehörpauschale/Kombirabatt
        // beziehen sich dann auf die Pauschale). Verkaufs-/Sonstige
        // Positionen (saleItemsTotal()) sind davon unberührt und werden wie
        // bei Angeboten als saleTotal NACH Zubehörpauschale/Kombirabatt
        // addiert.
        $rentalNetTotal = $this->invoice->flatRateEnabled && $this->invoice->flatRateAmount !== null
            ? (float) $this->invoice->flatRateAmount
            : $this->rentalItemsTotal();

        return DocumentTotals::calculate(
            rentalNetTotal: $rentalNetTotal,
            accessoryFlatRateEnabled: $this->invoice->accessoryFlatRateEnabled,
            accessoryFlatRatePercent: $this->invoice->accessoryFlatRatePercent,
            discountType: $this->invoice->discountType,
            discountValue: $this->invoice->discountValue,
            laborTimeTotal: $this->laborTimeTotal(),
            isSmallBusiness: $this->invoice->isSmallBusiness ?? $invoiceSettings->isSmallBusiness,
            vatRatePercent: $this->invoice->effectiveVatRatePercent($invoiceSettings->vatRatePercent),
            shippingAmount: $this->invoice->shippingAmount !== null ? (float) $this->invoice->shippingAmount : 0.0,
            saleTotal: $this->saleItemsTotal(),
            freeTextTotal: $this->freeTextTotal(),
            travelCostTotal: $this->travelCostTotal(),
        );
    }

    /**
     * Mischt reguläre Positionen, Freitext-Posten und Zwischentexte in EINE,
     * nach sortOrder sortierte Reihenfolge (orderedRows()-Konzept, siehe
     * InvoiceRow) — für invoices/show.php und InvoicePdfGenerator.
     * Arbeitszeit-Positionen bleiben davon bewusst unberührt und werden
     * weiterhin separat über $laborItems gerendert.
     *
     * @return InvoiceRow[]
     */
    public function orderedRows(): array
    {
        $rows = [];
        foreach ($this->items as $item) {
            $rows[] = InvoiceRow::forItem($item);
        }
        foreach ($this->freeTextItems as $item) {
            $rows[] = InvoiceRow::forFreeTextItem($item);
        }
        foreach ($this->sectionTexts as $sectionText) {
            $rows[] = InvoiceRow::forSectionText($sectionText);
        }

        usort($rows, static fn (InvoiceRow $a, InvoiceRow $b) => $a->sortOrder <=> $b->sortOrder);

        return $rows;
    }
}
