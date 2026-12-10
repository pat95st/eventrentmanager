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

    /**
     * @param bool $logoLeft PdfDesignSettings logo position "left" (only offer, order confirmation and invoice honour it)
     * @return array<string, PdfLayoutElementDefinition> keyed nach element_key, in Zeichen-Reihenfolge
     */
    public static function elementsFor(PdfDocumentType $type, bool $logoLeft = false): array
    {
        $elements = match ($type) {
            PdfDocumentType::Invoice, PdfDocumentType::Offer => [
                new PdfLayoutElementDefinition('logo', 'Logo', self::LOGO_RIGHT_X_MM, self::MARGIN_MM, 42.0, false),
                new PdfLayoutElementDefinition('title', 'Dokumenttitel', self::MARGIN_MM, 93.5, null, true, 18.0),
                new PdfLayoutElementDefinition('info_lines', 'Rechnungsinfo-Block', self::MARGIN_MM, 104.1, 120.0, true, 10.0),
                new PdfLayoutElementDefinition('return_address', 'Absenderzeile (Fensterumschlag)', 20.0, 47.5, 85.0, true, 7.5),
                new PdfLayoutElementDefinition('customer_address', 'Kundenadresse', 20.0, 53.8, 85.0, true, 10.0),
                new PdfLayoutElementDefinition('intro_text', 'Einleitungstext', self::MARGIN_MM, 140.0, 182.0, false),
                new PdfLayoutElementDefinition('closing_text', 'Schlusstext', self::MARGIN_MM, 230.0, 182.0, false),
            ],
            PdfDocumentType::OrderConfirmation => [
                new PdfLayoutElementDefinition('logo', 'Logo', self::LOGO_RIGHT_X_MM, self::MARGIN_MM, 42.0, false),
                new PdfLayoutElementDefinition('title', 'Dokumenttitel', self::MARGIN_MM, 93.5, null, true, 18.0),
                new PdfLayoutElementDefinition('info_lines', 'Auftragsinfo-Block', self::MARGIN_MM, 104.1, 120.0, true, 10.0),
                new PdfLayoutElementDefinition('return_address', 'Absenderzeile (Fensterumschlag)', 20.0, 47.5, 85.0, true, 7.5),
                new PdfLayoutElementDefinition('customer_address', 'Kundenadresse', 20.0, 53.8, 85.0, true, 10.0),
            ],
            PdfDocumentType::Dunning => [
                new PdfLayoutElementDefinition('title', 'Dokumenttitel', 17.6, 53.0, null, true, 16.0),
                new PdfLayoutElementDefinition('return_address', 'Absenderzeile', 17.6, 17.6, 85.0, true, 7.5),
                new PdfLayoutElementDefinition('customer_address', 'Kundenadresse', 17.6, 26.1, 90.0, true, 10.0),
            ],
            PdfDocumentType::PackingList => [
                new PdfLayoutElementDefinition('logo', 'Logo', self::LOGO_RIGHT_X_MM, self::MARGIN_MM, 42.0, false),
                new PdfLayoutElementDefinition('title', 'Dokumenttitel', self::MARGIN_MM, self::MARGIN_MM, null, true, 18.0),
                new PdfLayoutElementDefinition('info_lines', 'Veranstaltungsinfo-Block', self::MARGIN_MM, 24.7, 180.0, true, 10.0),
            ],
            PdfDocumentType::PriceList => [
                // Nutzerwunsch: Logo rechts oben (Standard = rechter Rand,
                // 42 mm breit wie bei den übrigen Dokumenten).
                new PdfLayoutElementDefinition('logo', 'Logo', self::LOGO_RIGHT_X_MM, self::MARGIN_MM, 42.0, false),
                new PdfLayoutElementDefinition('title', 'Dokumenttitel', self::MARGIN_MM, self::MARGIN_MM, null, true, 18.0),
            ],
        };

        $honoursLogoPosition = in_array($type, [PdfDocumentType::Invoice, PdfDocumentType::Offer, PdfDocumentType::OrderConfirmation], true);
        $byKey = [];
        foreach ($elements as $element) {
            if ($logoLeft && $honoursLogoPosition && $element->key === 'logo') {
                $element = new PdfLayoutElementDefinition('logo', $element->label, self::MARGIN_MM, $element->defaultYMm, $element->defaultWidthMm, false);
            }
            $byKey[$element->key] = $element;
        }

        return $byKey;
    }

    /** @return list<string> gültige element_key-Werte für $type, für die Validierung in UpdatePdfLayoutSettingsHandler */
    public static function allowedKeysFor(PdfDocumentType $type): array
    {
        return array_keys(self::elementsFor($type));
    }
}
