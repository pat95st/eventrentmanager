<?php

declare(strict_types=1);

namespace App\Domain\Settings\PdfLayout;

/**
 * Content and presentation of the info block of one document type
 * (migration 198, edited on the Dokument-Layout page).
 *
 * - lines: null = automatic (the lines the generator has always printed),
 *   otherwise one template per line with placeholders like {nummer}
 *   (see placeholdersFor()). A line whose placeholders are all empty is
 *   left out, like in the footer.
 * - style "table": every line "Bezeichnung: Wert" is split at the first
 *   colon into a label and a value column.
 * - heading: optional bold heading above the block.
 * - numberInTitle: the document number follows the title ("Rechnung
 *   RE-2026-0042"); the automatic number line is then left out.
 */
final class InfoBlockSettings
{
    public const STYLE_LINES = 'lines';
    public const STYLE_TABLE = 'table';
    public const MAX_LINES = 12;
    public const MAX_HEADING_LENGTH = 100;

    /** @param list<string>|null $lines */
    public function __construct(
        public readonly ?array $lines = null,
        public readonly string $style = self::STYLE_LINES,
        public readonly ?string $heading = null,
        public readonly bool $numberInTitle = false,
    ) {
    }

    public function isCustom(): bool
    {
        return $this->lines !== null;
    }

    public function isTable(): bool
    {
        return $this->style === self::STYLE_TABLE;
    }

    public function isDefault(): bool
    {
        return $this->lines === null && $this->style === self::STYLE_LINES && $this->heading === null && !$this->numberInTitle;
    }

    /** Document types with an info block (the price list has none). */
    public static function supports(PdfDocumentType $type): bool
    {
        return $type !== PdfDocumentType::PriceList;
    }

    /** Document types with a number that can follow the title. */
    public static function supportsNumberInTitle(PdfDocumentType $type): bool
    {
        return in_array($type, [PdfDocumentType::Invoice, PdfDocumentType::Offer, PdfDocumentType::OrderConfirmation, PdfDocumentType::Dunning], true);
    }

    /**
     * Placeholder => description for the settings page.
     *
     * @return array<string, string>
     */
    public static function placeholdersFor(PdfDocumentType $type): array
    {
        $customer = [
            'kunde' => 'Kundenname',
            'kundennummer' => 'Kundennummer',
        ];
        $tax = [
            'steuernummer' => 'Steuernummer (Rechnungseinstellungen)',
            'ust_id' => 'USt-IdNr. (Rechnungseinstellungen)',
        ];
        $event = [
            'veranstaltungsort' => 'Veranstaltungsort',
            'zeitraum' => 'Zeitraum "von - bis"',
            'beginn' => 'Beginn',
            'ende' => 'Ende',
        ];

        return match ($type) {
            PdfDocumentType::Invoice => [
                'nummer' => 'Rechnungsnummer',
                'datum' => 'Rechnungsdatum',
                'faellig_am' => 'Fälligkeitsdatum',
                'auftragsdatum' => 'Auftragsdatum',
                'zahlungsziel' => 'Zahlungsziel in Tagen ("14 Tage" / "sofort")',
            ] + $event + [
                'referenz' => 'Ihre Referenz (Bestellnummer des Kunden)',
                'anmerkung' => 'Anmerkung',
            ] + $customer + $tax,
            PdfDocumentType::Offer => [
                'nummer' => 'Angebotsnummer',
                'datum' => 'Angebotsdatum',
                'gueltig_bis' => 'Gültig bis',
            ] + $event + ['anmerkung' => 'Anmerkung'] + $customer + $tax,
            PdfDocumentType::OrderConfirmation => [
                'nummer' => 'Auftragsbestätigungsnummer',
                'datum' => 'Datum',
            ] + $event + ['anmerkung' => 'Anmerkung'] + $customer + $tax,
            PdfDocumentType::Dunning => [
                'nummer' => 'Mahnungsnummer',
                'datum' => 'Mahnungsdatum',
                'mahnstufe' => 'Mahnstufe',
                'rechnungsnummer' => 'Rechnungsnummer',
                'rechnungsdatum' => 'Rechnungsdatum',
                'faellig_am' => 'Fälligkeit der Rechnung',
            ] + $customer + $tax,
            PdfDocumentType::PackingList => [
                'veranstaltung' => 'Name der Veranstaltung',
            ] + $customer + $event,
            PdfDocumentType::PriceList => [],
        };
    }

