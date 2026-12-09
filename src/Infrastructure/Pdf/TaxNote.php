<?php

declare(strict_types=1);

namespace App\Infrastructure\Pdf;

use App\Domain\Settings\InvoiceSettings;
use App\Domain\Settings\InvoiceSettingsRepositoryInterface;

/**
 * Hinweistext zur Umsatzsteuerbefreiung für alle Dokumente (Migration 133):
 * eigener Text aus den Steuer-Einstellungen, sonst der Standardtext nach
 * § 19 UStG. Statisch (in bootstrap.php mit dem Repository verbunden), damit
 * auch PDF-Generatoren ohne InvoiceSettings-Parameter ihn verwenden können.
 */
final class TaxNote
{
    private static ?InvoiceSettingsRepositoryInterface $repository = null;
    private static ?string $cached = null;
    private static ?\App\Domain\Damage\DamageSettingsRepositoryInterface $damageSettings = null;

    public static function useRepository(InvoiceSettingsRepositoryInterface $repository): void
    {
        self::$repository = $repository;
        self::$cached = null;
    }

    /** Settings › Schäden (migration 192): note on invoices without VAT. */
    public static function useDamageSettings(\App\Domain\Damage\DamageSettingsRepositoryInterface $repository): void
    {
        self::$damageSettings = $repository;
    }

    /** Note on invoices without VAT although the company charges VAT (e.g. damage invoices). */
    public static function notTaxable(): string
    {
        try {
            return self::$damageSettings?->get()->notTaxableNoteText() ?? \App\Domain\Damage\DamageSettings::DEFAULT_NOT_TAXABLE_NOTE;
        } catch (\Throwable) {
            return \App\Domain\Damage\DamageSettings::DEFAULT_NOT_TAXABLE_NOTE;
        }
    }

    public static function smallBusiness(?InvoiceSettings $settings = null): string
    {
        if ($settings !== null) {
            return $settings->smallBusinessNoteText();
        }
        if (self::$cached === null) {
            try {
                self::$cached = self::$repository?->get()->smallBusinessNoteText() ?? InvoiceSettings::DEFAULT_SMALL_BUSINESS_NOTE;
            } catch (\Throwable) {
                self::$cached = InvoiceSettings::DEFAULT_SMALL_BUSINESS_NOTE;
            }
        }

        return self::$cached;
    }
}
