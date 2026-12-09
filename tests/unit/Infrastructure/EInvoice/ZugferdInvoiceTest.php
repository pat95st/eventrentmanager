<?php

declare(strict_types=1);

namespace Tests\Unit\Infrastructure\EInvoice;

use App\Application\Invoice\Query\InvoiceDetail;
use App\Application\Invoice\Query\InvoiceItemWithArticle;
use App\Application\Invoice\Query\InvoiceLaborItemWithArticle;
use App\Application\InvoiceCorrection\Query\InvoiceCorrectionDetail;
use App\Domain\Article\Article;
use App\Domain\Customer\Customer;
use App\Domain\Customer\CustomerType;
use App\Domain\Exception\ConflictException;
use App\Domain\Invoice\Invoice;
use App\Domain\Invoice\InvoiceFreeTextItem;
use App\Domain\Invoice\InvoiceItem;
use App\Domain\Invoice\InvoiceLaborItem;
use App\Domain\Invoice\InvoiceStatus;
use App\Domain\InvoiceCorrection\InvoiceCorrection;
use App\Domain\InvoiceCorrection\InvoiceCorrectionLine;
use App\Domain\InvoiceCorrection\InvoiceCorrectionStatus;
use App\Domain\InvoiceCorrection\InvoiceCorrectionType;
use App\Domain\LaborTime\LaborTimeArticle;
use App\Domain\Settings\BankAccount;
use App\Domain\Settings\CompanySettings;
use App\Domain\Settings\InvoiceSettings;
use App\Domain\Settings\PaymentMethod;
use App\Infrastructure\EInvoice\ZugferdXmlGenerator;
use App\Infrastructure\FileStorage\LocalFileStorage;
use App\Infrastructure\Pdf\InvoiceCorrectionPdfGenerator;
use App\Infrastructure\Pdf\InvoicePdfGenerator;
use App\Infrastructure\Pdf\RichTextPdfRenderer;
use App\Infrastructure\Pdf\SrgbIccProfile;
use App\Infrastructure\RichText\HtmlToRichTextParser;
use Codeception\Test\Unit;
use DateTimeImmutable;
use DOMDocument;
use DOMXPath;

final class ZugferdInvoiceTest extends Unit
{
    private function settings(bool $zugferd = true, bool $smallBusiness = false): InvoiceSettings
    {
        return new InvoiceSettings(
            isSmallBusiness: $smallBusiness,
            vatRatePercent: '19.00',
            taxNumber: '241/123/45678',
            vatId: 'DE123456789',
            paymentTermDays: 14,
            bankName: null,
            iban: null,
            bic: null,
            registerCourt: 'Amtsgericht Nürnberg',
            registerNumber: 'HRB 12345',
            zugferdEnabled: $zugferd,
        );
    }

    private function company(): CompanySettings
    {
        return new CompanySettings(
            name: 'Licht & Ton Verleih GmbH',
            street: 'Hauptstraße 1',
            postalCode: '90402',
            city: 'Nürnberg',
            country: 'Deutschland',
            logoFilename: null,
            phone: '0911 123456',
            email: 'info@example.org',
        );
    }

