<?php

declare(strict_types=1);

namespace Tests\Unit\Infrastructure\Pdf;

use App\Application\Dunning\Query\DunningNoticeDetail;
use App\Application\Offer\Query\OfferDetail;
use App\Application\OrderConfirmation\Query\OrderConfirmationDetail;
use App\Application\Rental\Query\RentalDetail;
use App\Domain\Dunning\DunningFeeType;
use App\Domain\Dunning\DunningNotice;
use App\Domain\Offer\Offer;
use App\Domain\Offer\OfferStatus;
use App\Domain\OrderConfirmation\OrderConfirmation;
use App\Domain\OrderConfirmation\OrderConfirmationStatus;
use App\Domain\Rental\Rental;
use App\Domain\Settings\PdfLayout\PdfLayoutElementPosition;
use App\Domain\Settings\PdfLayout\PdfLayoutSettings;
use App\Infrastructure\FileStorage\LocalFileStorage;
use App\Infrastructure\Pdf\DunningPdfGenerator;
use App\Infrastructure\Pdf\OfferPdfGenerator;
use App\Infrastructure\Pdf\OrderConfirmationPdfGenerator;
use App\Infrastructure\Pdf\PackingListPdfGenerator;
use App\Infrastructure\Pdf\RichTextPdfRenderer;
use App\Infrastructure\RichText\HtmlToRichTextParser;
use Codeception\Test\Unit;
use DateTimeImmutable;
use Tests\Support\Fixtures\InvoiceFixtures;

/**
 * Header frames of the non-invoice documents: default and custom layouts
 * render, custom blocks land where they were put and the body starts
 * below the lowest block.
 */
final class DocumentHeaderLayoutTest extends Unit
{
    use InvoiceFixtures;

    private const PAGE_HEIGHT = 841.89;
    private const PT_PER_MM = 2.83465;

    private function textY(string $pdf, string $prefix): float
    {
        self::assertSame(1, preg_match('/([0-9.]+) ([0-9.]+) Td \(' . preg_quote($prefix, '/') . '[^)]*\) Tj/', $pdf, $m), 'Text not found: ' . $prefix);

        return (float) $m[2];
    }

    private function pdfY(float $mm): float
    {
        return self::PAGE_HEIGHT - $mm * self::PT_PER_MM;
    }

    private function customLayout(): PdfLayoutSettings
    {
        return new PdfLayoutSettings([
            'info_lines' => new PdfLayoutElementPosition(145.0, 40.0, 50.0, 9.0),
            'page_number' => new PdfLayoutElementPosition(14.1, 280.0),
        ]);
    }

    private function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('2026-12-01 10:00:00');
    }

    private function offerPdf(?PdfLayoutSettings $layout): string
    {
        $offer = new Offer('off-1', 'AN-2026-0007', 'cust-1', 'Stadthalle', null, new DateTimeImmutable('2026-11-20'), new DateTimeImmutable('2026-11-22'), new DateTimeImmutable('2026-12-31'), OfferStatus::Sent, null, null, $this->now(), $this->now());
        $generator = new OfferPdfGenerator(new LocalFileStorage(sys_get_temp_dir()), new RichTextPdfRenderer(new HtmlToRichTextParser()));

        return $generator->generate(new OfferDetail($offer, $this->detail()->customer, [], []), $this->company(), layout: $layout);
    }

    private function orderConfirmationPdf(?PdfLayoutSettings $layout): string
    {
        $oc = new OrderConfirmation('oc-1', 'AB-2026-0003', 'cust-1', 'Stadthalle', null, new DateTimeImmutable('2026-11-20'), new DateTimeImmutable('2026-11-22'), OrderConfirmationStatus::Sent, null, null, $this->now(), $this->now());
        $generator = new OrderConfirmationPdfGenerator(new LocalFileStorage(sys_get_temp_dir()), new RichTextPdfRenderer(new HtmlToRichTextParser()));

        return $generator->generate(new OrderConfirmationDetail($oc, $this->detail()->customer, []), $this->company(), layout: $layout);
    }

    private function packingListPdf(?PdfLayoutSettings $layout): string
    {
        $rental = new Rental('ren-1', 'cust-1', new DateTimeImmutable('2026-11-20'), new DateTimeImmutable('2026-11-22'), 'Sommerfest', 'Stadthalle', null, 3, $this->now(), $this->now());
        $generator = new PackingListPdfGenerator(new LocalFileStorage(sys_get_temp_dir()));

        return $generator->generate(new RentalDetail($rental, $this->detail()->customer, [], []), $this->company(), $layout);
    }

    private function dunningPdf(?PdfLayoutSettings $layout): string
    {
        $notice = new DunningNotice('dun-1', 'inv-1', 'MA-2026-0001', null, '1. Mahnung', 14, DunningFeeType::Fixed, '5.00', '5.00', '350.00', $this->now(), null, 'manual');

        return (new DunningPdfGenerator())->generate(new DunningNoticeDetail($notice, $this->detail()->invoice, $this->detail()->customer), $this->company(), $layout);
    }

    public function testOfferHeader(): void
    {
        $default = $this->offerPdf(null);
        self::assertGreaterThan($this->textY($default, 'Angebotsnummer:'), $this->textY($default, 'Angebot'));

        $pdf = $this->offerPdf($this->customLayout());
        self::assertEqualsWithDelta($this->pdfY(40.0), $this->textY($pdf, 'Angebotsnummer:'), 0.01);
        self::assertEqualsWithDelta($this->pdfY(280.0), $this->textY($pdf, 'Seite 1'), 0.01);
    }

    public function testOrderConfirmationHeader(): void
    {
        $default = $this->orderConfirmationPdf(null);
        self::assertGreaterThan($this->textY($default, 'Datum:'), $this->textY($default, 'Auftragsbest'));

        $pdf = $this->orderConfirmationPdf($this->customLayout());
        // the long first line wraps at the 50 mm frame width
        self::assertLessThan($this->pdfY(40.0) - 9, $this->textY($pdf, 'Datum:'));
        self::assertEqualsWithDelta($this->pdfY(280.0), $this->textY($pdf, 'Seite 1'), 0.01);
    }

    public function testPackingListTableStartsBelowTheLowestBlock(): void
    {
        $default = $this->packingListPdf(null);
        self::assertLessThan($this->textY($default, 'Packliste'), $this->textY($default, 'Artikel'));

        $pdf = $this->packingListPdf(new PdfLayoutSettings([
            'info_lines' => new PdfLayoutElementPosition(14.1, 120.0),
        ]));
        $info = $this->pdfY(120.0);
        self::assertLessThan($info, $this->textY($pdf, 'Artikel'));
        // the title keeps its default position
        self::assertSame($this->textY($default, 'Packliste'), $this->textY($pdf, 'Packliste'));
    }

    public function testDunningTitleCanBeMoved(): void
    {
        self::assertStringStartsWith('%PDF', $this->dunningPdf(null));

        $pdf = $this->dunningPdf(new PdfLayoutSettings([
            'title' => new PdfLayoutElementPosition(17.6, 90.0),
        ]));
        self::assertEqualsWithDelta($this->pdfY(90.0), $this->textY($pdf, 'Mahnung: 1. Mahnung'), 0.01);
        self::assertLessThan($this->pdfY(90.0), $this->textY($pdf, 'Mahnungsnummer:'));
    }
}
