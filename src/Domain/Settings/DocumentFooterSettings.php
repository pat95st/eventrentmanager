<?php

declare(strict_types=1);

namespace App\Domain\Settings;

/**
 * Configurable footer of the documents (offer, order confirmation, invoice,
 * invoice correction, dunning notice), Settings › PDF-Layout (migration 196).
 *
 * When $custom is false, App\Infrastructure\Pdf\DocumentFooter builds the
 * footer automatically from the company/tax/bank data (DEFAULT_COLUMNS).
 * Otherwise each entry of $columns is the template of one column: one line
 * per text line, placeholders like {telefon} are replaced (see PLACEHOLDERS).
 * Empty columns are left out.
 */
final class DocumentFooterSettings
{
    public const MAX_COLUMNS = 4;
    public const MAX_LINES = 5;

    /**
     * Placeholder => description shown on the settings page.
     */
    public const PLACEHOLDERS = [
        'firma' => 'Firmenname inkl. Rechtsform',
        'firmenname' => 'Firmenname ohne Rechtsform',
        'rechtsform' => 'Rechtsform',
        'strasse' => 'Straße',
        'plz' => 'PLZ',
        'ort' => 'Ort',
        'land' => 'Land',
        'telefon' => 'Telefon',
        'email' => 'E-Mail',
        'web' => 'Website',
        'geschaeftsfuehrung' => 'Geschäftsführung / Inhaber',
        'handelsregister' => 'Registergericht und -nummer',
        'registergericht' => 'Registergericht',
        'registernummer' => 'Registernummer',
        'steuernummer' => 'Steuernummer',
        'ust_id' => 'USt-IdNr.',
        'kontoinhaber' => 'Kontoinhaber der Bankverbindung',
        'iban' => 'IBAN',
        'bic' => 'BIC',
        'bank' => 'Name der Bank',
    ];

    /** Template that reproduces the automatic footer, used to prefill the form. */
    public const DEFAULT_COLUMNS = [
        "{firma}\n{strasse}\n{plz} {ort}",
        "Tel.: {telefon}\nMail: {email}\nWeb: {web}",
        "GF: {geschaeftsfuehrung}\n{handelsregister}\nSteuernummer: {steuernummer}\nUSt-IdNr.: {ust_id}",
        "Bankverbindung:\nInhaber: {kontoinhaber}\n{iban}\n{bank}\nBIC {bic}",
    ];

    /**
     * @param list<string> $columns
     */
    public function __construct(
        public bool $custom = false,
        public array $columns = [],
    ) {
    }

    /** @return list<string> exactly MAX_COLUMNS templates (stored ones, padded with empty strings) */
    public function columnsForForm(): array
    {
        $columns = $this->custom || $this->columns !== [] ? $this->columns : self::DEFAULT_COLUMNS;

        return array_values(array_pad(array_slice($columns, 0, self::MAX_COLUMNS), self::MAX_COLUMNS, ''));
    }
}