    private function detail(bool $finalized = true, bool $smallBusiness = false, int $depositOffsetCents = 0): InvoiceDetail
    {
        $now = new DateTimeImmutable('2026-12-01 10:00:00');
        $invoice = new Invoice(
            id: 'inv-1',
            customerId: 'cust-1',
            eventLocation: 'Stadthalle',
            venueId: null,
            startDate: new DateTimeImmutable('2026-11-20'),
            endDate: new DateTimeImmutable('2026-11-22'),
            invoiceNumber: $finalized ? 'RE-2026-0042' : null,
            invoiceDate: $finalized ? new DateTimeImmutable('2026-12-01') : null,
            dueDate: $finalized ? new DateTimeImmutable('2026-12-15') : null,
            buyerReference: 'PO-778',
            status: $finalized ? InvoiceStatus::Sent : InvoiceStatus::Draft,
            isSmallBusiness: $finalized ? $smallBusiness : null,
            vatRatePercent: $finalized ? '19.00' : null,
            paidAt: null,
            note: null,
            sourceOfferId: null,
            sourceRentalId: null,
            createdAt: $now,
            updatedAt: $now,
            accessoryFlatRateEnabled: true,
            accessoryFlatRatePercent: '10.00',
            discountType: 'fixed',
            discountValue: '15.00',
            shippingAmount: '9.90',
        );
        $customer = new Customer(
            id: 'cust-1',
            customerNumber: 'K-1001',
            type: CustomerType::Geschaeftlich,
            companyName: 'Event Müller GmbH',
            firstName: 'Erika',
            lastName: 'Müller',
            street: 'Marktplatz 5',
            addressLine2: null,
            postalCode: '91054',
            city: 'Erlangen',
            phone: null,
            email: 'buchhaltung@example.com',
            telegramChatId: null,
            createdAt: $now,
            updatedAt: $now,
        );
        $article = static fn (string $id, string $name) => new Article($id, $name, null, null, null, null, null, null, null, false, null, null, null, null, false, true, true, '10.00', $now, $now);

        return new InvoiceDetail(
            invoice: $invoice,
            customer: $customer,
            items: [
                new InvoiceItemWithArticle(new InvoiceItem('it-1', 'inv-1', 'art-1', 2, '45.50', 'inkl. Stativ'), $article('art-1', 'Aktivlautsprecher')),
                new InvoiceItemWithArticle(new InvoiceItem('it-2', 'inv-1', 'art-2', 4, '12.00', null), $article('art-2', 'LED-Scheinwerfer')),
                new InvoiceItemWithArticle(new InvoiceItem('it-3', 'inv-1', 'art-3', 1, '19.99', null, isRentalItem: false), $article('art-3', 'Gaffa-Tape (Verkauf)')),
            ],
            laborItems: [
                new InvoiceLaborItemWithArticle(new InvoiceLaborItem('lab-1', 'inv-1', 'lta-1', null, '3.5', '48.00'), new LaborTimeArticle('lta-1', 'Techniker', '48.00', $now, $now), null),
            ],
            freeTextItems: [new InvoiceFreeTextItem('ft-1', 'inv-1', 'Aufbau-Service', '1', '30.00')],
            paymentMethod: new PaymentMethod('pm-1', 'Überweisung', 14, null, true, $now, $now),
            bankAccount: new BankAccount('ba-1', 'Geschäftskonto', null, 'Sparkasse', 'DE02120300000000202051', 'BYLADEM1001', true, $now, $now),
            depositOffsetCents: $depositOffsetCents,
        );
    }

    private function correctionDetail(): InvoiceCorrectionDetail
    {
        $now = new DateTimeImmutable('2026-12-05 10:00:00');
        $correction = new InvoiceCorrection(
            id: 'cor-1',
            invoiceId: 'inv-1',
            type: InvoiceCorrectionType::Partial,
            status: InvoiceCorrectionStatus::Issued,
            correctionNumber: 'RK-2026-0003',
            correctionDate: new DateTimeImmutable('2026-12-05'),
            reason: 'Ein Scheinwerfer defekt',
            note: null,
            isSmallBusiness: false,
            vatRatePercent: '19.00',
            requiresSettlement: true,
            settledAt: null,
            lines: [new InvoiceCorrectionLine('cl-1', 'cor-1', 1, 'Gutschrift LED-Scheinwerfer', '-1', '12.00')],
            createdAt: $now,
            updatedAt: $now,
        );

        return new InvoiceCorrectionDetail($correction, $this->detail(), 0.0, 0.0, [], []);
    }

    private function xpath(string $xml): DOMXPath
    {
        $dom = new DOMDocument();
        $this->assertTrue($dom->loadXML($xml));
        $xpath = new DOMXPath($dom);
        $xpath->registerNamespace('rsm', 'urn:un:unece:uncefact:data:standard:CrossIndustryInvoice:100');
        $xpath->registerNamespace('ram', 'urn:un:unece:uncefact:data:standard:ReusableAggregateBusinessInformationEntity:100');
        $xpath->registerNamespace('udt', 'urn:un:unece:uncefact:data:standard:UnqualifiedDataType:100');

        return $xpath;
    }

