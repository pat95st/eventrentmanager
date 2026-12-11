<?php

declare(strict_types=1);

namespace App\Infrastructure\Pdf;

use App\Application\OrderConfirmation\Query\OrderConfirmationDetail;
use App\Application\OrderConfirmation\Query\OrderConfirmationRow;
use App\Domain\Customer\Customer;
use App\Domain\Customer\CustomerContact;
use App\Domain\OrderConfirmation\OrderConfirmationFreeTextItem;
use App\Domain\OrderConfirmation\OrderConfirmationSectionText;
use App\Domain\Settings\CompanySettings;
use App\Domain\Settings\PdfDesignSettings;
use App\Domain\Settings\PdfLayout\InfoBlockSettings;
use App\Domain\Settings\PdfLayout\PdfDocumentType;
use App\Domain\Settings\PdfLayout\PdfLayoutSettings;
use App\Infrastructure\FileStorage\LocalFileStorage;

/**
 * Vereinfachter Klon von OfferPdfGenerator für Auftragsbestätigungen:
 * gleicher Aufbau (Logo, Fensterkuvert-Adresszone, Kopfdaten, Tabelle,
 * Summenblock), aber bewusst OHNE globale Einleitungs-/Schlusstext-
 * Rich-Text-Einstellungen (keine eigenen PDF-Settings für
 * Auftragsbestätigungen, siehe OrderConfirmation-Klassen-Doc) und ohne
 * angehängte Vermietbedingungen — nur PDF-Download, kein E-Mail-Workflow.
 * Die Tabelle rendert orderedRows() (reguläre Positionen, Freitext-Posten
 * UND Zwischenüberschriften in einer gemeinsamen Reihenfolge), nicht nur
 * reine Artikelpositionen.
 *
 * Seit dem dokumenteigenen "Schlusstext" (OrderConfirmation::$closingText,
 * Kundenwunsch — siehe Invoice-/OfferPdfGenerator für die identische
 * Begründung) bekommt diese Klasse als EINZIGE Rich-Text-Abhängigkeit
 * $richTextRenderer injiziert, rein für dieses Feld — es gibt (anders als
 * bei Rechnung/Angebot) keinen globalen Einleitungs-/Schlusstext, der
 * dieselbe Infrastruktur bereits mitgebracht hätte.
 */
final class OrderConfirmationPdfGenerator
{
    private const MARGIN = 40.0;
    // Unterste Grenze für Inhalt (Summen, Texte, Bedingungen) — darunter
    // liegt die Fußzeile (siehe DocumentFooter::TOP_Y).
    private const CONTENT_BOTTOM = DocumentFooter::TOP_Y + 12.0;
    private const LOGO_MAX_WIDTH = 120.0;
    private const LOGO_MAX_HEIGHT = 50.0;
    private const TABLE_FONT_SIZE = 8.5;
    private const TABLE_LINE_HEIGHT = 11.0;
    private const TABLE_ROW_PADDING = 6.0;

    private const MM_TO_PT = 2.83465;
    private const FOLD_MARK_LENGTH_MM = 4.0;
    private const FOLD_MARK_AT_MM = [105.0, 210.0];
    private const WINDOW_ZONE_LEFT_MM = 20.0;
    private const WINDOW_ZONE_TOP_MM = 45.0;
    private const WINDOW_ZONE_WIDTH_MM = 85.0;
    private const WINDOW_ZONE_BOTTOM_MM = 90.0;

    /** Layout and logo of the document being generated, for the continuation pages. */
    private ?PdfLayoutSettings $runLayout = null;
    /** @var array{0: ?string, 1: ?array{width: float, height: float}} */
    private array $runLogo = [null, null];

    public function __construct(
        private readonly LocalFileStorage $fileStorage,
        private readonly RichTextPdfRenderer $richTextRenderer,
        private readonly ?DocumentFooter $footer = null,
        private readonly ?PdfAmountFormatter $amountFormatter = null,
        // Migration 113: Starttext je Dokumenttyp mit Platzhaltern ({anrede} …)
        private readonly ?\App\Application\Settings\DocumentIntroTextRenderer $introTexts = null,
    ) {
    }

