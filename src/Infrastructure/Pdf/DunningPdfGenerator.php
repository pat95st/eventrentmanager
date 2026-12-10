<?php

declare(strict_types=1);

namespace App\Infrastructure\Pdf;

use App\Application\Dunning\Query\DunningNoticeDetail;
use App\Domain\Customer\Customer;
use App\Domain\Settings\CompanySettings;
use App\Domain\Settings\PdfLayout\InfoBlockSettings;
use App\Domain\Settings\PdfLayout\PdfDocumentType;
use App\Domain\Settings\PdfLayout\PdfLayoutSettings;

/**
 * Erzeugt eine Mahnung als PDF — bewusst DEUTLICH einfacher als
 * OfferPdfGenerator/InvoicePdfGenerator (kein Fensterkuvert-Layout, kein
 * Logo, keine Mehrseiten-/Fortsetzungslogik): eine Mahnung hat immer nur
 * wenige, feststehende Zeilen (Bezug auf die Rechnung, offener Betrag,
 * ggf. Mahngebühr, Gesamtsumme) und passt daher garantiert auf eine Seite.
 * Struktur/Low-Level-Schreibmechanik (SimplePdfWriter) bewusst identisch zu
 * den anderen PDF-Generatoren dupliziert, siehe deren Klassendocs für die
 * Begründung dieses Musters.
 */
final class DunningPdfGenerator
{
    private const MARGIN = 50.0;

    public function __construct(
        private readonly ?DocumentFooter $footer = null,
        private readonly ?PdfAmountFormatter $amountFormatter = null,
    )
    {
    }

    public function generate(DunningNoticeDetail $detail, CompanySettings $companySettings, ?PdfLayoutSettings $layout = null): string
    {
        $writer = new SimplePdfWriter();
        $pageWidth = $writer->pageWidth();
        $pageHeight = $writer->pageHeight();

        $writer->addPage();
        $y = $pageHeight - self::MARGIN;

        $returnLine = ($layout?->isHidden('return_address') ?? false) ? null : $this->buildReturnAddressLine($companySettings);
        $returnOverride = $layout?->get('return_address');
        $addressOverride = $layout?->get('customer_address');

        $addressX = self::MARGIN;
        $addressY = $y - ($returnLine !== null ? 24 : 0);
        $addressFontSize = 10.0;
        if ($addressOverride !== null) {
            $addressPoint = $addressOverride->toPdfPoint($pageHeight);
            $addressX = $addressPoint['x'];
            $addressY = $addressPoint['y'];
            $addressFontSize = $addressOverride->fontSize ?? 10.0;
        }

        // Absenderzeile über der Empfängeradresse, siehe
        // OfferPdfGenerator::drawWindowEnvelopeAddress() für die Begründung.
        $returnFontSize = $returnOverride?->fontSize ?? 7.5;
        if ($returnOverride !== null) {
            $returnPoint = $returnOverride->toPdfPoint($pageHeight);
            $returnX = $returnPoint['x'];
            $returnY = $returnPoint['y'];
        } else {
            $returnX = $addressX;
            $returnY = $addressY + 24.0;
        }
        if ($returnLine !== null) {
            $writer->text($returnX, $returnY, $returnLine, $returnFontSize);
            $writer->line($returnX, $returnY - 2.0, $returnX + $writer->textWidth($returnLine, $returnFontSize), $returnY - 2.0, 0.4, '0.3 0.3 0.3');
        }

        $y = $addressY;

        foreach (($layout?->isHidden('customer_address') ?? false) ? [] : $this->buildCustomerAddressLines($detail->customer) as $line) {
            $writer->text($addressX, $y, $line, $addressFontSize);
            $y -= 13.0;
        }
        $y -= 24;
        if ($returnLine !== null) {
            $y = min($y, $returnY - 26.0); // a sender line moved below the address
        }

        $notice = $detail->notice;
        $invoice = $detail->invoice;

        // Title frame (see HeaderFrames): by default below the address; with
        // an own position the text continues below the lower of address and
        // title, so a moved title never pulls the text into the address.
        $titleOverride = $layout?->get('title');
        $titlePoint = HeaderFrames::point($titleOverride, self::MARGIN, $y, $pageHeight);
        $titleFontSize = $titleOverride?->fontSize ?? 16.0;
        $infoSettings = $layout?->infoBlock ?? new InfoBlockSettings();
        $title = InfoBlock::title($infoSettings, 'Mahnung: ' . $notice->levelName, $notice->dunningNumber);
        if (!($layout?->isHidden('title') ?? false)) {
            $writer->textInRole(SimplePdfWriter::ROLE_HEADING, $titlePoint['x'], $titlePoint['y'], $title, $titleFontSize, true);
            $y = min($y, $titlePoint['y']) - 28;
        }

        $automaticLines = [
            'Mahnungsnummer: ' . $notice->dunningNumber,
            'Datum: ' . $notice->createdAt->format('d.m.Y'),
            'Rechnungsnummer: ' . ($invoice->invoiceNumber ?? '—'),
            'Rechnungsdatum: ' . ($invoice->invoiceDate?->format('d.m.Y') ?? '—'),
            'Fällig war am: ' . ($invoice->dueDate?->format('d.m.Y') ?? '—'),
        ];
        if ($infoSettings->numberInTitle) {
            array_shift($automaticLines);
        }
        $company = $this->footer?->placeholderValues() ?? [];
        $infoLines = InfoBlock::lines($infoSettings, PdfDocumentType::Dunning, [
            'nummer' => $notice->dunningNumber,
            'datum' => $notice->createdAt->format('d.m.Y'),
            'mahnstufe' => $notice->levelName,
            'rechnungsnummer' => $invoice->invoiceNumber,
            'rechnungsdatum' => $invoice->invoiceDate?->format('d.m.Y'),
            'faellig_am' => $invoice->dueDate?->format('d.m.Y'),
        ] + InfoBlock::commonValues($detail->customer, null, null, null, $company['steuernummer'] ?? null, $company['ust_id'] ?? null), $automaticLines);
        $y = InfoBlock::draw($writer, $infoSettings, $infoLines, self::MARGIN, $y, 10.0, null);
        $y -= 12;

        $bodyText = 'Trotz Fälligkeit haben wir für die oben genannte Rechnung noch keinen Zahlungseingang feststellen können. '
            . 'Wir bitten Sie, den nachfolgend aufgeführten offenen Betrag unverzüglich zu begleichen.';
        foreach ($this->wrapText($bodyText, $pageWidth - 2 * self::MARGIN, 10.0) as $line) {
            $writer->text(self::MARGIN, $y, $line, 10.0);
            $y -= 13.0;
        }
        $y -= 16;

        $writer->line(self::MARGIN, $y, $pageWidth - self::MARGIN, $y, 1.0, '0.4 0.4 0.4');
        $y -= 20;

        $writer->text($pageWidth - self::MARGIN - 230, $y, 'Offener Rechnungsbetrag:', 10);
        $writer->textRight($pageWidth - self::MARGIN - 2, $y, number_format((float) $notice->invoiceGrossTotal, 2, ',', '.') . $this->currency(), 10);
        $y -= 16;

        if ($notice->feeAmount !== '0.00' && (float) $notice->feeAmount > 0.0) {
            $feeLabel = 'Mahngebühr:';
            $writer->text($pageWidth - self::MARGIN - 230, $y, $feeLabel, 10);
            $writer->textRight($pageWidth - self::MARGIN - 2, $y, '+' . number_format((float) $notice->feeAmount, 2, ',', '.') . $this->currency(), 10);
            $y -= 16;
        }

        $writer->text($pageWidth - self::MARGIN - 230, $y, 'Gesamtbetrag fällig:', 11, true);
        $writer->textRight($pageWidth - self::MARGIN - 2, $y, number_format($notice->totalDue(), 2, ',', '.') . $this->currency(), 11, true);
        $y -= 30;

        $writer->text(self::MARGIN, $y, 'Sollten Sie den Betrag bereits beglichen haben, betrachten Sie dieses Schreiben als gegenstandslos.', 8.5);

        // Fußzeile mit der Bankverbindung der gemahnten Rechnung.
        $this->footer?->drawOnAllPages($writer, null, $detail->invoice->bankAccountId);

        return $writer->output();
    }