    private function value(DOMXPath $xpath, string $query): string
    {
        return trim((string) $xpath->evaluate('string(' . $query . ')'));
    }

    private function sum(DOMXPath $xpath, string $query): float
    {
        return (float) $xpath->evaluate('sum(' . $query . ')');
    }

    private function pdfGenerator(): InvoicePdfGenerator
    {
        return new InvoicePdfGenerator(new LocalFileStorage(sys_get_temp_dir()), new RichTextPdfRenderer(new HtmlToRichTextParser()), zugferd: new ZugferdXmlGenerator());
    }

    public function testCiiContainsHeaderPartiesAndConsistentTotals(): void
    {
        $detail = $this->detail();
        $x = $this->xpath((new ZugferdXmlGenerator())->generate($detail, $this->company(), $this->settings()));
        $settlement = '/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeSettlement';
        $sum = $settlement . '/ram:SpecifiedTradeSettlementHeaderMonetarySummation';

        $this->assertSame('urn:cen.eu:en16931:2017', $this->value($x, '//ram:GuidelineSpecifiedDocumentContextParameter/ram:ID'));
        $this->assertSame('RE-2026-0042', $this->value($x, '/rsm:CrossIndustryInvoice/rsm:ExchangedDocument/ram:ID'));
        $this->assertSame('380', $this->value($x, '//rsm:ExchangedDocument/ram:TypeCode'));
        $this->assertSame('20261201', $this->value($x, '//rsm:ExchangedDocument/ram:IssueDateTime/udt:DateTimeString'));
        $this->assertSame('PO-778', $this->value($x, '//ram:BuyerReference'));
        $this->assertSame('Licht & Ton Verleih GmbH', $this->value($x, '//ram:SellerTradeParty/ram:Name'));
        $this->assertSame('DE123456789', $this->value($x, '//ram:SellerTradeParty/ram:SpecifiedTaxRegistration/ram:ID[@schemeID="VA"]'));
        $this->assertSame('241/123/45678', $this->value($x, '//ram:SellerTradeParty/ram:SpecifiedTaxRegistration/ram:ID[@schemeID="FC"]'));
        $this->assertSame('Event Müller GmbH', $this->value($x, '//ram:BuyerTradeParty/ram:Name'));
        $this->assertSame('DE', $this->value($x, '//ram:BuyerTradeParty/ram:PostalTradeAddress/ram:CountryID'));
        $this->assertSame('DE02120300000000202051', $this->value($x, '//ram:PayeePartyCreditorFinancialAccount/ram:IBANID'));
        $this->assertSame('20261120', $this->value($x, '//ram:BillingSpecifiedPeriod/ram:StartDateTime/udt:DateTimeString'));
        $this->assertSame('20261215', $this->value($x, '//ram:SpecifiedTradePaymentTerms/ram:DueDateDateTime/udt:DateTimeString'));

        // 2 rental items, 1 sale item, 1 free-text item, 1 labor item
        $this->assertSame(5.0, (float) $x->evaluate('count(//ram:IncludedSupplyChainTradeLineItem)'));
        $this->assertSame('HUR', $this->value($x, '//ram:IncludedSupplyChainTradeLineItem[5]//ram:BilledQuantity/@unitCode'));

        // BR-CO-10/11/12/13/15: totals are consistent and match the invoice.
        $totals = $detail->totals($this->settings());
        $lineTotal = (float) $this->value($x, $sum . '/ram:LineTotalAmount');
        $this->assertEqualsWithDelta($this->sum($x, '//ram:SpecifiedTradeSettlementLineMonetarySummation/ram:LineTotalAmount'), $lineTotal, 0.001);
        $charges = $this->sum($x, $settlement . '/ram:SpecifiedTradeAllowanceCharge[ram:ChargeIndicator/udt:Indicator="true"]/ram:ActualAmount');
        $allowances = $this->sum($x, $settlement . '/ram:SpecifiedTradeAllowanceCharge[ram:ChargeIndicator/udt:Indicator="false"]/ram:ActualAmount');
        $basis = (float) $this->value($x, $sum . '/ram:TaxBasisTotalAmount');
        $this->assertEqualsWithDelta($lineTotal + $charges - $allowances, $basis, 0.001);
        $this->assertEqualsWithDelta($totals->netTotal, $basis, 0.001);
        $this->assertEqualsWithDelta($totals->taxAmount, (float) $this->value($x, $sum . '/ram:TaxTotalAmount'), 0.001);
        $this->assertEqualsWithDelta($totals->grossTotal, (float) $this->value($x, $sum . '/ram:GrandTotalAmount'), 0.001);
        $this->assertEqualsWithDelta($totals->grossTotal, (float) $this->value($x, $sum . '/ram:DuePayableAmount'), 0.001);
        $this->assertSame('S', $this->value($x, $settlement . '/ram:ApplicableTradeTax/ram:CategoryCode'));
    }