    /**
     * Templates that reproduce the automatic block, used to prefill the form.
     *
     * @return list<string>
     */
    public static function defaultLinesFor(PdfDocumentType $type): array
    {
        return match ($type) {
            PdfDocumentType::Invoice => ['Rechnungsnummer: {nummer}', 'Rechnungsdatum: {datum}', 'Fällig am: {faellig_am}', 'Ort: {veranstaltungsort}', 'Leistungszeitraum: {zeitraum}', 'Ihre Referenz: {referenz}', 'Anmerkung: {anmerkung}'],
            PdfDocumentType::Offer => ['Angebotsnummer: {nummer}', 'Datum: {datum}', 'Gültig bis: {gueltig_bis}', 'Ort: {veranstaltungsort}', 'Zeitraum: {zeitraum}', 'Anmerkung: {anmerkung}'],
            PdfDocumentType::OrderConfirmation => ['Auftragsbestätigungsnummer: {nummer}', 'Datum: {datum}', 'Ort: {veranstaltungsort}', 'Zeitraum: {zeitraum}', 'Anmerkung: {anmerkung}'],
            PdfDocumentType::Dunning => ['Mahnungsnummer: {nummer}', 'Datum: {datum}', 'Rechnungsnummer: {rechnungsnummer}', 'Rechnungsdatum: {rechnungsdatum}', 'Fällig war am: {faellig_am}'],
            PdfDocumentType::PackingList => ['Veranstaltung: {veranstaltung}', 'Kunde: {kunde}', 'Ort: {veranstaltungsort}', 'Zeitraum: {zeitraum}'],
            PdfDocumentType::PriceList => [],
        };
    }

    /**
     * Resolves line templates: placeholders are replaced, a line whose
     * placeholders are all empty is dropped, unknown placeholders stay as
     * typed.
     *
     * @param list<string> $templates
     * @param array<string, string|null> $values placeholder => value
     * @param array<string, string> $known placeholder => description
     * @return list<string>
     */
    public static function resolve(array $templates, array $values, array $known): array
    {
        $lines = [];
        foreach ($templates as $template) {
            $placeholders = 0;
            $filled = 0;
            $line = preg_replace_callback('/\{([a-z_]+)\}/', static function (array $m) use ($values, $known, &$placeholders, &$filled): string {
                if (!array_key_exists($m[1], $known)) {
                    return $m[0];
                }
                $placeholders++;
                $value = trim((string) ($values[$m[1]] ?? ''));
                if ($value !== '') {
                    $filled++;
                }

                return $value;
            }, $template) ?? $template;
            if ($placeholders > 0 && $filled === 0) {
                continue;
            }
            $line = trim(preg_replace('/[ \t]+/u', ' ', $line) ?? $line);
            if ($line !== '') {
                $lines[] = $line;
            }
        }

        return $lines;
    }

    /**
     * Splits "Bezeichnung: Wert" at the first colon followed by a space
     * (so times like "10:00" stay intact); a line without one has no label.
     *
     * @return array{0: string|null, 1: string}
     */
    public static function splitLabel(string $line): array
    {
        $pos = mb_strpos($line, ': ');
        if ($pos === false) {
            return [null, $line];
        }

        return [mb_substr($line, 0, $pos + 1), trim(mb_substr($line, $pos + 2))];
    }
}
