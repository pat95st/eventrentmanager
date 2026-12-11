<?php

declare(strict_types=1);

namespace App\Application\OrderConfirmation\Query;

use App\Domain\Customer\Customer;
use App\Domain\Customer\CustomerContact;
use App\Domain\Settings\PaymentMethod;
use App\Domain\OrderConfirmation\OrderConfirmation;
use App\Domain\OrderConfirmation\OrderConfirmationFreeTextItem;
use App\Domain\OrderConfirmation\OrderConfirmationSectionText;
use App\Domain\Pricing\DocumentTotals;

final class OrderConfirmationDetail
{
    /**
     * @param OrderConfirmationItemWithArticle[] $items
     * @param OrderConfirmationFreeTextItem[] $freeTextItems
     * @param OrderConfirmationSectionText[] $sectionTexts
     */
    public function __construct(
        public readonly OrderConfirmation $orderConfirmation,
        public readonly ?Customer $customer,
        public readonly array $items,
        public readonly array $freeTextItems = [],
        public readonly array $sectionTexts = [],
        // Ansprechpartner-Auswahl (Migration 104), siehe
        // InvoiceDetail::$contact für die identische Begründung/Semantik.
        public readonly ?CustomerContact $contact = null,
        // Aufgelöste Zahlungsart (gewählt oder Standard, siehe
        // PaymentSelection) — für Detailansicht und PDF.
        public readonly ?PaymentMethod $paymentMethod = null,
        // Bundles (Migration 107): bundleArticleId => Bestandteile
        // (siehe BundleComponentResolver), für "enthält …" unter der Position.
        /** @var array<string, list<array{articleId: string, label: string, quantity: int}>> */
        public readonly array $bundleComponents = [],
        /** @var array<string, string> Sets (Migration 113): Freitext-Positions-ID => "enthält: …" */
        public readonly array $setContents = [],
        // Umsatzsteuer (Nutzerwunsch Regelbesteuerung): aktueller Stand der
        // Rechnungseinstellungen (Kleinunternehmer ja/nein, Steuersatz),
        // gesetzt von Get*Handler. Angebote/AB werden — anders als versendete
        // Rechnungen — nicht gesnapshotet. null = wie bisher Kleinunternehmer.
        public readonly ?bool $isSmallBusiness = null,
        public readonly ?string $vatRatePercent = null,
        // Travel costs of a tour (migration 182), null = none.
        public readonly ?\App\Domain\TravelCost\TravelCostSection $travelCosts = null,
        // Labor time and sale positions copied from the offer (Migration 205).
        /** @var OrderConfirmationLaborItemWithArticle[] */
        public readonly array $laborItems = [],
        /** @var OrderConfirmationSaleItemWithArticle[] */
        public readonly array $saleItems = [],
    ) {
    }

    /** Sum of the travel cost section (migration 182), added after the discount like labor time. */
    public function travelCostTotal(): float
    {
        return $this->travelCosts?->total() ?? 0.0;
    }

    /** Zwischensumme reiner Mietpreis-Positionen (VOR Zubehörpauschale/Rabatt). */
    public function grandTotal(): float
    {
        $total = 0.0;
        foreach ($this->items as $entry) {
            $total += $entry->lineTotal();
        }

        return $total;
    }

    /** Summe aller Freitext-Posten — fließt mit in die Basis für Zubehörpauschale/Kombirabatt ein, siehe totals(). */
    public function freeTextTotal(): float
    {
        $total = 0.0;
        foreach ($this->freeTextItems as $entry) {
            $total += $entry->lineTotal();
        }

        return $total;
    }

    /** Sum of all labor time positions (after the discount, see totals()). */
    public function laborTimeTotal(): float
    {
        return array_sum(array_map(static fn (OrderConfirmationLaborItemWithArticle $entry) => $entry->lineTotal(), $this->laborItems));
    }

    /** Sum of all sale positions (after the discount, see totals()). */
    public function saleTotal(): float
    {
        return array_sum(array_map(static fn (OrderConfirmationSaleItemWithArticle $entry) => $entry->lineTotal(), $this->saleItems));
    }

    /**
     * Vollständige Summenberechnung, siehe App\Domain\Pricing\
     * DocumentTotals. Eine Auftragsbestätigung kennt (wie ein Angebot) kein
     * eigenes Kleinunternehmer-/Steuersatz-Feld — isSmallBusiness daher
     * bewusst fest auf true, siehe OfferDetail::totals() für die identische
     * Begründung.
     */
    public function totals(): DocumentTotals
    {
        return DocumentTotals::calculate(
            rentalNetTotal: $this->grandTotal(),
            accessoryFlatRateEnabled: $this->orderConfirmation->accessoryFlatRateEnabled,
            accessoryFlatRatePercent: $this->orderConfirmation->accessoryFlatRatePercent,
            discountType: $this->orderConfirmation->discountType,
            discountValue: $this->orderConfirmation->discountValue,
            laborTimeTotal: $this->laborTimeTotal(),
            isSmallBusiness: $this->isSmallBusiness ?? true,
            vatRatePercent: $this->vatRatePercent ?? '0',
            // Freitext-Posten gehören wie bei Angebot/Rechnung zur Basis für
            // Zubehörpauschale/Kombirabatt (Nutzerentscheidung, siehe
            // DocumentTotals::calculate()) — wurden hier zuvor fälschlich
            // als laborTimeTotal NACH dem Rabatt addiert, abweichend von der
            // Live-Summe im Formular.
            freeTextTotal: $this->freeTextTotal(),
            travelCostTotal: $this->travelCostTotal(),
            saleTotal: $this->saleTotal(),
        );
    }

    /**
     * Mischt reguläre Positionen, Freitext-Posten und Zwischentexte in EINE,
     * nach sortOrder sortierte Reihenfolge (orderedRows()-Konzept, siehe
     * OrderConfirmationRow) — für show.php und OrderConfirmationPdfGenerator.
     *
     * @return OrderConfirmationRow[]
     */
    public function orderedRows(): array
    {
        $rows = [];
        foreach ($this->items as $item) {
            $rows[] = OrderConfirmationRow::forItem($item);
        }
        foreach ($this->freeTextItems as $item) {
            $rows[] = OrderConfirmationRow::forFreeTextItem($item);
        }
        foreach ($this->sectionTexts as $sectionText) {
            $rows[] = OrderConfirmationRow::forSectionText($sectionText);
        }

        usort($rows, static fn (OrderConfirmationRow $a, OrderConfirmationRow $b) => $a->sortOrder <=> $b->sortOrder);

        return $rows;
    }
}