    public function testSmallBusinessUsesExemptCategoryWithReason(): void
    {
        $x = $this->xpath((new ZugferdXmlGenerator())->generate($this->detail(smallBusiness: true), $this->company(), $this->settings(smallBusiness: true)));

        $this->assertSame('E', $this->value($x, '//ram:ApplicableHeaderTradeSettlement/ram:ApplicableTradeTax/ram:CategoryCode'));
        $this->assertSame(InvoiceSettings::DEFAULT_SMALL_BUSINESS_NOTE, $this->value($x, '//ram:ApplicableHeaderTradeSettlement/ram:ApplicableTradeTax/ram:ExemptionReason'));
        $this->assertSame('0.00', $this->value($x, '//ram:TaxTotalAmount'));
    }

    public function testNotTaxableInvoiceUsesExemptCategory(): void
    {
        $detail = $this->detail();
        $detail->invoice->notTaxable = true;
        $detail->invoice->vatRatePercent = '0.00';
        $x = $this->xpath((new ZugferdXmlGenerator())->generate($detail, $this->company(), $this->settings()));

        $this->assertSame('E', $this->value($x, '//ram:ApplicableHeaderTradeSettlement/ram:ApplicableTradeTax/ram:CategoryCode'));
        $this->assertNotSame('', $this->value($x, '//ram:ApplicableHeaderTradeSettlement/ram:ApplicableTradeTax/ram:ExemptionReason'));
        $this->assertSame('0.00', $this->value($x, '//ram:TaxTotalAmount'));
        $this->assertEqualsWithDelta($detail->totals($this->settings())->grossTotal, (float) $this->value($x, '//ram:DuePayableAmount'), 0.001);
    }

    public function testDepositOffsetIsThePrepaidAmount(): void
    {
        $detail = $this->detail(depositOffsetCents: 5000);
        $x = $this->xpath((new ZugferdXmlGenerator())->generate($detail, $this->company(), $this->settings()));
        $gross = $detail->totals($this->settings())->grossTotal;

        $this->assertSame('50.00', $this->value($x, '//ram:TotalPrepaidAmount'));
        $this->assertEqualsWithDelta($gross - 50.0, (float) $this->value($x, '//ram:DuePayableAmount'), 0.001);
    }

    public function testDraftInvoicesCannotBecomeZugferd(): void
    {
        $this->expectException(ConflictException::class);
        (new ZugferdXmlGenerator())->generate($this->detail(finalized: false), $this->company(), $this->settings());
    }

    public function testCorrectionBecomesCreditNoteReferencingTheInvoice(): void
    {
        $x = $this->xpath((new ZugferdXmlGenerator())->generateCorrection($this->correctionDetail(), $this->company(), $this->settings(), 'Wir erstatten den Betrag.'));

        $this->assertSame('381', $this->value($x, '//rsm:ExchangedDocument/ram:TypeCode'));
        $this->assertSame('RE-2026-0042', $this->value($x, '//ram:InvoiceReferencedDocument/ram:IssuerAssignedID'));
        $this->assertSame('12.00', $this->value($x, '//ram:LineTotalAmount[1]'));
        $this->assertSame('14.28', $this->value($x, '//ram:DuePayableAmount'));
    }

