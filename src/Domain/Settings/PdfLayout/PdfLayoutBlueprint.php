<?php

declare(strict_types=1);

namespace App\Domain\Settings\PdfLayout;

/**
 * Zentrales Verzeichnis: welche Blöcke bietet der visuelle Editor für
 * welchen Dokumenttyp an (siehe PdfDocumentType), mit Anzeigename und
 * einer Default-Box für die erste Anzeige im Editor, bevor der
 * Administrator etwas verschoben hat.
 *
 * The default boxes mirror where the *PdfGenerator classes draw a block
 * without a saved position (x = left edge; y = top edge for the logo and
 * the text baseline of the first line for text blocks; mm from the top
 * left corner), so that the editor shows the real document. Intro and
 * closing text follow the content, their boxes are approximations.
 *
 * Die Blöcke orientieren sich an dem, was die jeweilige *PdfGenerator-
 * Klasse heute bereits zeichnet (siehe deren drawHeader()-Methode) —
 * reine Freitext-/Tabellen-/Summenbereiche (Positionstabelle,
 * Summenblock, Bankzeile, Vermietbedingungen) sowie die DIN-5008-
 * Falzmarken bleiben bewusst fest, siehe Projektentscheidung dazu.
 * "intro_text"/"closing_text" gibt es nur dort, wo bereits ein
 * entsprechendes *PdfSettings-Freitextfeld existiert (Rechnung/Angebot) —
 * bei der Auftragsbestätigung fehlt dieses Freitextfeld bislang komplett
 * und wird hier NICHT ergänzt (das wäre eine neue Text-Funktion, kein
 * Positionierungs-Feature, siehe Architektur-Dokument).
 */
final class PdfLayoutBlueprint
{
    /** Page margin of the generators (40 pt) in mm. */
    public const MARGIN_MM = 14.1;

    /** Logo at the right margin with its maximum width (120 pt = 42.3 mm). */
    public const LOGO_RIGHT_X_MM = 153.6;

    /** Default edge length of the QR code blocks (72 pt). */
    public const QR_CODE_SIZE_MM = 25.4;

    /** Width between the margins (A4 minus 2 x 40 pt). */
    public const CONTENT_WIDTH_MM = 181.8;

    /** "Seite N" right at the top (page width - margin - 50 pt, margin + 60 pt from the top). */
    public const PAGE_NUMBER_X_MM = 178.3;
    public const PAGE_NUMBER_Y_MM = 35.3;

    /**
     * @param bool $logoLeft PdfDesignSettings logo position "left" (only offer, order confirmation and invoice honour it)
     * @return array<string, PdfLayoutElementDefinition> keyed nach element_key, in Zeichen-Reihenfolge
     */
    public static function elementsFor(PdfDocumentType $type, bool $logoLeft = false, bool $continuation = false): array
    {
        if ($continuation) {
            return self::continuationElementsFor($type, $logoLeft);
        }

        $logo = new PdfLayoutElementDefinition('logo', 'Logo', self::LOGO_RIGHT_X_MM, self::MARGIN_MM, null, false, null, PdfLayoutElementDefinition::ANCHOR_TOP, resize: PdfLayoutElementDefinition::RESIZE_PROPORTIONAL);
        $pageNumber = new PdfLayoutElementDefinition('page_number', 'Seitenzahl', self::PAGE_NUMBER_X_MM, self::PAGE_NUMBER_Y_MM, null, true, 8.0);
        $title = new PdfLayoutElementDefinition('title', 'Dokumenttitel', self::MARGIN_MM, 93.5, null, true, 18.0, baselineShiftPt: 4.0);
        $returnAddress = new PdfLayoutElementDefinition('return_address', 'Absenderzeile (Fensterumschlag)', 20.0, 47.5, null, true, 7.5, followsKey: 'customer_address', followOffsetPt: 18.0);
        $customerAddress = new PdfLayoutElementDefinition('customer_address', 'Kundenadresse', 20.0, 53.8, null, true, 10.0, lineHeightPt: 12.5);
        $info = static fn (string $label, float $y) => new PdfLayoutElementDefinition('info_lines', $label, self::MARGIN_MM, $y, null, true, 10.0, resize: PdfLayoutElementDefinition::RESIZE_WIDTH);
        $richText = static fn (string $key, string $label, float $y) => new PdfLayoutElementDefinition($key, $label, self::MARGIN_MM, $y, self::CONTENT_WIDTH_MM, false, 9.0, lineHeightPt: 12.6, resize: PdfLayoutElementDefinition::RESIZE_WIDTH, flowsWhenAutomatic: true);
        // QR code blocks (offer acceptance link, invoice payment code): y is the
        // top edge, the width the edge length; without an own position they
        // follow the body text (see App\Infrastructure\Pdf\QrCodePdfBlock).
        $qrCode = static fn (string $key, string $label, float $y) => new PdfLayoutElementDefinition($key, $label, self::MARGIN_MM, $y, self::QR_CODE_SIZE_MM, false, null, PdfLayoutElementDefinition::ANCHOR_TOP, resize: PdfLayoutElementDefinition::RESIZE_PROPORTIONAL, flowsWhenAutomatic: true, isQrCode: true);

        $elements = match ($type) {
            PdfDocumentType::Invoice, PdfDocumentType::Offer => [
                $logo,
                $returnAddress,
                $customerAddress,
                $pageNumber,
                $title,
                $info($type === PdfDocumentType::Invoice ? 'Rechnungsinfo-Block' : 'Angebotsinfo-Block', 104.1),
                $richText('intro_text', 'Einleitungstext', 140.0),
                $type === PdfDocumentType::Invoice
                    ? $qrCode('payment_qr', 'QR-Code Überweisung (Banking-App)', 205.0)
                    : null,
                $richText('closing_text', 'Schlusstext', 230.0),
                $type === PdfDocumentType::Offer
                    ? $qrCode('acceptance_qr', 'QR-Code Angebotsannahme', 245.0)
                    : null,
            ],
            PdfDocumentType::OrderConfirmation => [
                $logo,
                $returnAddress,
                $customerAddress,
                $pageNumber,
                $title,
                $info('Auftragsinfo-Block', 104.1),
            ],
            PdfDocumentType::Dunning => [
                new PdfLayoutElementDefinition('return_address', 'Absenderzeile', 17.6, 17.6, null, true, 7.5, followsKey: 'customer_address', followOffsetPt: 24.0),
                new PdfLayoutElementDefinition('customer_address', 'Kundenadresse', 17.6, 26.1, null, true, 10.0, lineHeightPt: 13.0),
                new PdfLayoutElementDefinition('title', 'Dokumenttitel', 17.6, 53.0, null, true, 16.0),
            ],
            PdfDocumentType::PackingList => [
                $logo,
                $pageNumber,
                new PdfLayoutElementDefinition('title', 'Dokumenttitel', self::MARGIN_MM, self::MARGIN_MM, null, true, 18.0, baselineShiftPt: 4.0),
                $info('Veranstaltungsinfo-Block', 24.7),
            ],
            PdfDocumentType::PriceList => [
                // Nutzerwunsch: Logo rechts oben.
                $logo,
                new PdfLayoutElementDefinition('title', 'Dokumenttitel', self::MARGIN_MM, self::MARGIN_MM, null, true, 18.0, baselineShiftPt: 4.0),
            ],
        };

        $honoursLogoPosition = in_array($type, [PdfDocumentType::Invoice, PdfDocumentType::Offer, PdfDocumentType::OrderConfirmation], true);
        $byKey = [];
        foreach (array_filter($elements) as $element) {
            if ($logoLeft && $honoursLogoPosition && $element->key === 'logo') {
                $element = new PdfLayoutElementDefinition('logo', $element->label, self::MARGIN_MM, $element->defaultYMm, null, false, null, PdfLayoutElementDefinition::ANCHOR_TOP, resize: PdfLayoutElementDefinition::RESIZE_PROPORTIONAL);
            }
            $byKey[$element->key] = $element;
        }

        return $byKey;
    }

