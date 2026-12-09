<?php

declare(strict_types=1);

namespace App\Infrastructure\EInvoice;

use App\Application\Invoice\Query\InvoiceDetail;
use App\Application\InvoiceCorrection\Query\InvoiceCorrectionDetail;
use App\Domain\Customer\Customer;
use App\Domain\Exception\ConflictException;
use App\Domain\LaborTime\LaborTimeBillingUnit;
use App\Domain\Settings\BankAccount;
use App\Domain\Settings\CompanySettings;
use App\Domain\Settings\InvoiceSettings;
use DateTimeImmutable;
use DOMDocument;
use DOMElement;

/**
 * Builds the structured part of a ZUGFeRD 2 / Factur-X invoice: a UN/CEFACT
 * Cross Industry Invoice (CII, D16B) in the profile EN 16931 ("COMFORT").
 * The XML is embedded as factur-x.xml into a PDF/A-3 (see
 * App\Infrastructure\Pdf\SimplePdfWriter::attachFacturX()), which turns the
 * regular invoice PDF into a hybrid ZUGFeRD invoice.
 *
 * Mapping (BT/BG numbers from EN 16931):
 * - Lines (BG-25): rental items (or one line for the flat rental price),
 *   sale items, free-text items, labor time and travel costs.
 * - Accessory flat rate, shipping (charges, BG-21) and the combined discount
 *   (allowance, BG-20) are document-level allowances/charges, so the line
 *   total (BT-106) plus charges minus allowances equals the net total.
 * - All amounts are derived from the rounded line amounts, so the
 *   EN 16931 calculation rules (BR-CO-10 ff.) hold exactly.
 * - Customers have no country field yet: the buyer country (BT-55) is "DE"
 *   (same assumption as XRechnungGenerator); the seller country comes from
 *   the company settings and falls back to "DE".
 *
 * Only finalized documents (with number and date) get an XML.
 */
final class ZugferdXmlGenerator
{
    public const FILENAME = 'factur-x.xml';
    /** Conformance level as written into the XMP metadata of the PDF/A-3. */
    public const CONFORMANCE_LEVEL = 'EN 16931';
    public const GUIDELINE_ID = 'urn:cen.eu:en16931:2017';

    private const NS_RSM = 'urn:un:unece:uncefact:data:standard:CrossIndustryInvoice:100';
    private const NS_RAM = 'urn:un:unece:uncefact:data:standard:ReusableAggregateBusinessInformationEntity:100';
    private const NS_UDT = 'urn:un:unece:uncefact:data:standard:UnqualifiedDataType:100';
    private const NS_QDT = 'urn:un:unece:uncefact:data:standard:QualifiedDataType:100';

    private DOMDocument $dom;

