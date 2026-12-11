<?php

declare(strict_types=1);

namespace App\Domain\Invoice;

use InvalidArgumentException;

/**
 * Payload of an EPC QR code ("GiroCode", EPC069-12, version 002) for a SEPA
 * credit transfer: banking apps read recipient, IBAN, amount and remittance
 * text from it. Printed on invoice PDFs (migration 207).
 */
final class EpcPaymentQr
{
    public const MAX_NAME_LENGTH = 70;
    public const MAX_REMITTANCE_LENGTH = 140;
    public const MAX_PAYLOAD_BYTES = 331;
    public const MAX_AMOUNT = 999999999.99;

    public function __construct(
        public readonly string $name,
        public readonly string $iban,
        public readonly ?string $bic,
        public readonly float $amount,
        public readonly string $remittanceText,
    ) {
    }

    /**
     * Builds the code from raw values: IBAN/BIC are normalized (upper case,
     * no spaces), name and remittance text are cut to their maximum length.
     * Returns null when no valid transfer can be described (no name, no
     * IBAN, amount not positive).
     */
    public static function create(?string $name, ?string $iban, ?string $bic, float $amount, ?string $remittanceText): ?self
    {
        $name = self::clean($name ?? '', self::MAX_NAME_LENGTH);
        $iban = strtoupper((string) preg_replace('/\s+/', '', $iban ?? ''));
        $bic = strtoupper((string) preg_replace('/\s+/', '', $bic ?? ''));
        $amount = round($amount, 2);

        if ($name === '' || !preg_match('/^[A-Z]{2}[0-9]{2}[A-Z0-9]{11,30}$/', $iban) || $amount < 0.01 || $amount > self::MAX_AMOUNT) {
            return null;
        }
        if (!preg_match('/^[A-Z0-9]{8}([A-Z0-9]{3})?$/', $bic)) {
            $bic = '';
        }

        return new self($name, $iban, $bic !== '' ? $bic : null, $amount, self::clean($remittanceText ?? '', self::MAX_REMITTANCE_LENGTH));
    }

    /** Text to encode in the QR code (UTF-8, lines separated by LF). */
    public function payload(): string
    {
        $lines = [
            'BCD',
            '002',
            '1', // UTF-8
            'SCT',
            $this->bic ?? '',
            $this->name,
            $this->iban,
            'EUR' . number_format($this->amount, 2, '.', ''),
            '', // purpose code
            '', // structured creditor reference
            $this->remittanceText,
        ];
        while ($lines !== [] && end($lines) === '') {
            array_pop($lines);
        }
        $payload = implode("\n", $lines);
        if (strlen($payload) > self::MAX_PAYLOAD_BYTES) {
            throw new InvalidArgumentException('EPC QR payload is too long.');
        }

        return $payload;
    }

    /** IBAN in groups of four for display. */
    public function formattedIban(): string
    {
        return trim(chunk_split($this->iban, 4, ' '));
    }

    private static function clean(string $text, int $maxLength): string
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));

        return mb_substr($text, 0, $maxLength);
    }
}