    /** Document types with continuation pages of their own layout (page 2 onwards). */
    public static function hasContinuationPages(PdfDocumentType $type): bool
    {
        return in_array($type, [PdfDocumentType::Invoice, PdfDocumentType::Offer, PdfDocumentType::OrderConfirmation, PdfDocumentType::PackingList], true);
    }

    /** Continuation pages: "Seite N" level with the title, the logo only when switched on. */
    public const CONTINUATION_PAGE_NUMBER_Y_MM = 15.5;

    /**
     * Blocks of the continuation pages, keyed without the "continuation."
     * prefix they are stored with.
     *
     * @return array<string, PdfLayoutElementDefinition>
     */
    private static function continuationElementsFor(PdfDocumentType $type, bool $logoLeft): array
    {
        if (!self::hasContinuationPages($type)) {
            return [];
        }
        $logoX = $logoLeft && $type !== PdfDocumentType::PackingList ? self::MARGIN_MM : self::LOGO_RIGHT_X_MM;
        $elements = [
            new PdfLayoutElementDefinition('logo', 'Logo', $logoX, self::MARGIN_MM, null, false, null, PdfLayoutElementDefinition::ANCHOR_TOP, resize: PdfLayoutElementDefinition::RESIZE_PROPORTIONAL, hiddenByDefault: true),
            new PdfLayoutElementDefinition('page_number', 'Seitenzahl', self::PAGE_NUMBER_X_MM, self::CONTINUATION_PAGE_NUMBER_Y_MM, null, true, 8.0),
            new PdfLayoutElementDefinition('title', 'Dokumenttitel (Fortsetzung)', self::MARGIN_MM, self::MARGIN_MM, null, true, 18.0, baselineShiftPt: 4.0),
        ];
        $byKey = [];
        foreach ($elements as $element) {
            $byKey[$element->key] = $element;
        }

        return $byKey;
    }

    /** Page margin (left, right and top) of the generator of $type in mm. */
    public static function marginMmFor(PdfDocumentType $type): float
    {
        return $type === PdfDocumentType::Dunning ? 17.6 : self::MARGIN_MM; // DunningPdfGenerator: 50 pt
    }

    /** @return list<string> gültige element_key-Werte für $type, für die Validierung in UpdatePdfLayoutSettingsHandler */
    public static function allowedKeysFor(PdfDocumentType $type, ?bool $continuation = null): array
    {
        $first = array_keys(self::elementsFor($type));
        $next = array_map(
            static fn (string $key) => PdfLayoutSettings::CONTINUATION_PREFIX . $key,
            array_keys(self::elementsFor($type, continuation: true)),
        );

        return match ($continuation) {
            true => $next,
            false => $first,
            null => array_merge($first, $next),
        };
    }
}