    public function generate(InvoiceDetail $detail, CompanySettings $company, InvoiceSettings $settings): string
    {
        $invoice = $detail->invoice;
        if (!$invoice->isFinalized() || $invoice->invoiceNumber === null || $invoice->invoiceDate === null) {
            throw new ConflictException('Für eine noch nicht versendete Rechnung (ohne Rechnungsnummer) kann keine ZUGFeRD-Rechnung erzeugt werden.');
        }

        $tax = $invoice->isNotTaxable($settings->isSmallBusiness)
            // Invoices without VAT (e.g. damage invoices): exempt like small
            // business invoices, with the note from Settings › Schäden.
            ? ['code' => 'E', 'rate' => '0.00', 'reason' => \App\Infrastructure\Pdf\TaxNote::notTaxable()]
            : $this->taxCategory($invoice->effectiveIsSmallBusiness($settings->isSmallBusiness), $invoice->effectiveVatRatePercent($settings->vatRatePercent), $settings);
        $totals = $detail->totals($settings);

        $lines = $this->invoiceLines($detail);
        $charges = [];
        if ($totals->accessoryFlatRateAmount > 0.0) {
            $charges[] = [true, $totals->accessoryFlatRateAmount, 'Zubehörpauschale'];
        }
        if ($totals->shippingAmount > 0.0) {
            $charges[] = [true, $totals->shippingAmount, 'Versandkosten'];
        }
        if ($totals->discountAmount > 0.0) {
            $charges[] = [false, $totals->discountAmount, 'Kombirabatt'];
        }

        $root = $this->start($invoice->invoiceNumber, '380', $invoice->invoiceDate, $this->sellerNotes($settings));
        $transaction = $this->el($root, 'rsm:SupplyChainTradeTransaction');
        $this->appendLines($transaction, $lines, $tax);
        $this->appendAgreement($transaction, $invoice->buyerReference, $company, $settings, $detail->customer);
        $this->appendDelivery($transaction, $invoice->startDate, $invoice->endDate);

        $paymentTerms = null;
        if ($detail->paymentMethod !== null) {
            $paymentTerms = $detail->paymentMethod->name . ' – '
                . ($invoice->dueDate !== null && $detail->paymentMethod->paymentTermDays > 0
                    ? 'zahlbar bis ' . $invoice->dueDate->format('d.m.Y')
                    : $detail->paymentMethod->termLabel());
            $note = $detail->paymentMethod->renderNote($invoice->dueDate);
            if ($note !== null) {
                $paymentTerms .= '. ' . $note;
            }
        }

        $this->appendSettlement(
            $transaction,
            paymentReference: $invoice->invoiceNumber,
            bankAccount: $detail->bankAccount,
            settings: $settings,
            tax: $tax,
            lines: $lines,
            charges: $charges,
            periodStart: $invoice->startDate,
            periodEnd: $invoice->endDate,
            paymentTerms: $paymentTerms,
            dueDate: $invoice->dueDate,
            rounding: 0.0,
            referencedInvoice: null,
            // Deposit offset against the invoice (migration 194) = paid amount (BT-113).
            prepaid: $detail->depositOffsetCents / 100,
        );

        return $this->finish();
    }

    /**
     * Invoice correction or cancellation invoice: credit note (381) for a
     * negative total, corrected invoice (384) otherwise — same rules as
     * XRechnungGenerator::generateCorrection(), amounts from the credit
     * note's point of view.
     */
    public function generateCorrection(InvoiceCorrectionDetail $detail, CompanySettings $company, InvoiceSettings $settings, ?string $paymentNote = null): string
    {
        $correction = $detail->correction;
        $invoice = $detail->invoice->invoice;
        if ($correction === null || $correction->isDraft() || $correction->correctionNumber === null || $correction->correctionDate === null) {
            throw new ConflictException('Für einen Entwurf kann keine E-Rechnung erzeugt werden – bitte die Rechnungskorrektur zuerst ausstellen.');
        }

        $isCredit = $correction->grossTotal() < 0;
        $sign = $isCredit ? -1.0 : 1.0;
        $tax = $this->taxCategory($correction->isSmallBusiness, $correction->vatRatePercent, $settings);

        $lines = [];
        foreach ($correction->lines as $line) {
            $lines[] = $this->line($line->description, null, (float) $line->quantity, 'C62', (float) $line->unitPrice, $sign * $line->lineTotal());
        }

        $notes = [['Content' => $correction->type->label() . ' zu Rechnung ' . ($invoice->invoiceNumber ?? '') . '. Grund: ' . $correction->reason, 'SubjectCode' => null]];
        $root = $this->start($correction->correctionNumber, $isCredit ? '381' : '384', $correction->correctionDate, array_merge($notes, $this->sellerNotes($settings)));
        $transaction = $this->el($root, 'rsm:SupplyChainTradeTransaction');
        $this->appendLines($transaction, $lines, $tax);
        $this->appendAgreement($transaction, $invoice->buyerReference, $company, $settings, $detail->invoice->customer);
        $this->appendDelivery($transaction, $invoice->startDate, $invoice->endDate);
        $this->appendSettlement(
            $transaction,
            paymentReference: $correction->correctionNumber,
            bankAccount: $detail->invoice->bankAccount,
            settings: $settings,
            tax: $tax,
            lines: $lines,
            charges: [],
            periodStart: $invoice->startDate,
            periodEnd: $invoice->endDate,
            paymentTerms: $paymentNote !== null && trim($paymentNote) !== '' ? $paymentNote : null,
            dueDate: null,
            rounding: $sign * $correction->roundingAmount(),
            referencedInvoice: $invoice->invoiceNumber !== null ? [$invoice->invoiceNumber, $invoice->invoiceDate] : null,
        );

        return $this->finish();
    }

