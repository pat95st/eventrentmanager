<?php

declare(strict_types=1);

namespace App\Domain\Damage;

/** Settings › Schäden (see migration 192). */
final class DamageSettings
{
    public const DEFAULT_NOT_TAXABLE_NOTE = 'Schadenersatz – nicht umsatzsteuerbar, daher ohne Umsatzsteuer.';

    public function __construct(
        // false = damage invoices are issued without VAT
        public bool $invoiceTaxable = false,
        public ?string $notTaxableNote = null,
        // default of "block unit" when reporting a damage of a unit
        public bool $blockUnitDefault = true,
        // default deadline in days for the late delivery of missing accessories (migration 209)
        public int $accessoryReturnDays = 14,
    ) {
    }

    public function notTaxableNoteText(): string
    {
        $note = trim((string) $this->notTaxableNote);

        return $note !== '' ? $note : self::DEFAULT_NOT_TAXABLE_NOTE;
    }
}