    public function generate(OrderConfirmationDetail $detail, CompanySettings $companySettings, ?PdfDesignSettings $pdfDesignSettings = null, ?PdfLayoutSettings $layout = null): string
    {
        $writer = new SimplePdfWriter();
        $pageWidth = $writer->pageWidth();
        $pageHeight = $writer->pageHeight();

        $logoJpeg = $this->prepareLogoJpeg($companySettings);
        $logoBox = $logoJpeg !== null ? $this->fitBox($logoJpeg, self::LOGO_MAX_WIDTH, self::LOGO_MAX_HEIGHT) : null;

        $rows = $this->buildRows($detail);
        $pageNumber = 1;

        // Continuation pages are drawn from several places; they use the
        // same logo and layout (see drawHeader()).
        $this->runLayout = $layout;
        $this->runLogo = [$logoJpeg, $logoBox];

        $writer->addPage();
        $y = $this->drawHeader($writer, $detail, $companySettings, $logoJpeg, $logoBox, $pageWidth, $pageHeight, $pageNumber, continuation: false, pdfDesignSettings: $pdfDesignSettings, layout: $layout);
        // Starttext (Einstellungen › Starttexte, Migration 113) direkt vor der Positionstabelle.
        $introText = $this->introTexts?->render('order_confirmation', $detail->customer, $detail->contact, $detail->orderConfirmation->orderConfirmationNumber);
        if ($introText !== null) {
            $y = $this->drawIntroText($writer, $introText, $y, $pageWidth);
        }
        $y = $this->drawTableHeader($writer, $y, $pageWidth, $pdfDesignSettings);

        if ($rows === []) {
            $writer->text(self::MARGIN, $y - self::TABLE_LINE_HEIGHT, 'Keine Positionen erfasst.', 10);
            $y -= self::TABLE_LINE_HEIGHT + self::TABLE_ROW_PADDING;
        }

        foreach ($rows as $row) {
            $rowHeight = ArticlePdfRow::contentHeight($row, self::TABLE_LINE_HEIGHT) + self::TABLE_ROW_PADDING;

            if ($y - $rowHeight < self::MARGIN + 60) {
                $pageNumber++;
                $writer->addPage();
                $y = $this->drawHeader($writer, $detail, $companySettings, null, null, $pageWidth, $pageHeight, $pageNumber, continuation: true, pdfDesignSettings: $pdfDesignSettings);
                $y = $this->drawTableHeader($writer, $y, $pageWidth, $pdfDesignSettings);
            }

            $this->drawRow($writer, $y, $row);
            $y -= $rowHeight;
        }

        if ($y - 70 < self::MARGIN + 60) {
            $pageNumber++;
            $writer->addPage();
            $y = $this->drawHeader($writer, $detail, $companySettings, null, null, $pageWidth, $pageHeight, $pageNumber, continuation: true, pdfDesignSettings: $pdfDesignSettings);
        }

        $totals = $detail->totals();

        $y -= 6;
        $writer->line(self::MARGIN, $y, $pageWidth - self::MARGIN, $y, 1.0, $pdfDesignSettings?->accentColorLinePdfString() ?? '0.4 0.4 0.4');
        $y -= 20;

        // Nutzerwunsch: EINE "Zwischensumme" über alle Positionen der
        // Tabelle oben — Mietpositionen UND Freitext-Posten (gemeinsame Basis
        // für Zubehörpauschale/Kombirabatt, siehe DocumentTotals::calculate());
        // keine eigene "Freitext-Posten"-Zeile mehr.
        $this->drawSummaryLine($writer, $pageWidth, $y, 'Zwischensumme:', $this->formatAmount($totals->rentalNetTotal + $totals->freeTextTotal));
        $y -= 14;

        $orderConfirmation = $detail->orderConfirmation;
        if ($orderConfirmation->accessoryFlatRateEnabled && $orderConfirmation->accessoryFlatRatePercent !== null) {
            $this->drawSummaryLine($writer, $pageWidth, $y, 'Zubehörpauschale (' . number_format((float) $orderConfirmation->accessoryFlatRatePercent, 2, ',', '.') . '%):', '+' . $this->formatAmount($totals->accessoryFlatRateAmount));
            $y -= 14;
        }

        if ($orderConfirmation->discountType !== null && $orderConfirmation->discountValue !== null) {
            $discountLabel = $orderConfirmation->discountType === 'percent'
                ? 'Kombirabatt (' . number_format((float) $orderConfirmation->discountValue, 2, ',', '.') . '%):'
                : 'Kombirabatt (Festbetrag):';
            $this->drawSummaryLine($writer, $pageWidth, $y, $discountLabel, '-' . $this->formatAmount($totals->discountAmount));
            $y -= 14;
        }

        // Travel costs of a tour (migration 182) as their own table.
        $travelPage = function () use ($writer, $detail, $pageWidth, $pageHeight, $pdfDesignSettings, &$pageNumber): float {
            $pageNumber++;
            $writer->addPage();

            return $this->drawHeader($writer, $detail, null, null, null, $pageWidth, $pageHeight, $pageNumber, continuation: true, pdfDesignSettings: $pdfDesignSettings) - 20;
        };
        // Labor time and sale positions copied from the offer (migration 205)
        // as their own tables, like on the offer PDF.
        $hasExtraTables = false;
        $laborRows = $this->buildLaborRows($detail);
        if ($laborRows !== []) {
            $y = $this->drawTableSection($writer, $y, $pageWidth, 'Arbeitszeit', ['Leistung', 'Menge', 'Einzelpreis', 'Summe'], $laborRows, $travelPage, $pdfDesignSettings);
            $hasExtraTables = true;
        }
        $saleRows = $this->buildSaleRows($detail);
        if ($saleRows !== []) {
            $y = $this->drawTableSection($writer, $y, $pageWidth, 'Verkaufspositionen', ['Artikel', 'Menge', 'Einzelpreis', 'Summe'], $saleRows, $travelPage, $pdfDesignSettings);
            $hasExtraTables = true;
        }
        $travelCostRows = $detail->travelCosts !== null
            ? TravelCostPdfRows::build($detail->travelCosts, $this->columnLayout()['article']['width'], self::TABLE_FONT_SIZE, fn (string $text, float $width, float $fontSize): array => $this->wrapText($text, $width, $fontSize), fn (float $amount): string => $this->formatAmount($amount))
            : [];
        $travelCostLineCount = count($travelCostRows);
        $travelCostNote = $detail->travelCosts !== null ? TravelCostPdfRows::estimateNote($detail->travelCosts) : null;
        if ($travelCostRows !== [] && $travelCostNote !== null) {
            $travelCostRows[] = TravelCostPdfRows::noteRow($travelCostNote, $this->columnLayout()['article']['width'], fn (string $text, float $width, float $fontSize): array => $this->wrapText($text, $width, $fontSize));
        }
        if ($travelCostRows !== []) {
            $y = $this->drawTableSection($writer, $y, $pageWidth, TravelCostPdfRows::TITLE, TravelCostPdfRows::LABELS, $travelCostRows, $travelPage, $pdfDesignSettings);
            if ($travelCostLineCount > 1) {
                $y -= 12;
                $this->drawSummaryLine($writer, $pageWidth, $y, 'Summe Fahrtkosten:', $this->formatAmount($totals->travelCostTotal));
                $y -= 4;
            }
        }
        if ($travelCostRows !== [] || $hasExtraTables) {
            if ($y - 80 < self::CONTENT_BOTTOM) {
                $y = $travelPage();
            }
            $y -= 6;
            $writer->line(self::MARGIN, $y, $pageWidth - self::MARGIN, $y, 1.0, $pdfDesignSettings?->accentColorLinePdfString() ?? '0.4 0.4 0.4');
            $y -= 16;
        }

        $y -= 4;
        // Umsatzsteuer (Rechnungseinstellungen): Kleinunternehmer → eine
        // Gesamtsumme + §19-Hinweis, sonst Netto/USt/Brutto wie auf Rechnungen.
        if ($detail->isSmallBusiness ?? true) {
            $this->drawSummaryLine($writer, $pageWidth, $y, 'Gesamtsumme:', $this->formatAmount($totals->grossTotal), 10, true);
            $y -= 16;
            if ($detail->isSmallBusiness === true) {
                $writer->text(self::MARGIN, $y, \App\Infrastructure\Pdf\TaxNote::smallBusiness(), 8.5);
                $y -= 14;
            }
            $y -= 14;
        } else {
            $this->drawSummaryLine($writer, $pageWidth, $y, 'Nettosumme:', $this->formatAmount($totals->netTotal));
            $y -= 14;
            $this->drawSummaryLine($writer, $pageWidth, $y, 'zzgl. ' . number_format((float) $detail->vatRatePercent, 2, ',', '.') . '% USt:', $this->formatAmount($totals->taxAmount));
            $y -= 16;
            $this->drawSummaryLine($writer, $pageWidth, $y, 'Gesamtbetrag (brutto):', $this->formatAmount($totals->grossTotal), 10, true);
            $y -= 30;
        }

        // Seitenumbruch-Helfer für den Zahlungsbedingungen-Block.
        $newPage = function () use ($writer, $detail, $pageWidth, $pageHeight, $pdfDesignSettings, &$pageNumber): float {
            $pageNumber++;
            $writer->addPage();

            return $this->drawHeader($writer, $detail, null, null, null, $pageWidth, $pageHeight, $pageNumber, continuation: true, pdfDesignSettings: $pdfDesignSettings) - 20;
        };

        // Deposit hint (migration 194), calculated from customer and articles.
        $depositQuantities = [];
        foreach ($detail->items as $depositEntry) {
            $depositQuantities[$depositEntry->item->articleId] = ($depositQuantities[$depositEntry->item->articleId] ?? 0) + $depositEntry->item->quantity;
        }
        $depositNote = \App\Infrastructure\Http\DepositLookup::documentNote($orderConfirmation->customerId, $depositQuantities);
        if ($depositNote !== null) {
            foreach ($this->wrapText($depositNote, $pageWidth - 2 * self::MARGIN, 8.5) as $depositLine) {
                if ($y < self::CONTENT_BOTTOM) {
                    $y = $newPage();
                }
                $writer->text(self::MARGIN, $y, $depositLine, 8.5, true);
                $y -= 12;
            }
            $y -= 10;
        }

        // Subrentals (migration 199): material the supplier invoices to the organizer directly.
        $directBillingNote = \App\Infrastructure\Http\SubrentalLookup::directBillingDocumentNote($orderConfirmation->sourceRentalId);
        if ($directBillingNote !== null) {
            foreach ($this->wrapText($directBillingNote, $pageWidth - 2 * self::MARGIN, 8.5) as $directBillingLine) {
                if ($y < self::CONTENT_BOTTOM) {
                    $y = $newPage();
                }
                $writer->text(self::MARGIN, $y, $directBillingLine, 8.5, true);
                $y -= 12;
            }
            $y -= 10;
        }

        // Zahlungsbedingungen (Zahlungsart mit Zahlungsziel, Migration 106)
        // unter der Summe — das Zahlungsziel gilt ab Rechnungsstellung.
        if ($detail->paymentMethod !== null) {
            $paymentMethod = $detail->paymentMethod;
            $paymentLines = ['Zahlungsbedingungen: ' . $paymentMethod->name . ' – ' . $paymentMethod->termLabel() . ($paymentMethod->paymentTermDays > 0 ? ' nach Rechnungsstellung' : '')];
            $note = $paymentMethod->renderNote();
            if ($note !== null) {
                foreach ($this->wrapText(str_replace(["\r\n", "\n"], ' ', $note), $pageWidth - 2 * self::MARGIN, 8.5) as $noteLine) {
                    $paymentLines[] = $noteLine;
                }
            }
            foreach ($paymentLines as $paymentLine) {
                if ($y < self::CONTENT_BOTTOM) {
                    $y = $newPage();
                }
                $writer->text(self::MARGIN, $y, $paymentLine, 8.5);
                $y -= 12;
            }
            $y -= 10;
        }

        // Dokumenteigener Schlusstext (OrderConfirmation::$closingText) —
        // siehe Klassen-Doc oben: einziger Rich-Text-Anwendungsfall dieser
        // Klasse, identisches Rendering-Muster wie in Invoice-/
        // OfferPdfGenerator::generate().
        $documentClosingBlocks = $this->richTextRenderer->parse($orderConfirmation->closingText);
        if ($documentClosingBlocks !== []) {
            $documentClosingPageNumber = $pageNumber;
            $y = $this->richTextRenderer->render(
                $writer,
                $documentClosingBlocks,
                self::MARGIN,
                $y - 10.0,
                $pageWidth - 2 * self::MARGIN,
                self::CONTENT_BOTTOM,
                function () use ($writer, $detail, $companySettings, $pageWidth, $pageHeight, $pdfDesignSettings, &$documentClosingPageNumber): float {
                    $documentClosingPageNumber++;
                    $writer->addPage();

                    return $this->drawHeader($writer, $detail, $companySettings, null, null, $pageWidth, $pageHeight, $documentClosingPageNumber, continuation: true, pdfDesignSettings: $pdfDesignSettings);
                }
            );
        }

        // Fußzeile (Firma | Kontakt/Steuernummer | Bank) auf jeder Seite.
        $this->footer?->drawOnAllPages($writer, null);

        return $writer->output();
    }