    /**
     * @return list<array{name: string, description: ?string, quantity: float, unit: string, price: float, amount: float}>
     */
    private function invoiceLines(InvoiceDetail $detail): array
    {
        $invoice = $detail->invoice;
        $lines = [];
        $flatRate = $invoice->flatRateEnabled && $invoice->flatRateAmount !== null;
        $flatRateContents = [];

        foreach ($detail->items as $entry) {
            if ($flatRate && $entry->item->isRentalItem) {
                $flatRateContents[] = $entry->item->quantity . ' × ' . $entry->displayName();
                continue;
            }
            $lines[] = $this->line($entry->displayName(), $entry->item->lineNote, (float) $entry->item->quantity, 'C62', (float) $entry->item->unitPricePerDay, $entry->lineTotal());
        }
        if ($flatRate) {
            array_unshift($lines, $this->line(
                'Pauschalpreis Miete',
                $flatRateContents !== [] ? 'enthält: ' . implode(', ', $flatRateContents) : null,
                1.0,
                'C62',
                (float) $invoice->flatRateAmount,
                (float) $invoice->flatRateAmount,
            ));
        }

        foreach ($detail->freeTextItems as $item) {
            $lines[] = $this->line($item->description, $detail->setContents[$item->id] ?? null, (float) $item->quantity, 'C62', (float) $item->unitPrice, $item->lineTotal());
        }

        foreach ($detail->laborItems as $entry) {
            $unit = $entry->item->billingUnit === LaborTimeBillingUnit::Day ? 'DAY' : 'HUR';
            $lines[] = $this->line($entry->laborTimeArticle->name, null, (float) $entry->item->hours, $unit, (float) $entry->item->unitRatePerHour, $entry->lineTotal());
        }

        foreach ($detail->travelCosts->lines ?? [] as $travelLine) {
            $name = 'Fahrtkosten: ' . ($travelLine->tripDate !== null ? $travelLine->tripDate->format('d.m.Y') . ' ' : '') . $travelLine->description;
            $lines[] = $this->line($name, $travelLine->detail, (float) $travelLine->kilometers, 'KMT', (float) $travelLine->ratePerKm, $travelLine->lineTotal());
        }

        return $lines;
    }

    /**
     * One invoice line. The net price (BT-146) must not be negative (BR-27):
     * negative lines get a negative quantity instead.
     *
     * @return array{name: string, description: ?string, quantity: float, unit: string, price: float, amount: float}
     */
    private function line(string $name, ?string $description, float $quantity, string $unit, float $price, float $amount): array
    {
        $amount = round($amount, 2);
        $price = abs($price);
        $quantity = abs($quantity);
        if ($amount < 0) {
            $quantity = -$quantity;
        }
        $name = trim($name) !== '' ? trim($name) : 'Position';
        $description = $description !== null && trim($description) !== '' ? trim($description) : null;

        return ['name' => $name, 'description' => $description, 'quantity' => $quantity, 'unit' => $unit, 'price' => $price, 'amount' => $amount];
    }

    /** @return array{code: string, rate: string, reason: ?string} */
    private function taxCategory(bool $isSmallBusiness, string $vatRatePercent, InvoiceSettings $settings): array
    {
        if ($isSmallBusiness) {
            return ['code' => 'E', 'rate' => '0.00', 'reason' => $settings->smallBusinessNoteText()];
        }
        $rate = (float) $vatRatePercent;
        if ($rate <= 0.0) {
            return ['code' => 'Z', 'rate' => '0.00', 'reason' => null];
        }

        return ['code' => 'S', 'rate' => $this->decimal($rate, 2), 'reason' => null];
    }

