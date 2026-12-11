<?php

declare(strict_types=1);

namespace App\Domain\Settings;

/**
 * Admin-bearbeitbarer Einleitungs-/Schlusstext im eigentlichen Rechnungs-PDF
 * (siehe App\Infrastructure\Pdf\InvoicePdfGenerator), Singleton-Zeile analog
 * zu OfferPdfSettings — bewusst als eigene, identisch aufgebaute Klasse
 * gehalten statt Wiederverwendung von OfferPdfSettings, damit Angebots- und
 * Rechnungsvorlage unabhängig voneinander gepflegt werden können. Beide
 * Felder sind ein bereits bereinigtes HTML-Fragment, siehe
 * OfferPdfSettings-Klassendoc für die Begründung (Migration 064, weg von
 * Markdown). NICHT zu verwechseln mit der "Rechnung per E-Mail"-Vorlage
 * (siehe EmailTemplateKey::InvoicePdf), die den Text der E-Mail selbst
 * steuert.
 */
final class InvoicePdfSettings
{
    /** Remittance text of the payment QR code when none is configured. */
    public const DEFAULT_PAYMENT_QR_PURPOSE = 'Rechnung {nummer}';
    public const MAX_PAYMENT_QR_PURPOSE_LENGTH = 140;

    public function __construct(
        public ?string $introHtml,
        public ?string $closingHtml,
        // Migration 207: EPC QR code ("GiroCode") for banking apps on the invoice
        public bool $paymentQrEnabled = true,
        // Remittance text template with placeholders, null = DEFAULT_PAYMENT_QR_PURPOSE
        public ?string $paymentQrPurpose = null,
    ) {
    }

    public function paymentQrPurposeTemplate(): string
    {
        $template = trim((string) $this->paymentQrPurpose);

        return $template !== '' ? $template : self::DEFAULT_PAYMENT_QR_PURPOSE;
    }

    /**
     * Placeholder => description for the settings page.
     *
     * @return array<string, string>
     */
    public static function paymentQrPlaceholders(): array
    {
        return [
            'nummer' => 'Rechnungsnummer',
            'datum' => 'Rechnungsdatum',
            'faellig_am' => 'Fälligkeitsdatum',
            'kundennummer' => 'Kundennummer',
            'kunde' => 'Kundenname',
            'referenz' => 'Ihre Referenz (Bestellnummer des Kunden)',
        ];
    }

    /**
     * Resolves the remittance text template: known placeholders are
     * replaced (empty values leave nothing behind), unknown ones stay as
     * typed, whitespace is collapsed.
     *
     * @param array<string, string|null> $values placeholder => value
     */
    public function resolvePaymentQrPurpose(array $values): string
    {
        $known = self::paymentQrPlaceholders();
        $text = preg_replace_callback('/\{([a-z_]+)\}/', static function (array $m) use ($values, $known): string {
            if (!array_key_exists($m[1], $known)) {
                return $m[0];
            }

            return trim((string) ($values[$m[1]] ?? ''));
        }, $this->paymentQrPurposeTemplate()) ?? '';

        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }
}