    /** @return array<int, array{nameLines: string[], quantity: string, unitPrice: string, lineTotal: string, isSection: bool}> */
    private function buildRows(OrderConfirmationDetail $detail): array
    {
        $columns = $this->columnLayout();
        $rows = [];

        foreach ($detail->orderedRows() as $row) {
            if ($row->type === OrderConfirmationRow::TYPE_SECTION) {
                /** @var OrderConfirmationSectionText $sectionText */
                $sectionText = $row->data;
                $rows[] = [
                    'nameLines' => $this->wrapText($sectionText->heading, $columns['article']['width'], self::TABLE_FONT_SIZE),
                    'quantity' => '',
                    'unitPrice' => '',
                    'lineTotal' => '',
                    'isSection' => true,
                ];

                continue;
            }

            if ($row->type === OrderConfirmationRow::TYPE_FREE_TEXT) {
                /** @var OrderConfirmationFreeTextItem $item */
                $item = $row->data;
                $rows[] = [
                    'nameLines' => $this->wrapText($item->description, $columns['article']['width'], self::TABLE_FONT_SIZE),
                    // Sets (Migration 113): Inhalt des Sets/Upgrades klein und kursiv darunter.
                    'shortTextLines' => isset($detail->setContents[$item->id]) ? $this->wrapText($detail->setContents[$item->id], $columns['article']['width'], ArticlePdfRow::SHORT_TEXT_FONT_SIZE) : [],
                    'quantity' => rtrim(rtrim(number_format((float) $item->quantity, 2, ',', '.'), '0'), ','),
                    'unitPrice' => number_format((float) $item->unitPrice, 2, ',', '.') . $this->currency(),
                    'lineTotal' => number_format($item->lineTotal(), 2, ',', '.') . $this->currency(),
                    'isSection' => false,
                ];

                continue;
            }

            $entry = $row->data;
            // Bundles (Migration 107): Bestandteile als Zusatzzeile(n)
            // unter dem Bundle-Namen ("enthält: 2× …, 1× …"); Migration 109:
            // Dokumentbild links und Kurztext kursiv darunter.
            $nameColumn = $this->articleRow()->nameColumn(
                $entry->article,
                [
                    $entry->displayName(),
                    isset($detail->bundleComponents[$entry->article->id])
                        ? \App\Application\Article\Query\BundleComponentResolver::describe($detail->bundleComponents[$entry->article->id], (int) $entry->item->quantity)
                        : null,
                ],
                $columns['article']['width'],
                self::TABLE_FONT_SIZE,
                fn (string $text, float $width, float $fontSize): array => $this->wrapText($text, $width, $fontSize),
            );
            $rows[] = [
                'nameLines' => $nameColumn['nameLines'],
                'shortTextLines' => $nameColumn['shortTextLines'],
                'image' => $nameColumn['image'],
                'quantity' => (string) $entry->item->quantity,
                'unitPrice' => number_format((float) $entry->item->unitPricePerDay, 2, ',', '.') . $this->currency(),
                'lineTotal' => number_format($entry->lineTotal(), 2, ',', '.') . $this->currency(),
                'isSection' => false,
            ];
        }

        return $rows;
    }