    /** @return list<array{Content: string, SubjectCode: ?string}> */
    private function sellerNotes(InvoiceSettings $settings): array
    {
        $parts = array_filter([
            trim((string) $settings->legalForm) !== '' ? 'Rechtsform: ' . trim((string) $settings->legalForm) : null,
            trim((string) $settings->managingDirectors) !== '' ? 'Geschäftsführung: ' . trim((string) $settings->managingDirectors) : null,
            $settings->registerLine() !== null ? 'Registereintrag: ' . $settings->registerLine() : null,
        ]);

        return $parts === [] ? [] : [['Content' => implode(', ', $parts), 'SubjectCode' => 'REG']];
    }

    /** @param list<array{Content: string, SubjectCode: ?string}> $notes */
    private function start(string $number, string $typeCode, DateTimeImmutable $issueDate, array $notes): DOMElement
    {
        $this->dom = new DOMDocument('1.0', 'UTF-8');
        $this->dom->formatOutput = true;
        $root = $this->dom->createElementNS(self::NS_RSM, 'rsm:CrossIndustryInvoice');
        $root->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:qdt', self::NS_QDT);
        $root->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:ram', self::NS_RAM);
        $root->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:udt', self::NS_UDT);
        $this->dom->appendChild($root);

        $context = $this->el($root, 'rsm:ExchangedDocumentContext');
        $this->text($this->el($context, 'ram:GuidelineSpecifiedDocumentContextParameter'), 'ram:ID', self::GUIDELINE_ID);

        $document = $this->el($root, 'rsm:ExchangedDocument');
        $this->text($document, 'ram:ID', $number); // BT-1
        $this->text($document, 'ram:TypeCode', $typeCode); // BT-3
        $this->date($document, 'ram:IssueDateTime', $issueDate); // BT-2
        foreach ($notes as $note) { // BG-1
            $included = $this->el($document, 'ram:IncludedNote');
            $this->text($included, 'ram:Content', $note['Content']);
            if ($note['SubjectCode'] !== null) {
                $this->text($included, 'ram:SubjectCode', $note['SubjectCode']);
            }
        }

        return $root;
    }

    /**
     * @param list<array{name: string, description: ?string, quantity: float, unit: string, price: float, amount: float}> $lines
     * @param array{code: string, rate: string, reason: ?string} $tax
     */
    private function appendLines(DOMElement $transaction, array $lines, array $tax): void
    {
        foreach ($lines as $index => $line) {
            $item = $this->el($transaction, 'ram:IncludedSupplyChainTradeLineItem');
            $this->text($this->el($item, 'ram:AssociatedDocumentLineDocument'), 'ram:LineID', (string) ($index + 1)); // BT-126

            $product = $this->el($item, 'ram:SpecifiedTradeProduct');
            $this->text($product, 'ram:Name', $line['name']); // BT-153
            if ($line['description'] !== null) {
                $this->text($product, 'ram:Description', $line['description']); // BT-154
            }

            $agreement = $this->el($item, 'ram:SpecifiedLineTradeAgreement');
            $this->text($this->el($agreement, 'ram:NetPriceProductTradePrice'), 'ram:ChargeAmount', $this->decimal($line['price'], 4, 2)); // BT-146

            $delivery = $this->el($item, 'ram:SpecifiedLineTradeDelivery');
            $this->text($delivery, 'ram:BilledQuantity', $this->decimal($line['quantity'], 4, 0), ['unitCode' => $line['unit']]); // BT-129/130

            $settlement = $this->el($item, 'ram:SpecifiedLineTradeSettlement');
            $lineTax = $this->el($settlement, 'ram:ApplicableTradeTax');
            $this->text($lineTax, 'ram:TypeCode', 'VAT');
            $this->text($lineTax, 'ram:CategoryCode', $tax['code']); // BT-151
            $this->text($lineTax, 'ram:RateApplicablePercent', $tax['rate']); // BT-152
            $this->text($this->el($settlement, 'ram:SpecifiedTradeSettlementLineMonetarySummation'), 'ram:LineTotalAmount', $this->money($line['amount'])); // BT-131
        }
    }

