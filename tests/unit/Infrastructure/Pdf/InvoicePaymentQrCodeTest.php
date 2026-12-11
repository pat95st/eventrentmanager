<?php

declare(strict_types=1);

namespace Tests\Unit\Infrastructure\Pdf;

use App\Application\Invoice\Query\InvoiceDetail;
use App\Domain\Invoice\InvoiceStatus;
use App\Domain\Settings\InvoicePdfSettings;
use App\Domain\Settings\PdfLayout\PdfDocumentType;
use App\Domain\Settings\PdfLayout\PdfLayoutBlueprint;
use App\Domain\Settings\PdfLayout\PdfLayoutElementPosition;
use App\Domain\Settings\PdfLayout\PdfLayoutSettings;
use App\Infrastructure\FileStorage\LocalFileStorage;
use App\Infrastructure\Pdf\InvoicePdfGenerator;
use App\Infrastructure\Pdf\RichTextPdfRenderer;
use App\Infrastructure\RichText\HtmlToRichTextParser;
use Codeception\Test\Unit;
use Tests\Support\Fixtures\InvoiceFixtures;

/** EPC QR code for banking apps on the invoice PDF (migration 207). */
final class InvoicePaymentQrCodeTest extends Unit
{
    use InvoiceFixtures;

    private const CAPTION = 'Bequem per Banking-App bezahlen';

    private function render(?InvoicePdfSettings $pdfSettings, ?PdfLayoutSettings $layout = null, ?InvoiceDetail $detail = null): string
    {
        $generator = new InvoicePdfGenerator(new LocalFileStorage(sys_get_temp_dir()), new RichTextPdfRenderer(new HtmlToRichTextParser()));

        return $generator->generate($detail ?? $this->detail(), $this->company(), $this->settings(zugferd: false), invoicePdfSettings: $pdfSettings, layout: $layout);
    }

    /** @return array{0: float, 1: float} PDF x/y of the first text operator showing $text */
    private function textPoint(string $pdf, string $text): array
    {
        self::assertSame(1, preg_match('/([0-9.]+) ([0-9.]+) Td \(' . preg_quote($text, '/') . '\) Tj/', $pdf, $m), 'Text not found: ' . $text);

        return [(float) $m[1], (float) $m[2]];
    }

    public function testFinalizedInvoiceCarriesTheCodeWithTheConfiguredPurpose(): void
    {
        $pdf = $this->render(new InvoicePdfSettings(null, null, paymentQrPurpose: '{nummer} / {kundennummer}'));

        self::assertStringContainsString(self::CAPTION, $pdf);
        self::assertStringContainsString('Verwendungszweck: RE-2026-0042 / K-1001', $pdf);
        self::assertStringContainsString('0 0 0 rg', $pdf);
    }

    public function testNoCodeWhenDisabledDraftPaidOrWithoutSettings(): void
    {
        self::assertStringNotContainsString(self::CAPTION, $this->render(new InvoicePdfSettings(null, null, paymentQrEnabled: false)));
        self::assertStringNotContainsString(self::CAPTION, $this->render(null));
        self::assertStringNotContainsString(self::CAPTION, $this->render(new InvoicePdfSettings(null, null), detail: $this->detail(finalized: false)));

        $paid = $this->detail();
        $paid->invoice->status = InvoiceStatus::Paid;
        self::assertStringNotContainsString(self::CAPTION, $this->render(new InvoicePdfSettings(null, null), detail: $paid));
    }

    public function testCodeCanBeHiddenOrPositionedInTheLayout(): void
    {
        $settings = new InvoicePdfSettings(null, null);
        self::assertStringNotContainsString(self::CAPTION, $this->render($settings, new PdfLayoutSettings([], hidden: ['payment_qr' => true])));

        // top left corner of the code at 120 / 200 mm, 30 mm wide: caption right of it
        $pdf = $this->render($settings, new PdfLayoutSettings(['payment_qr' => new PdfLayoutElementPosition(120.0, 200.0, 30.0)]));
        [$x, $y] = $this->textPoint($pdf, self::CAPTION);
        self::assertEqualsWithDelta((120.0 + 30.0) * 2.83465 + 14.0, $x, 0.01);
        self::assertEqualsWithDelta(841.89 - 200.0 * 2.83465 - 18.0, $y, 0.01);

        // at the right margin the caption moves to the left of the code
        $pdf = $this->render($settings, new PdfLayoutSettings(['payment_qr' => new PdfLayoutElementPosition(170.0, 200.0)]));
        [$x] = $this->textPoint($pdf, self::CAPTION);
        self::assertLessThan(170.0 * 2.83465, $x);
    }

    public function testEditorOffersTheQrBlocks(): void
    {
        self::assertArrayHasKey('payment_qr', PdfLayoutBlueprint::elementsFor(PdfDocumentType::Invoice));
        self::assertArrayNotHasKey('acceptance_qr', PdfLayoutBlueprint::elementsFor(PdfDocumentType::Invoice));
        self::assertArrayHasKey('acceptance_qr', PdfLayoutBlueprint::elementsFor(PdfDocumentType::Offer));
        self::assertArrayNotHasKey('payment_qr', PdfLayoutBlueprint::elementsFor(PdfDocumentType::OrderConfirmation));
        self::assertTrue(PdfLayoutBlueprint::elementsFor(PdfDocumentType::Offer)['acceptance_qr']->isQrCode);
    }
}