    private function drawHeader(
        SimplePdfWriter $writer,
        OrderConfirmationDetail $detail,
        ?CompanySettings $companySettings,
        ?string $logoJpeg,
        ?array $logoBox,
        float $pageWidth,
        float $pageHeight,
        int $pageNumber,
        bool $continuation = false,
        ?PdfDesignSettings $pdfDesignSettings = null,
        ?PdfLayoutSettings $layout = null
    ): float {
        $this->drawFoldMarks($writer, $pageHeight);

        // Header frames (see HeaderFrames): every block is drawn at its own
        // position from the layout editor or at its default; the body starts
        // below the lowest block.
        $frames = new HeaderFrames($pageHeight);

        // Continuation pages have their own blocks (PdfLayoutSettings::continuation()).
        if ($continuation) {
            $layout ??= $this->runLayout;
            [$logoJpeg, $logoBox] = $logoJpeg !== null ? [$logoJpeg, $logoBox] : $this->runLogo;
        }
        $pageLayout = $continuation ? $layout?->continuation() : $layout;
        $hidden = static fn (string $key, bool $default = false): bool => $pageLayout?->isHidden($key, $default) ?? $default;

        if ($logoJpeg !== null && $logoBox !== null && !$hidden('logo', $continuation)) {
            $logoOverride = $pageLayout?->get('logo');
            [$logoWidth, $logoHeight] = HeaderFrames::logoSize($logoBox, $logoOverride);
            $logoX = $pdfDesignSettings?->logoPosition === PdfDesignSettings::LOGO_POSITION_LEFT
                ? self::MARGIN
                : $pageWidth - self::MARGIN - $logoWidth;
            $logoPoint = HeaderFrames::point($logoOverride, $logoX, $pageHeight - self::MARGIN, $pageHeight);
            $writer->image($logoJpeg, $logoPoint['x'], $logoPoint['y'] - $logoHeight, $logoWidth, $logoHeight);
            $frames->occupy($logoPoint['y'] - $logoHeight);
        }

        // Page number: its own frame, on every page (first page: below the
        // logo, continuation pages: level with the title).
        if (!$hidden('page_number')) {
            $pageNumberOverride = $pageLayout?->get('page_number');
            $pageNumberPoint = HeaderFrames::point($pageNumberOverride, $pageWidth - self::MARGIN - 50, $pageHeight - self::MARGIN - ($continuation ? 4 : 60), $pageHeight);
            $writer->text($pageNumberPoint['x'], $pageNumberPoint['y'], 'Seite ' . $pageNumber, $pageNumberOverride?->fontSize ?? 8.0);
        }

        $accent = $pdfDesignSettings?->accentColorPdfString() ?? '0 0 0';
        $infoSettings = $layout?->infoBlock ?? new InfoBlockSettings();
        $baseTitle = InfoBlock::title($infoSettings, 'Auftragsbestätigung', $detail->orderConfirmation->orderConfirmationNumber);

        if ($continuation) {
            if (!$hidden('title')) {
                $titleOverride = $pageLayout?->get('title');
                $titlePoint = HeaderFrames::point($titleOverride, self::MARGIN, $pageHeight - self::MARGIN, $pageHeight);
                $titleFontSize = $titleOverride?->fontSize ?? 18.0;
                $writer->textInRole(SimplePdfWriter::ROLE_HEADING, $titlePoint['x'], $titlePoint['y'] - 4, $baseTitle . ' (Fortsetzung)', $titleFontSize, true, color: $accent);
                $frames->occupyText($titlePoint['y'] - 4, $titleFontSize);
            }
            // Body below the lowest block (title at its default: 30 pt below the margin).
            $y = min($frames->lowestY(), $pageHeight - self::MARGIN) - 21.5;
        } else {
            // Fensterkuvert-Adresszone: NUR auf der ersten Seite.
            if ($companySettings !== null) {
                $frames->occupy($this->drawWindowEnvelopeAddress($writer, $detail, $companySettings, $pageHeight, $layout));
            }

            // Default: title below the window zone (y = 90 mm from the top).
            $defaultTitleY = $pageHeight - (self::WINDOW_ZONE_BOTTOM_MM * self::MM_TO_PT) - 10.0;
            $titleOverride = $layout?->get('title');
            $titlePoint = HeaderFrames::point($titleOverride, self::MARGIN, $defaultTitleY, $pageHeight);
            $titleFontSize = $titleOverride?->fontSize ?? 18.0;
            if (!$hidden('title')) {
                $writer->textInRole(SimplePdfWriter::ROLE_HEADING, $titlePoint['x'], $titlePoint['y'] - 4, $baseTitle, $titleFontSize, true, color: $accent);
                $frames->occupyText($titlePoint['y'] - 4, $titleFontSize);
            }

            if (!$hidden('info_lines')) {
                $infoLinesOverride = $layout?->get('info_lines');
                $infoPoint = HeaderFrames::point($infoLinesOverride, self::MARGIN, $defaultTitleY - 30.0, $pageHeight);
                $infoLinesFontSize = $infoLinesOverride?->fontSize ?? 10.0;
                $infoLines = InfoBlock::lines($infoSettings, PdfDocumentType::OrderConfirmation, $this->infoValues($detail), $this->buildInfoLines($detail, skipNumber: $infoSettings->numberInTitle));
                InfoBlock::draw($writer, $infoSettings, $infoLines, $infoPoint['x'], $infoPoint['y'], $infoLinesFontSize, $infoLinesOverride?->widthPt(), $frames);
            }

            // Body: starts below the lowest header frame.
            $y = $frames->lowestY() - 11.5;
        }

        $y -= 6;
        $writer->line(self::MARGIN, $y, $pageWidth - self::MARGIN, $y, 1.0, $pdfDesignSettings?->accentColorLinePdfString() ?? '0.4 0.4 0.4');
        $y -= 20;

        return $y;
    }