    private function appendAgreement(DOMElement $transaction, ?string $buyerReference, CompanySettings $company, InvoiceSettings $settings, ?Customer $customer): void
    {
        $agreement = $this->el($transaction, 'ram:ApplicableHeaderTradeAgreement');
        if ($buyerReference !== null && trim($buyerReference) !== '') {
            $this->text($agreement, 'ram:BuyerReference', trim($buyerReference)); // BT-10
        }

        // --- BG-4 Seller ---------------------------------------------------
        $seller = $this->el($agreement, 'ram:SellerTradeParty');
        $vatId = $this->clean($settings->vatId);
        $taxNumber = $this->clean($settings->taxNumber);
        $registerNumber = $this->clean($settings->registerNumber);
        // BR-CO-26 needs a seller identifier, legal registration or VAT ID:
        // without VAT ID and register number the tax number is used as
        // seller identifier (BT-29).
        if ($vatId === null && $registerNumber === null && $taxNumber !== null) {
            $this->text($seller, 'ram:ID', $taxNumber);
        }
        $this->text($seller, 'ram:Name', $this->clean($company->name) ?? 'Unbekannt'); // BT-27
        if ($registerNumber !== null) {
            $this->text($this->el($seller, 'ram:SpecifiedLegalOrganization'), 'ram:ID', $registerNumber); // BT-30
        }
        $phone = $this->clean($company->phone);
        $email = $this->clean($company->email);
        if ($phone !== null || $email !== null) { // BG-6
            $contact = $this->el($seller, 'ram:DefinedTradeContact');
            $this->text($contact, 'ram:PersonName', $this->clean($settings->managingDirectors) ?? ($this->clean($company->name) ?? 'Kontakt'));
            if ($phone !== null) {
                $this->text($this->el($contact, 'ram:TelephoneUniversalCommunication'), 'ram:CompleteNumber', $phone);
            }
            if ($email !== null) {
                $this->text($this->el($contact, 'ram:EmailURIUniversalCommunication'), 'ram:URIID', $email);
            }
        }
        $this->address($seller, $company->postalCode, $company->street, null, $company->city, self::countryCode($company->country)); // BG-5
        if ($email !== null) {
            $this->text($this->el($seller, 'ram:URIUniversalCommunication'), 'ram:URIID', $email, ['schemeID' => 'EM']); // BT-34
        }
        if ($vatId !== null) {
            $this->text($this->el($seller, 'ram:SpecifiedTaxRegistration'), 'ram:ID', str_replace(' ', '', $vatId), ['schemeID' => 'VA']); // BT-31
        }
        if ($taxNumber !== null) {
            $this->text($this->el($seller, 'ram:SpecifiedTaxRegistration'), 'ram:ID', $taxNumber, ['schemeID' => 'FC']); // BT-32
        }

        // --- BG-7 Buyer ----------------------------------------------------
        $buyer = $this->el($agreement, 'ram:BuyerTradeParty');
        if ($customer !== null) {
            $this->text($buyer, 'ram:ID', $customer->customerNumber); // BT-46
        }
        $this->text($buyer, 'ram:Name', $this->clean($customer?->displayName()) ?? 'Unbekannt'); // BT-44
        $this->address($buyer, $customer?->postalCode, $customer?->street, $customer?->addressLine2, $customer?->city, 'DE'); // BG-8
        $buyerEmail = $this->clean($customer?->email);
        if ($buyerEmail !== null) {
            $this->text($this->el($buyer, 'ram:URIUniversalCommunication'), 'ram:URIID', $buyerEmail, ['schemeID' => 'EM']); // BT-49
        }
    }

    private function appendDelivery(DOMElement $transaction, ?DateTimeImmutable $start, ?DateTimeImmutable $end): void
    {
        $delivery = $this->el($transaction, 'ram:ApplicableHeaderTradeDelivery');
        // BT-72 actual delivery date only if there is no service period (BG-14).
        $single = $start === null ? $end : ($end === null ? $start : null);
        if ($single !== null) {
            $this->date($this->el($delivery, 'ram:ActualDeliverySupplyChainEvent'), 'ram:OccurrenceDateTime', $single);
        }
    }

