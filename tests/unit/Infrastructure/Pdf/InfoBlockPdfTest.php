<?php

declare(strict_types=1);

namespace Tests\Unit\Infrastructure\Pdf;

use App\Application\Invoice\Query\InvoiceDetail;
use App\Domain\Settings\PdfLayout\InfoBlockSettings;
use App\Domain\Settings\PdfLayout\PdfLayoutElementPosition;
use App\Domain\Settings\PdfLayout\PdfLayoutSettings;
use App\Infrastructure\FileStorage\LocalFileStorage;
use App\Infrastructure\Pdf\InvoicePdfGenerator;
use App\Infrastructure\Pdf\RichTextPdfRenderer;
use App\Infrastructure\RichText\HtmlToRichTextParser;
use Codeception\Test\Unit;
use ReflectionClass;
use Tests\Support\Fixtures\InvoiceFixtures;

/** Info block content and presentation, hidden blocks and continuation pages (migration 198). */
final class InfoBlockPdfTest extends Unit
{
    use InvoiceFixtures;

    /** @return array{x: float, y: float}|null first text operator showing a text starting with $prefix */
    private function find(string $pdf, string $prefix): ?array
    {
        if (preg_match('/([0-9.]+) ([0-9.]+) Td \(' . preg_quote($prefix, '/') . '(?:[^)\\\\]|\\\\.)*\) Tj/', $pdf, $m) !== 1) {
            return null;
        }

        return ['x' => (float) $m[1], 'y' => (float) $m[2]];
    }

    private function render(PdfLayoutSettings $layout, ?InvoiceDetail $detail = null): string
    {
        $generator = new InvoicePdfGenerator(new LocalFileStorage(sys_get_temp_dir()), new RichTextPdfRenderer(new HtmlToRichTextParser()));

        return $generator->generate($detail ?? $this->detail(), $this->company(), $this->settings(zugferd: false), layout: $layout);
    }

    public function testOwnLinesAsTableWithHeading(): void
    {
        $pdf = $this->render(new PdfLayoutSettings([], new InfoBlockSettings(
            ['Rechnungsnummer: {nummer}', 'Kundennummer: {kundennummer}', 'Anmerkung: {anmerkung}', 'Steuernr.: {steuernummer}'],
            InfoBlockSettings::STYLE_TABLE,
            'Rechnungsdaten',
        )));

        $heading = $this->find($pdf, 'Rechnungsdaten');
        $numberLabel = $this->find($pdf, 'Rechnungsnummer:');
        $number = $this->find($pdf, 'RE-2026-0042');
        $customerNumber = $this->find($pdf, 'K-1001');
        self::assertNotNull($heading);
        self::assertGreaterThan($numberLabel['y'], $heading['y']);
        // value column: right of the labels, the same x in every row
        self::assertGreaterThan($numberLabel['x'], $number['x']);
        self::assertEqualsWithDelta($number['x'], $customerNumber['x'], 0.01);
        self::assertSame($numberLabel['y'], $number['y']);
        // no note: the line is left out; own lines replace the small tax line
        self::assertNull($this->find($pdf, 'Anmerkung:'));
        self::assertNotNull($this->find($pdf, '241/123/45678'));
        self::assertNull($this->find($pdf, 'Steuernummer: 241'));
    }

    public function testOrderDatePlaceholder(): void
    {
        $layout = new PdfLayoutSettings([], new InfoBlockSettings(['Rechnungsnummer: {nummer}', 'Auftragsdatum: {auftragsdatum}']));

        // no order date: the line is left out
        self::assertNull($this->find($this->render($layout), 'Auftragsdatum:'));

        $detail = $this->detail();
        $detail->invoice->orderDate = new \DateTimeImmutable('2026-11-24');
        self::assertNotNull($this->find($this->render($layout, $detail), 'Auftragsdatum: 24.11.2026'));
    }

    public function testNumberAfterTheTitle(): void
    {
        $pdf = $this->render(new PdfLayoutSettings([], new InfoBlockSettings(numberInTitle: true)));

        self::assertNotNull($this->find($pdf, 'Rechnung RE-2026-0042'));
        // the automatic block drops its number line
        self::assertNull($this->find($pdf, 'Rechnungsnummer:'));
        self::assertNotNull($this->find($pdf, 'Rechnungsdatum:'));
    }

    public function testHiddenBlocksAreNotPrinted(): void
    {
        $pdf = $this->render(new PdfLayoutSettings([], hidden: ['page_number' => true, 'info_lines' => true]));

        self::assertNull($this->find($pdf, 'Seite 1'));
        self::assertNull($this->find($pdf, 'Rechnungsnummer:'));
        self::assertNotNull($this->find($pdf, 'Rechnung'));
    }

    public function testContinuationPagesHaveTheirOwnLayout(): void
    {
        $detail = $this->detail();
        $args = [];
        foreach ((new ReflectionClass($detail))->getConstructor()?->getParameters() ?? [] as $parameter) {
            $args[$parameter->getName()] = $detail->{$parameter->getName()};
        }
        $args['items'] = array_merge(...array_fill(0, 20, $detail->items));
        $longDetail = new InvoiceDetail(...$args);

        $pdf = $this->render(new PdfLayoutSettings([
            'continuation.title' => new PdfLayoutElementPosition(60.0, 30.0, null, 12.0),
        ], hidden: ['continuation.page_number' => true]), $longDetail);

        self::assertNotNull($this->find($pdf, 'Seite 1'));
        self::assertNull($this->find($pdf, 'Seite 2'));
        $title = $this->find($pdf, 'Rechnung \\(Fortsetzung'); // parentheses are escaped in PDF strings
        self::assertNotNull($title);
        self::assertEqualsWithDelta(60.0 * 2.83465, $title['x'], 0.01);
        self::assertEqualsWithDelta(841.89 - 30.0 * 2.83465 - 4, $title['y'], 0.01);
    }
}