    /** @return string[] */
    private function buildInfoLines(OrderConfirmationDetail $detail, bool $skipNumber = false): array
    {
        $orderConfirmation = $detail->orderConfirmation;
        $lines = [];
        if (!$skipNumber) {
            $lines[] = 'Auftragsbestätigungsnummer: ' . $orderConfirmation->orderConfirmationNumber;
        }
        $lines[] = 'Datum: ' . $orderConfirmation->createdAt->format('d.m.Y');

        if ($orderConfirmation->eventLocation !== null && trim($orderConfirmation->eventLocation) !== '') {
            $lines[] = 'Ort: ' . $orderConfirmation->eventLocation;
        }

        // Siehe InvoicePdfGenerator für die identische Begründung (Zeitraum
        // optional seit Migration 102).
        if ($orderConfirmation->startDate !== null && $orderConfirmation->endDate !== null) {
            $lines[] = 'Zeitraum: ' . $orderConfirmation->startDate->format('d.m.Y') . ' - ' . $orderConfirmation->endDate->format('d.m.Y');
        }

        if ($orderConfirmation->note !== null && trim($orderConfirmation->note) !== '') {
            $lines[] = 'Anmerkung: ' . $orderConfirmation->note;
        }

        return $lines;
    }

    /**
     * Placeholder values of the info block (see InfoBlockSettings::placeholdersFor()).
     *
     * @return array<string, string|null>
     */
    private function infoValues(OrderConfirmationDetail $detail): array
    {
        $orderConfirmation = $detail->orderConfirmation;
        $company = $this->footer?->placeholderValues() ?? [];

        return [
            'nummer' => $orderConfirmation->orderConfirmationNumber,
            'datum' => $orderConfirmation->createdAt->format('d.m.Y'),
            'anmerkung' => $orderConfirmation->note,
        ] + InfoBlock::commonValues($detail->customer, $orderConfirmation->eventLocation, $orderConfirmation->startDate, $orderConfirmation->endDate, $company['steuernummer'] ?? null, $company['ust_id'] ?? null);
    }