    /**
     * @param array{code: string, rate: string, reason: ?string} $tax
     * @param list<array{name: string, description: ?string, quantity: float, unit: string, price: float, amount: float}> $lines
     * @param list<array{0: bool, 1: float, 2: string}> $charges [isCharge, amount, reason]
     * @param array{0: string, 1: ?DateTimeImmutable}|null $referencedInvoice
     */
    private function appendSettlement(
        DOMElement $transaction,
        string $paymentReference,
        ?BankAccount $bankAccount,
        InvoiceSettings $settings,
        array $tax,
        array $lines,
        array $charges,
        ?DateTimeImmutable $periodStart,
        ?DateTimeImmutable $periodEnd,
        ?string $paymentTerms,
        ?DateTimeImmutable $dueDate,
        float $rounding,
        ?array $referencedInvoice,
        float $prepaid = 0.0,
    ): void {
        $lineTotal = 0.0;
        foreach ($lines as $line) {
            $lineTotal += $line['amount'];
        }
        $lineTotal = round($lineTotal, 2);
        $chargeTotal = 0.0;
        $allowanceTotal = 0.0;
        foreach ($charges as [$isCharge, $amount]) {
            if ($isCharge) {
                $chargeTotal += round($amount, 2);
            } else {
                $allowanceTotal += round($amount, 2);
            }
        }
        $basis = round($lineTotal + $chargeTotal - $allowanceTotal, 2);
        $taxAmount = round($basis * (float) $tax['rate'] / 100, 2);
        $grandTotal = round($basis + $taxAmount, 2);
        $rounding = round($rounding, 2);
        $prepaid = max(0.0, min(round($prepaid, 2), $grandTotal));
        $duePayable = round($grandTotal + $rounding - $prepaid, 2);

        $settlement = $this->el($transaction, 'ram:ApplicableHeaderTradeSettlement');
        $this->text($settlement, 'ram:PaymentReference', $paymentReference); // BT-83
        $this->text($settlement, 'ram:InvoiceCurrencyCode', 'EUR'); // BT-5

        // --- BG-16 Payment instructions (SEPA credit transfer) -------------
        $iban = $bankAccount?->iban ?? $this->clean($settings->iban);
        $iban = $iban !== null ? str_replace(' ', '', $iban) : null;
        if ($iban !== null && $iban !== '') {
            $accountName = $bankAccount !== null ? ($bankAccount->accountHolder ?? $bankAccount->bankName) : $settings->bankName;
            $bic = $this->clean($bankAccount !== null ? $bankAccount->bic : $settings->bic);
            $means = $this->el($settlement, 'ram:SpecifiedTradeSettlementPaymentMeans');
            $this->text($means, 'ram:TypeCode', '58'); // BT-81
            $account = $this->el($means, 'ram:PayeePartyCreditorFinancialAccount');
            $this->text($account, 'ram:IBANID', $iban); // BT-84
            if ($this->clean($accountName) !== null) {
                $this->text($account, 'ram:AccountName', $this->clean($accountName)); // BT-85
            }
            if ($bic !== null) {
                $this->text($this->el($means, 'ram:PayeeSpecifiedCreditorFinancialInstitution'), 'ram:BICID', $bic); // BT-86
            }
        }

        // --- BG-23 VAT breakdown -------------------------------------------
        $vat = $this->el($settlement, 'ram:ApplicableTradeTax');
        $this->text($vat, 'ram:CalculatedAmount', $this->money($taxAmount)); // BT-117
        $this->text($vat, 'ram:TypeCode', 'VAT');
        if ($tax['reason'] !== null) {
            $this->text($vat, 'ram:ExemptionReason', $tax['reason']); // BT-120
        }
        $this->text($vat, 'ram:BasisAmount', $this->money($basis)); // BT-116
        $this->text($vat, 'ram:CategoryCode', $tax['code']); // BT-118
        $this->text($vat, 'ram:RateApplicablePercent', $tax['rate']); // BT-119

        // --- BG-14 Invoicing period (rental period) ------------------------
        if ($periodStart !== null && $periodEnd !== null) {
            $period = $this->el($settlement, 'ram:BillingSpecifiedPeriod');
            $this->date($period, 'ram:StartDateTime', $periodStart); // BT-73
            $this->date($period, 'ram:EndDateTime', $periodEnd < $periodStart ? $periodStart : $periodEnd); // BT-74
        }

        // --- BG-20/BG-21 Document level allowances and charges -------------
        foreach ($charges as [$isCharge, $amount, $reason]) {
            $charge = $this->el($settlement, 'ram:SpecifiedTradeAllowanceCharge');
            $this->text($this->el($charge, 'ram:ChargeIndicator'), 'udt:Indicator', $isCharge ? 'true' : 'false');
            $this->text($charge, 'ram:ActualAmount', $this->money($amount)); // BT-92/BT-99
            $this->text($charge, 'ram:Reason', $reason); // BT-97/BT-104
            $chargeTax = $this->el($charge, 'ram:CategoryTradeTax');
            $this->text($chargeTax, 'ram:TypeCode', 'VAT');
            $this->text($chargeTax, 'ram:CategoryCode', $tax['code']); // BT-95/BT-102
            $this->text($chargeTax, 'ram:RateApplicablePercent', $tax['rate']); // BT-96/BT-103
        }

        // --- BT-20 / BT-9 Payment terms and due date -----------------------
        if ($paymentTerms !== null || $dueDate !== null) {
            $terms = $this->el($settlement, 'ram:SpecifiedTradePaymentTerms');
            if ($paymentTerms !== null) {
                $this->text($terms, 'ram:Description', $paymentTerms);
            }
            if ($dueDate !== null) {
                $this->date($terms, 'ram:DueDateDateTime', $dueDate);
            }
        }

        // --- BG-22 Document totals -----------------------------------------
        $summation = $this->el($settlement, 'ram:SpecifiedTradeSettlementHeaderMonetarySummation');
        $this->text($summation, 'ram:LineTotalAmount', $this->money($lineTotal)); // BT-106
        if ($charges !== []) {
            $this->text($summation, 'ram:ChargeTotalAmount', $this->money($chargeTotal)); // BT-108
            $this->text($summation, 'ram:AllowanceTotalAmount', $this->money($allowanceTotal)); // BT-107
        }
        $this->text($summation, 'ram:TaxBasisTotalAmount', $this->money($basis)); // BT-109
        $this->text($summation, 'ram:TaxTotalAmount', $this->money($taxAmount), ['currencyID' => 'EUR']); // BT-110
        if (abs($rounding) >= 0.005) {
            $this->text($summation, 'ram:RoundingAmount', $this->money($rounding)); // BT-114
        }
        $this->text($summation, 'ram:GrandTotalAmount', $this->money($grandTotal)); // BT-112
        $this->text($summation, 'ram:TotalPrepaidAmount', $this->money($prepaid)); // BT-113
        $this->text($summation, 'ram:DuePayableAmount', $this->money($duePayable)); // BT-115

        // --- BG-3 Preceding invoice reference ------------------------------
        if ($referencedInvoice !== null) {
            $reference = $this->el($settlement, 'ram:InvoiceReferencedDocument');
            $this->text($reference, 'ram:IssuerAssignedID', $referencedInvoice[0]); // BT-25
            if ($referencedInvoice[1] !== null) {
                $formatted = $this->el($reference, 'ram:FormattedIssueDateTime'); // BT-26
                $this->text($formatted, 'qdt:DateTimeString', $referencedInvoice[1]->format('Ymd'), ['format' => '102']);
            }
        }
    }

