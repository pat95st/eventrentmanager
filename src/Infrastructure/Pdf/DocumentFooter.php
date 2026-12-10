<?php

declare(strict_types=1);

namespace App\Infrastructure\Pdf;

use App\Domain\Settings\BankAccount;
use App\Domain\Settings\BankAccountRepositoryInterface;
use App\Domain\Settings\CompanySettingsRepositoryInterface;
use App\Domain\Settings\DocumentFooterSettings;
use App\Domain\Settings\DocumentFooterSettingsRepositoryInterface;
use App\Domain\Settings\InvoiceSettingsRepositoryInterface;

/**
 * Footer on every page of offer, order confirmation, invoice, invoice
 * correction and dunning notice, e.g.:
 *
 *   Firmenname   | Tel.: …  | Steuernummer: … | Bankverbindung:
 *   Straße       | Mail: …  | USt-IdNr.: …    | IBAN
 *   PLZ Ort      | Web: …   |                 | Bank
 *
 * The columns come from Einstellungen › Fußzeile (DocumentFooterSettings):
 * either the automatic default (DocumentFooterSettings::DEFAULT_COLUMNS) or
 * the user's own column templates. Placeholders are filled from
 * Einstellungen › Firma, Steuern & Firmendaten and the bank account of the
 * document (default account otherwise). A line whose placeholders are all
 * empty is left out, as is a column that ends up empty.
 *
 * Column widths follow the content: a column with longer lines gets more
 * room, so lines are only shortened with "…" when the whole footer does not
 * fit the page width. Drawn after all pages were created so that follow-up
 * pages carry the footer too.
 */
final class DocumentFooter
{
    /** Oberkante der Fußzeile (pt vom unteren Seitenrand) — Inhalt muss darüber enden. */
    public const TOP_Y = 78.0;

    private const MARGIN = 40.0;
    private const FONT_SIZE = 7.5;
    private const LINE_HEIGHT = 10.0;
    private const COLUMN_PADDING = 8.0;

    public function __construct(
        private readonly CompanySettingsRepositoryInterface $companySettings,
        private readonly InvoiceSettingsRepositoryInterface $invoiceSettings,
        private readonly BankAccountRepositoryInterface $bankAccounts,
        private readonly ?DocumentFooterSettingsRepositoryInterface $footerSettings = null,
    ) {
    }

    /**
     * @param BankAccount|null $bankAccount bereits aufgelöste Bankverbindung des Dokuments
     * @param string|null $bankAccountId alternativ die ID (z. B. Rechnung einer Mahnung)
     */
    public function drawOnAllPages(SimplePdfWriter $writer, ?BankAccount $bankAccount = null, ?string $bankAccountId = null): void
    {
        $previousFontRole = $writer->setFontRole(SimplePdfWriter::ROLE_FOOTER);
        try {
            $settings = $this->footerSettings?->get() ?? new DocumentFooterSettings();
            $values = $this->placeholderValues($bankAccount ?? ($bankAccountId !== null ? $this->bankAccounts->findById($bankAccountId) : null));
            self::draw($writer, self::columnLines($settings, $values));
        } finally {
            $writer->setFontRole($previousFontRole);
        }
    }

    /**
     * Draws the given columns on every page of the writer (font role must already be set).
     *
     * @param list<list<string>> $columns
     */
    public static function draw(SimplePdfWriter $writer, array $columns): void
    {
        if ($columns === []) {
            return;
        }

        $pageWidth = $writer->pageWidth();
        $contentWidth = $pageWidth - 2 * self::MARGIN;
        $natural = array_map(
            static fn (array $lines) => max(array_map(static fn (string $line) => $writer->textWidth($line, self::FONT_SIZE), $lines)) + self::COLUMN_PADDING,
            $columns,
        );
        $widths = self::columnWidths($natural, $contentWidth);

        for ($page = 0; $page < $writer->pageCount(); $page++) {
            $writer->selectPage($page);
            $writer->line(self::MARGIN, self::TOP_Y, $pageWidth - self::MARGIN, self::TOP_Y, 0.5, '0.45 0.45 0.45');
            $x = self::MARGIN;
            foreach ($columns as $index => $lines) {
                $y = self::TOP_Y - 12;
                foreach ($lines as $line) {
                    $writer->text($x + 4, $y, self::fit($writer, $line, $widths[$index] - self::COLUMN_PADDING), self::FONT_SIZE, color: '0.25 0.25 0.25');
                    $y -= self::LINE_HEIGHT;
                }
                $x += $widths[$index];
            }
        }
    }