    public function testInvoicePdfIsPdfA3WithEmbeddedFacturX(): void
    {
        $pdf = $this->pdfGenerator()->generate($this->detail(), $this->company(), $this->settings());

        $this->assertStringStartsWith('%PDF-1.7', $pdf);
        $this->assertStringContainsString('<pdfaid:part>3</pdfaid:part>', $pdf);
        $this->assertStringContainsString('<fx:ConformanceLevel>EN 16931</fx:ConformanceLevel>', $pdf);
        $this->assertStringContainsString('/AFRelationship /Alternative', $pdf);
        $this->assertStringContainsString('/Subtype /text#2Fxml', $pdf);
        $this->assertStringContainsString('(factur-x.xml)', $pdf);
        $this->assertStringContainsString('/OutputIntents', $pdf);
        $this->assertStringContainsString('/FontFile2', $pdf);
        $this->assertStringNotContainsString('/BaseFont /Helvetica', $pdf, 'PDF/A must embed every font');
        $this->assertMatchesRegularExpression('/\/ID \[<[0-9a-f]{32}> <[0-9a-f]{32}>\]/', $pdf);

        // The embedded XML is the Factur-X invoice.
        $this->assertSame(1, preg_match('/\/Type \/EmbeddedFile.*?\/Length (\d+) \/Filter \/FlateDecode >>\nstream\n/s', $pdf, $match, PREG_OFFSET_CAPTURE));
        $start = $match[0][1] + strlen($match[0][0]);
        $xml = gzuncompress(substr($pdf, $start, (int) $match[1][0]));
        $this->assertIsString($xml);
        $this->assertSame('RE-2026-0042', $this->value($this->xpath($xml), '/rsm:CrossIndustryInvoice/rsm:ExchangedDocument/ram:ID'));
    }

    public function testPdfStaysRegularWhenDisabledOrDraft(): void
    {
        $disabled = $this->pdfGenerator()->generate($this->detail(), $this->company(), $this->settings(zugferd: false));
        $draft = $this->pdfGenerator()->generate($this->detail(finalized: false), $this->company(), $this->settings());

        foreach ([$disabled, $draft] as $pdf) {
            $this->assertStringStartsWith('%PDF-1.4', $pdf);
            $this->assertStringNotContainsString('factur-x.xml', $pdf);
            $this->assertStringNotContainsString('pdfaid', $pdf);
        }
    }

    public function testCorrectionPdfEmbedsFacturX(): void
    {
        $pdf = (new InvoiceCorrectionPdfGenerator(new LocalFileStorage(sys_get_temp_dir()), zugferd: new ZugferdXmlGenerator()))
            ->generate($this->correctionDetail(), $this->company(), $this->settings());

        $this->assertStringStartsWith('%PDF-1.7', $pdf);
        $this->assertStringContainsString('(factur-x.xml)', $pdf);
    }

    public function testSrgbProfileHasValidIccHeader(): void
    {
        $profile = SrgbIccProfile::bytes();

        $this->assertSame(strlen($profile), unpack('N', substr($profile, 0, 4))[1]);
        $this->assertSame('mntr', substr($profile, 12, 4));
        $this->assertSame('RGB ', substr($profile, 16, 4));
        $this->assertSame('XYZ ', substr($profile, 20, 4));
        $this->assertSame('acsp', substr($profile, 36, 4));
    }

    public function testCountryCodeMapping(): void
    {
        $this->assertSame('DE', ZugferdXmlGenerator::countryCode(null));
        $this->assertSame('DE', ZugferdXmlGenerator::countryCode('Deutschland'));
        $this->assertSame('AT', ZugferdXmlGenerator::countryCode('Österreich'));
        $this->assertSame('CH', ZugferdXmlGenerator::countryCode('ch'));
    }
}
