<?php

declare(strict_types=1);

namespace Tests\Unit\Infrastructure\Pdf;

use App\Domain\Settings\PdfLayout\PdfDocumentType;
use App\Domain\Settings\PdfLayout\PdfLayoutBlueprint;
use App\Domain\Settings\PdfLayout\PdfLayoutElementPosition;
use App\Domain\Settings\PdfLayout\PdfLayoutSettings;
use App\Infrastructure\FileStorage\LocalFileStorage;
use App\Infrastructure\Pdf\HeaderFrames;
use App\Infrastructure\Pdf\InvoicePdfGenerator;
use App\Infrastructure\Pdf\RichTextPdfRenderer;
use App\Infrastructure\Pdf\SimplePdfWriter;
use App\Infrastructure\RichText\HtmlToRichTextParser;
use Codeception\Test\Unit;
use Tests\Support\Fixtures\InvoiceFixtures;

/**
 * Frame model of the document header: a block with an own position must
 * not move the other blocks or pull the item table above them.
 */
final class HeaderFramesTest extends Unit
{
    use InvoiceFixtures;

    /** PDF y (baseline) of the first text operator showing $text (with $prefix: starting with it). */
    private function textY(string $pdf, string $text, bool $prefix = false): float
    {
        $pattern = '/([0-9.]+) ([0-9.]+) Td \(' . preg_quote($text, '/') . ($prefix ? '[^)]*' : '') . '\) Tj/';
        self::assertSame(1, preg_match($pattern, $pdf, $m), 'Text not found: ' . $text);

        return (float) $m[2];
    }

    private function render(PdfLayoutSettings $layout): string
    {
        $generator = new InvoicePdfGenerator(new LocalFileStorage(sys_get_temp_dir()), new RichTextPdfRenderer(new HtmlToRichTextParser()));

        return $generator->generate($this->detail(), $this->company(), $this->settings(zugferd: false), layout: $layout);
    }

    public function testInfoBlockMovedToTheTopKeepsTableBelowTheAutomaticTitle(): void
    {
        // The layout from the bug report: logo and info block top right,
        // title automatic. The table used to start right below the info
        // block and ran into the title.
        $pdf = $this->render(new PdfLayoutSettings([
            'logo' => new PdfLayoutElementPosition(145.3, 13.7, 50.0),
            'info_lines' => new PdfLayoutElementPosition(145.4, 40.4, 50.0, 10.0),
        ]));

        $titleY = $this->textY($pdf, 'Rechnung');
        self::assertLessThan($titleY - 18, $this->textY($pdf, 'Artikel'));
        // the info block stays where it was put
        self::assertEqualsWithDelta(841.89 - 40.4 * 2.83465, $this->textY($pdf, 'Rechnungsnummer:'), 0.01);
    }

    public function testTableStartsBelowTheLowestBlock(): void
    {
        $pdf = $this->render(new PdfLayoutSettings([
            'title' => new PdfLayoutElementPosition(14.1, 30.0),
            'info_lines' => new PdfLayoutElementPosition(14.1, 150.0),
        ]));

        self::assertLessThan($this->textY($pdf, 'Rechnungsdatum: 01.12.2026'), $this->textY($pdf, 'Artikel'));
        self::assertGreaterThan($this->textY($pdf, 'Rechnungsdatum: 01.12.2026'), $this->textY($pdf, 'Rechnung'));
    }

    public function testDefaultLayoutMatchesTheEditorDefaults(): void
    {
        $pdf = $this->render(new PdfLayoutSettings());
        $elements = PdfLayoutBlueprint::elementsFor(PdfDocumentType::Invoice);
        $pageHeight = 841.89;
        $mm = static fn (float $y) => ($pageHeight - $y) / 2.83465;

        // title is drawn 4 pt below its point, see baselineShiftPt
        self::assertEqualsWithDelta($elements['title']->defaultYMm + 4 / 2.83465, $mm($this->textY($pdf, 'Rechnung')), 0.1);
        self::assertEqualsWithDelta($elements['info_lines']->defaultYMm, $mm($this->textY($pdf, 'Rechnungsnummer: RE-2026-0042')), 0.1);
        self::assertEqualsWithDelta($elements['customer_address']->defaultYMm, $mm($this->textY($pdf, 'Event M', true)), 0.1);
        self::assertEqualsWithDelta($elements['page_number']->defaultYMm, $mm($this->textY($pdf, 'Seite 1')), 0.1);
    }

    public function testLogoWidthKeepsAspectRatio(): void
    {
        $position = new PdfLayoutElementPosition(10, 10, 50.0);

        self::assertEqualsWithDelta([50 * 2.83465, 25 * 2.83465], HeaderFrames::logoSize([120.0, 60.0], $position), 0.001);
        self::assertSame([120.0, 60.0], HeaderFrames::logoSize([120.0, 60.0], new PdfLayoutElementPosition(10, 10)));
    }

    public function testLinesWrapOnlyWithAFrameWidth(): void
    {
        $writer = new SimplePdfWriter();
        $lines = ['Leistungszeitraum: 20.11.2026 - 22.11.2026'];

        self::assertSame($lines, HeaderFrames::wrapLines($writer, $lines, null, 10));
        $wrapped = HeaderFrames::wrapLines($writer, $lines, 50 * 2.83465, 10);
        self::assertGreaterThan(1, count($wrapped));
        self::assertSame($lines[0], implode(' ', $wrapped));
        foreach ($wrapped as $line) {
            self::assertLessThanOrEqual(50 * 2.83465, $writer->textWidth($line, 10));
        }
    }
}