    /**
     * Resolves the column templates into the lines to print.
     *
     * @param array<string, string|null> $values placeholder => value
     * @return list<list<string>>
     */
    public static function columnLines(DocumentFooterSettings $settings, array $values): array
    {
        $templates = $settings->custom ? $settings->columns : DocumentFooterSettings::DEFAULT_COLUMNS;
        $columns = [];
        foreach (array_slice($templates, 0, DocumentFooterSettings::MAX_COLUMNS) as $template) {
            $lines = [];
            $hadPlaceholder = false;
            $hadValue = false;
            foreach (preg_split('/\R/u', $template) ?: [] as $rawLine) {
                $placeholders = 0;
                $filled = 0;
                $line = preg_replace_callback('/\{([a-z_]+)\}/', static function (array $m) use ($values, &$placeholders, &$filled): string {
                    if (!array_key_exists($m[1], DocumentFooterSettings::PLACEHOLDERS)) {
                        return $m[0]; // unknown placeholder: print as typed
                    }
                    $placeholders++;
                    $value = trim((string) ($values[$m[1]] ?? ''));
                    if ($value !== '') {
                        $filled++;
                    }

                    return $value;
                }, $rawLine) ?? $rawLine;

                $hadPlaceholder = $hadPlaceholder || $placeholders > 0;
                $hadValue = $hadValue || $filled > 0;
                if ($placeholders > 0 && $filled === 0) {
                    continue; // e.g. "Tel.: {telefon}" without a phone number
                }
                $line = trim(preg_replace('/[ \t]+/u', ' ', $line) ?? $line);
                if ($line !== '') {
                    $lines[] = $line;
                }
            }
            // A column with placeholders but no data at all (e.g. no bank
            // account) disappears completely, including fixed labels.
            if ($lines === [] || ($hadPlaceholder && !$hadValue)) {
                continue;
            }
            $columns[] = array_slice($lines, 0, DocumentFooterSettings::MAX_LINES);
        }

        return $columns;
    }

    /**
     * Distributes the available width over the columns: equal widths if
     * every column fits that way, otherwise each column gets its natural
     * width plus an equal share of the remaining space; if the footer is
     * wider than the page, the widths are scaled down proportionally.
     *
     * @param list<float> $natural needed width per column (incl. padding)
     * @return list<float>
     */
    public static function columnWidths(array $natural, float $available): array
    {
        $count = count($natural);
        if ($count === 0) {
            return [];
        }
        $equal = $available / $count;
        if (max($natural) <= $equal) {
            return array_fill(0, $count, $equal);
        }
        $total = array_sum($natural);
        if ($total <= $available) {
            $extra = ($available - $total) / $count;

            return array_map(static fn (float $w) => $w + $extra, $natural);
        }

        return array_map(static fn (float $w) => $w * $available / $total, $natural);
    }

    /**
     * Current values of the placeholders (bank data of the given account,
     * otherwise of the default account); also used for the live preview on
     * the settings page.
     *
     * @return array<string, string|null>
     */
    public function placeholderValues(?BankAccount $bankAccount = null): array
    {
        $company = $this->companySettings->get();
        $invoiceSettings = $this->invoiceSettings->get();

        $companyName = $company->name;
        $legalForm = trim((string) $invoiceSettings->legalForm);
        $fullName = $companyName;
        if ($fullName !== null && $legalForm !== '' && mb_stripos($fullName, $legalForm) === false) {
            $fullName .= ' ' . $legalForm; // Rechtsform anhängen, falls nicht schon im Namen
        }

        $bankAccount ??= $this->bankAccounts->findDefault();
        if ($bankAccount !== null) {
            $bank = [
                'kontoinhaber' => $bankAccount->accountHolder,
                'iban' => $bankAccount->formattedIban(),
                'bic' => $bankAccount->bic,
                'bank' => $bankAccount->bankName,
            ];
        } else {
            // Fallback: alte Bankfelder der Rechnungseinstellungen.
            $bank = [
                'kontoinhaber' => null,
                'iban' => $invoiceSettings->iban,
                'bic' => $invoiceSettings->bic,
                'bank' => $invoiceSettings->bankName,
            ];
        }

        return [
            'firma' => $fullName,
            'firmenname' => $companyName,
            'rechtsform' => $invoiceSettings->legalForm,
            'strasse' => $company->street,
            'plz' => $company->postalCode,
            'ort' => $company->city,
            'land' => $company->country,
            'telefon' => $company->phone,
            'email' => $company->email,
            'web' => $company->website,
            'geschaeftsfuehrung' => $invoiceSettings->managingDirectors,
            'handelsregister' => $invoiceSettings->registerLine(),
            'registergericht' => $invoiceSettings->registerCourt,
            'registernummer' => $invoiceSettings->registerNumber,
            'steuernummer' => $invoiceSettings->taxNumber,
            'ust_id' => $invoiceSettings->vatId,
        ] + $bank;
    }

    /** Kürzt eine Zeile mit "…", falls sie breiter als die Spalte ist. */
    private static function fit(SimplePdfWriter $writer, string $text, float $maxWidth): string
    {
        if ($writer->textWidth($text, self::FONT_SIZE) <= $maxWidth) {
            return $text;
        }
        while (mb_strlen($text) > 1 && $writer->textWidth($text . '…', self::FONT_SIZE) > $maxWidth) {
            $text = mb_substr($text, 0, -1);
        }

        return $text . '…';
    }
}
