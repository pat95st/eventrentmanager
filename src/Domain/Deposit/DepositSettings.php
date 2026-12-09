<?php

declare(strict_types=1);

namespace App\Domain\Deposit;

use App\Domain\Customer\CustomerType;

/** Settings › Kautionen & Schäden, deposit part (singleton, migration 194). */
final class DepositSettings
{
    public const DEFAULT_DOCUMENT_NOTE = 'Kaution: Bei der Ausgabe ist eine Kaution von {betrag} zu hinterlegen. Sie wird nach der Rückgabe erstattet oder mit Schäden verrechnet.';
    public const DEFAULT_REFUND_HINT = 'Bitte den Betrag an den Kunden auszahlen bzw. überweisen und erst danach als erstattet erfassen.';

    public function __construct(
        public bool $enabled = true,
        public DepositIssuePolicy $issuePolicy = DepositIssuePolicy::Warn,
        public DepositTypeRule $privateRule = new DepositTypeRule(true),
        public DepositTypeRule $businessRule = new DepositTypeRule(false),
        public ?string $documentNote = null,
        public ?string $refundHint = null,
    ) {
    }

    public function ruleFor(CustomerType $type): DepositTypeRule
    {
        return $type === CustomerType::Geschaeftlich ? $this->businessRule : $this->privateRule;
    }

    public function documentNoteText(int $cents): string
    {
        $note = trim((string) $this->documentNote);

        return str_replace('{betrag}', Money::format($cents), $note !== '' ? $note : self::DEFAULT_DOCUMENT_NOTE);
    }

    public function refundHintText(): string
    {
        $hint = trim((string) $this->refundHint);

        return $hint !== '' ? $hint : self::DEFAULT_REFUND_HINT;
    }
}