    private function address(DOMElement $party, ?string $postalCode, ?string $street, ?string $line2, ?string $city, string $country): void
    {
        $address = $this->el($party, 'ram:PostalTradeAddress');
        if ($this->clean($postalCode) !== null) {
            $this->text($address, 'ram:PostcodeCode', $this->clean($postalCode));
        }
        if ($this->clean($street) !== null) {
            $this->text($address, 'ram:LineOne', $this->clean($street));
        }
        if ($this->clean($line2) !== null) {
            $this->text($address, 'ram:LineTwo', $this->clean($line2));
        }
        if ($this->clean($city) !== null) {
            $this->text($address, 'ram:CityName', $this->clean($city));
        }
        $this->text($address, 'ram:CountryID', $country);
    }

    /** ISO 3166-1 alpha-2 code for the free-text country of the company settings (default "DE"). */
    public static function countryCode(?string $country): string
    {
        $value = mb_strtolower(trim((string) $country));
        if ($value === '') {
            return 'DE';
        }
        if (preg_match('/^[a-z]{2}$/', $value) === 1) {
            return strtoupper($value);
        }

        return match ($value) {
            'österreich', 'oesterreich', 'austria' => 'AT',
            'schweiz', 'switzerland', 'suisse' => 'CH',
            'niederlande', 'netherlands', 'holland' => 'NL',
            'belgien', 'belgium' => 'BE',
            'luxemburg', 'luxembourg' => 'LU',
            'frankreich', 'france' => 'FR',
            'dänemark', 'daenemark', 'denmark' => 'DK',
            'polen', 'poland' => 'PL',
            'tschechien', 'czech republic', 'czechia' => 'CZ',
            'italien', 'italy' => 'IT',
            'spanien', 'spain' => 'ES',
            default => 'DE',
        };
    }