    private function drawFoldMarks(SimplePdfWriter $writer, float $pageHeight): void
    {
        foreach (self::FOLD_MARK_AT_MM as $mmFromTop) {
            $y = $pageHeight - ($mmFromTop * self::MM_TO_PT);
            $writer->line(0.0, $y, self::FOLD_MARK_LENGTH_MM * self::MM_TO_PT, $y, 0.5, '0.5 0.5 0.5');
        }
    }

    private function drawWindowEnvelopeAddress(SimplePdfWriter $writer, OrderConfirmationDetail $detail, CompanySettings $companySettings, float $pageHeight, ?PdfLayoutSettings $layout = null): float
    {
        $zoneX = self::WINDOW_ZONE_LEFT_MM * self::MM_TO_PT;
        $zoneTopY = $pageHeight - (self::WINDOW_ZONE_TOP_MM * self::MM_TO_PT);

        $returnLine = ($layout?->isHidden('return_address') ?? false) ? null : $this->buildReturnAddressLine($companySettings);
        $returnOverride = $layout?->get('return_address');
        $addressOverride = $layout?->get('customer_address');

        // Empfängeradresse: Standard direkt unter der Absenderzeile in der
        // DIN-5008-Fensterzone, per Layout-Editor überschreibbar.
        $addressX = $zoneX;
        $addressY = $zoneTopY - 25.0;
        $addressFontSize = 10.0;
        if ($addressOverride !== null) {
            $addressPoint = $addressOverride->toPdfPoint($pageHeight);
            $addressX = $addressPoint['x'];
            $addressY = $addressPoint['y'];
            $addressFontSize = $addressOverride->fontSize ?? 10.0;
        }

        // Einzeilige Absenderangabe (Rücksendeadresse) über der
        // Empfängeradresse. Nutzerhinweis "fehlt über der Kundenadresse":
        // wurde nur die Kundenadresse im Layout-Editor verschoben, wandert
        // die Absenderzeile jetzt mit (statt allein an der Standardposition
        // zurückzubleiben); eine eigene Position der Absenderzeile im
        // Layout-Editor hat weiterhin Vorrang. Dünne Unterstreichung wie bei
        // DIN-5008-Rücksendeangaben üblich.
        $returnFontSize = $returnOverride?->fontSize ?? 7.5;
        if ($returnOverride !== null) {
            $returnPoint = $returnOverride->toPdfPoint($pageHeight);
            $returnX = $returnPoint['x'];
            $returnY = $returnPoint['y'];
        } else {
            $returnX = $addressX;
            $returnY = $addressY + 18.0;
        }
        if ($returnLine !== null) {
            $writer->text($returnX, $returnY, $returnLine, $returnFontSize);
            $writer->line($returnX, $returnY - 2.0, $returnX + $writer->textWidth($returnLine, $returnFontSize), $returnY - 2.0, 0.4, '0.3 0.3 0.3');
        }

        $y = $addressY;
        $lowestY = $returnLine !== null ? $returnY - 2.0 : $addressY;

        foreach (($layout?->isHidden('customer_address') ?? false) ? [] : $this->buildCustomerAddressLines($detail->customer, $detail->contact) as $line) {
            $writer->text($addressX, $y, $line, $addressFontSize);
            $lowestY = min($lowestY, $y - $addressFontSize * HeaderFrames::DESCENT);
            $y -= 12.5;
        }

        return $lowestY;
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

    /**
     * Ansprechpartner-Auswahl (Migration 104): siehe
     * InvoicePdfGenerator::buildCustomerAddressLines() für die identische
     * Begründung/Semantik.
     *
     * @return string[]
     */
    private function buildCustomerAddressLines(?Customer $customer, ?CustomerContact $contact = null): array
    {
        if ($customer === null) {
            return ['Noch nicht zugeordnet'];
        }

        $lines = [$customer->displayName()];

        $useContactAddress = $contact !== null && $contact->hasOwnAddress();
        if ($contact !== null) {
            $lines[] = $contact->name;
        }

        $addressLine2 = $useContactAddress ? $contact->addressLine2 : $customer->addressLine2;
        $street = $useContactAddress ? $contact->street : $customer->street;
        $postalCode = $useContactAddress ? $contact->postalCode : $customer->postalCode;
        $city = $useContactAddress ? $contact->city : $customer->city;

        if ($addressLine2 !== null && trim($addressLine2) !== '') {
            $lines[] = trim($addressLine2);
        }
        if ($street !== null && trim($street) !== '') {
            $lines[] = trim($street);
        }
        $cityLine = trim(($postalCode ?? '') . ' ' . ($city ?? ''));
        if ($cityLine !== '') {
            $lines[] = $cityLine;
        }

        return $lines;
    }

    /**
     * Additional table (travel costs) with heading and table header in the
     * grid of the item table; the header repeats after a page break (same
     * as OfferPdfGenerator::drawTableSection()).
     *
     * @param string[] $labels
     * @param array<int, array{nameLines: string[], quantity: string, unitPrice: string, lineTotal: string, isSection: bool}> $rows
     * @param callable(): float $newPage
     */
    private function drawTableSection(SimplePdfWriter $writer, float $y, float $pageWidth, string $title, array $labels, array $rows, callable $newPage, ?PdfDesignSettings $pdfDesignSettings): float
    {
        $y -= 16;
        $firstRowHeight = ArticlePdfRow::contentHeight($rows[0], self::TABLE_LINE_HEIGHT) + self::TABLE_ROW_PADDING;
        if ($y - 36 - $firstRowHeight < self::CONTENT_BOTTOM) {
            $y = $newPage();
        }

        $writer->textInRole(SimplePdfWriter::ROLE_HEADING, self::MARGIN, $y, $title, 10, true);
        $y -= 8;
        $y = $this->drawTableHeader($writer, $y, $pageWidth, $pdfDesignSettings, $labels);

        foreach ($rows as $row) {
            $rowHeight = ArticlePdfRow::contentHeight($row, self::TABLE_LINE_HEIGHT) + self::TABLE_ROW_PADDING;
            if ($y - $rowHeight < self::CONTENT_BOTTOM) {
                $y = $newPage();
                $y = $this->drawTableHeader($writer, $y, $pageWidth, $pdfDesignSettings, $labels);
            }
            $this->drawRow($writer, $y, $row);
            $y -= $rowHeight;
        }

        return $y;
    }

    /** @return array{article: array{x: float, width: float}, quantity: array{x: float, width: float}, unitPrice: array{x: float, width: float}, lineTotal: array{x: float, width: float}} */
    /** @return array<int, array{nameLines: string[], quantity: string, unitPrice: string, lineTotal: string, isSection: bool}> */
    private function buildLaborRows(OrderConfirmationDetail $detail): array
    {
        $columns = $this->columnLayout();
        $rows = [];
        foreach ($detail->laborItems as $laborEntry) {
            $name = $laborEntry->laborTimeArticle->name
                . ($laborEntry->user !== null ? ' – ' . $laborEntry->user->displayName() : '');
            $rows[] = [
                'nameLines' => $this->wrapText($name, $columns['article']['width'], self::TABLE_FONT_SIZE),
                'quantity' => number_format((float) $laborEntry->item->hours, 2, ',', '.') . ' ' . $laborEntry->item->billingUnit->shortLabel(),
                'unitPrice' => $this->formatAmount((float) $laborEntry->item->unitRatePerHour),
                'lineTotal' => $this->formatAmount($laborEntry->lineTotal()),
                'isSection' => false,
            ];
        }

        return $rows;
    }

    /** @return array<int, array{nameLines: string[], quantity: string, unitPrice: string, lineTotal: string, isSection: bool}> */
    private function buildSaleRows(OrderConfirmationDetail $detail): array
    {
        $columns = $this->columnLayout();
        $rows = [];
        foreach ($detail->saleItems as $saleEntry) {
            $nameColumn = $this->articleRow()->nameColumn(
                $saleEntry->article,
                [$saleEntry->displayName()],
                $columns['article']['width'],
                self::TABLE_FONT_SIZE,
                fn (string $text, float $width, float $fontSize): array => $this->wrapText($text, $width, $fontSize),
            );
            $rows[] = [
                'nameLines' => $nameColumn['nameLines'],
                'shortTextLines' => $nameColumn['shortTextLines'],
                'image' => $nameColumn['image'],
                'quantity' => (string) $saleEntry->item->quantity,
                'unitPrice' => $this->formatAmount((float) $saleEntry->item->unitPrice),
                'lineTotal' => $this->formatAmount($saleEntry->lineTotal()),
                'isSection' => false,
            ];
        }

        return $rows;
    }

    private function columnLayout(): array
    {
        return [
            'article' => ['x' => self::MARGIN, 'width' => 250.0],
            'quantity' => ['x' => self::MARGIN + 260.0, 'width' => 55.0],
            'unitPrice' => ['x' => self::MARGIN + 325.0, 'width' => 90.0],
            'lineTotal' => ['x' => self::MARGIN + 425.0, 'width' => 90.0],
        ];
    }

    /** @param string[] $labels Spaltenüberschriften: Bezeichnung, Menge, Einzelpreis, Summe */
    private function drawTableHeader(SimplePdfWriter $writer, float $y, float $pageWidth, ?PdfDesignSettings $pdfDesignSettings = null, array $labels = ['Bezeichnung', 'Menge', 'Einzelpreis', 'Summe']): float
    {
        $previousFontRole = $writer->setFontRole(SimplePdfWriter::ROLE_TABLE);
        try {
            $columns = $this->columnLayout();

            $writer->filledRect(self::MARGIN, $y - 14, $pageWidth - 2 * self::MARGIN, 18, $pdfDesignSettings?->accentColorTintPdfString() ?? '0.92 0.92 0.92');
            $writer->text($columns['article']['x'] + 2, $y - 8, $labels[0], 9, true);
            $writer->text($columns['quantity']['x'] + 2, $y - 8, $labels[1], 9, true);
            // Preisspalten rechtsbündig (Nutzerwunsch), Überschriften passend dazu.
            $writer->textRight($this->columnRight($columns['unitPrice']), $y - 8, $labels[2], 9, true);
            $writer->textRight($this->columnRight($columns['lineTotal']), $y - 8, $labels[3], 9, true);

            return $y - 22;
        } finally {
            $writer->setFontRole($previousFontRole);
        }
    }

    /** @param array{nameLines: string[], quantity: string, unitPrice: string, lineTotal: string, isSection: bool} $row */
    private function drawRow(SimplePdfWriter $writer, float $topY, array $row): void
    {
        $previousFontRole = $writer->setFontRole(SimplePdfWriter::ROLE_TABLE);
        try {
            $columns = $this->columnLayout();
            $baseline = $topY - self::TABLE_LINE_HEIGHT + 2;

            ArticlePdfRow::drawNameColumn($writer, $columns['article']['x'] + 2, $topY, $row, self::TABLE_FONT_SIZE, self::TABLE_LINE_HEIGHT, $row['isSection']);

            if (!$row['isSection']) {
                $writer->text($columns['quantity']['x'] + 2, $baseline, $row['quantity'], self::TABLE_FONT_SIZE);
                $writer->textRight($this->columnRight($columns['unitPrice']), $baseline, $row['unitPrice'], self::TABLE_FONT_SIZE);
                $writer->textRight($this->columnRight($columns['lineTotal']), $baseline, $row['lineTotal'], self::TABLE_FONT_SIZE);
            }
        } finally {
            $writer->setFontRole($previousFontRole);
        }
    }

    private ?ArticlePdfRow $articleRow = null;

    private function articleRow(): ArticlePdfRow
    {
        return $this->articleRow ??= new ArticlePdfRow($this->fileStorage);
    }

    /** @param array{x: float, width: float} $column */
    private function columnRight(array $column): float
    {
        return $column['x'] + $column['width'] - 2;
    }

    private function formatAmount(float $amount): string
    {
        return number_format($amount, 2, ',', '.') . $this->currency();
    }

    /**
     * Summenzeile unterhalb der Tabellen: Bezeichnung links im Summenblock,
     * Betrag rechtsbündig an derselben Kante wie die "Summe"-Spalte.
     */
    private function drawSummaryLine(SimplePdfWriter $writer, float $pageWidth, float $y, string $label, string $amount, float $fontSize = 9, bool $bold = false): void
    {
        $previousFontRole = $writer->setFontRole(SimplePdfWriter::ROLE_TABLE);
        try {
            $writer->text($pageWidth - self::MARGIN - 230, $y, $label, $fontSize, $bold);
            $writer->textRight($this->columnRight($this->columnLayout()['lineTotal']), $y, $amount, $fontSize, $bold);
        } finally {
            $writer->setFontRole($previousFontRole);
        }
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

        $wrapped = wordwrap($text, $maxChars, "\n", true);

        return explode("\n", $wrapped);
    }

    private function prepareLogoJpeg(CompanySettings $companySettings): ?string
    {
        if ($companySettings->logoFilename === null || !extension_loaded('gd')) {
            return null;
        }

        $absolutePath = $this->fileStorage->absolutePath('company', $companySettings->logoFilename);
        if (!is_file($absolutePath)) {
            return null;
        }

        $data = @file_get_contents($absolutePath);
        if ($data === false || $data === '') {
            return null;
        }

        $source = @imagecreatefromstring($data);
        if ($source === false) {
            return null;
        }

        $width = imagesx($source);
        $height = imagesy($source);
        if ($width <= 0 || $height <= 0) {
            imagedestroy($source);

            return null;
        }

        $canvas = imagecreatetruecolor($width, $height);
        $white = imagecolorallocate($canvas, 255, 255, 255);
        imagefilledrectangle($canvas, 0, 0, $width, $height, $white);
        imagealphablending($canvas, true);
        imagecopy($canvas, $source, 0, 0, 0, 0, $width, $height);
        imagedestroy($source);

        ob_start();
        imagejpeg($canvas, null, 88);
        $jpegBytes = ob_get_clean();
        imagedestroy($canvas);

        return $jpegBytes === false || $jpegBytes === '' ? null : $jpegBytes;
    }

    /** @return array{0: float, 1: float} */
    private function fitBox(string $jpegBytes, float $maxWidth, float $maxHeight): array
    {
        $size = @getimagesizefromstring($jpegBytes);
        if ($size === false) {
            return [$maxWidth, $maxHeight];
        }

        [$pixelWidth, $pixelHeight] = $size;
        if ($pixelWidth <= 0 || $pixelHeight <= 0) {
            return [$maxWidth, $maxHeight];
        }

        $scale = min($maxWidth / $pixelWidth, $maxHeight / $pixelHeight);

        return [$pixelWidth * $scale, $pixelHeight * $scale];
    }

    /** Währungsangabe hinter Beträgen (Einstellungen › PDF-Design, Migration 110). */
    private function currency(): string
    {
        return $this->amountFormatter?->suffix() ?? ' EUR';
    }

    /** Starttext absatzweise umbrechen und zeichnen; liefert die neue y-Position. */
    private function drawIntroText(SimplePdfWriter $writer, string $text, float $y, float $pageWidth): float
    {
        $y -= 4;
        foreach (explode("\n", $text) as $paragraph) {
            if (trim($paragraph) === '') {
                $y -= 8;
                continue;
            }
            foreach ($this->wrapText($paragraph, $pageWidth - 2 * self::MARGIN, 10) as $line) {
                $writer->text(self::MARGIN, $y, $line, 10);
                $y -= 13;
            }
        }

        return $y - 8;
    }
}