    private function buildReturnAddressLine(CompanySettings $companySettings): ?string
    {
        $parts = [];
        if ($companySettings->name !== null && trim($companySettings->name) !== '') {
            $parts[] = trim($companySettings->name);
        }
        if ($companySettings->street !== null && trim($companySettings->street) !== '') {
            $parts[] = trim($companySettings->street);
        }
        $cityLine = trim(($companySettings->postalCode ?? '') . ' ' . ($companySettings->city ?? ''));
        if ($cityLine !== '') {
            $parts[] = $cityLine;
        }

        return $parts === [] ? null : implode(', ', $parts);
    }

    /** @return string[] */
    private function buildCustomerAddressLines(?Customer $customer): array
    {
        if ($customer === null) {
            return ['Kunde nicht zugeordnet'];
        }

        $lines = [$customer->displayName()];

        if ($customer->addressLine2 !== null && trim($customer->addressLine2) !== '') {
            $lines[] = trim($customer->addressLine2);
        }
        if (trim($customer->street) !== '') {
            $lines[] = trim($customer->street);
        }
        $cityLine = trim(($customer->postalCode ?? '') . ' ' . ($customer->city ?? ''));
        if ($cityLine !== '') {
            $lines[] = $cityLine;
        }

        return $lines;
    }

    /** @return string[] */
    private function wrapText(string $text, float $maxWidth, float $fontSize): array
    {
        $text = trim($text);
        if ($text === '') {
            return [''];
        }

        $avgCharWidth = $fontSize * 0.52;
        $maxChars = max(6, (int) floor($maxWidth / $avgCharWidth));

        return explode("\n", wordwrap($text, $maxChars, "\n", true));
    }

    /** Währungsangabe hinter Beträgen (Einstellungen › PDF-Design, Migration 110). */
    private function currency(): string
    {
        return $this->amountFormatter?->suffix() ?? ' EUR';
    }
}