    private function finish(): string
    {
        $xml = $this->dom->saveXML();
        if ($xml === false) {
            throw new ConflictException('Das ZUGFeRD-XML konnte nicht erzeugt werden.');
        }

        return $xml;
    }

    private function el(DOMElement $parent, string $qualifiedName): DOMElement
    {
        $el = $this->dom->createElementNS($this->namespaceOf($qualifiedName), $qualifiedName);
        $parent->appendChild($el);

        return $el;
    }

    /** @param array<string, string> $attributes */
    private function text(DOMElement $parent, string $qualifiedName, string $value, array $attributes = []): DOMElement
    {
        $el = $this->el($parent, $qualifiedName);
        $el->appendChild($this->dom->createTextNode($this->sanitize($value)));
        foreach ($attributes as $name => $attributeValue) {
            $el->setAttribute($name, $attributeValue);
        }

        return $el;
    }

    private function date(DOMElement $parent, string $qualifiedName, DateTimeImmutable $date): void
    {
        $this->text($this->el($parent, $qualifiedName), 'udt:DateTimeString', $date->format('Ymd'), ['format' => '102']);
    }

    private function namespaceOf(string $qualifiedName): string
    {
        return match (strstr($qualifiedName, ':', true)) {
            'rsm' => self::NS_RSM,
            'udt' => self::NS_UDT,
            'qdt' => self::NS_QDT,
            default => self::NS_RAM,
        };
    }

    /** Removes characters that are not allowed in XML 1.0 (e.g. control characters from pasted text). */
    private function sanitize(string $value): string
    {
        return (string) preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $value);
    }

    private function clean(?string $value): ?string
    {
        return $value === null || trim($value) === '' ? null : trim($value);
    }

    /** Amount with exactly two decimals and "." as decimal separator. */
    private function money(float $value): string
    {
        return number_format(abs($value) < 0.005 ? 0.0 : $value, 2, '.', '');
    }

    /** Decimal with up to $maxDecimals decimals (trailing zeros removed down to $minDecimals). */
    private function decimal(float $value, int $maxDecimals, int $minDecimals = 2): string
    {
        $formatted = number_format($value, $maxDecimals, '.', '');
        if (str_contains($formatted, '.')) {
            [$int, $fraction] = explode('.', $formatted);
            $fraction = rtrim($fraction, '0');
            $fraction = str_pad($fraction, $minDecimals, '0');
            $formatted = $fraction === '' ? $int : $int . '.' . $fraction;
        }

        return $formatted === '-0' ? '0' : $formatted;
    }
}
