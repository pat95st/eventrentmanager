<?php

declare(strict_types=1);

namespace App\Application\Audit;

/**
 * Keeps sensitive values out of the audit log (decision F13):
 *  - secrets (password hashes, TOTP secrets, token hashes, client secrets,
 *    mailbox/SMTP passwords, ...) are never stored, only the fact that they
 *    changed ("***");
 *  - IBANs are masked to country code and the last four characters, so a
 *    change of bank details stays visible without storing the number.
 * Applied after the diff, so a change is still detected.
 */
final class AuditSanitizer
{
    public const SECRET_PLACEHOLDER = '***';

    /** Field name fragments that mark a secret (matched against the last segment of the field name). */
    private const SECRET_FRAGMENTS = ['password', 'passwort', 'secret', 'token_hash', 'api_key', 'apikey', 'private_key', 'credential', 'passphrase', 'pin_hash', 'bot_token', 'access_token', 'refresh_token', 'webauthn', 'public_key_cose'];

    /**
     * @param array<string, array{0: mixed, 1: mixed}> $changes
     * @return array<string, array{0: mixed, 1: mixed}>
     */
    public static function changes(array $changes): array
    {
        $sanitized = [];
        foreach ($changes as $field => [$old, $new]) {
            $sanitized[$field] = [self::value((string) $field, $old), self::value((string) $field, $new)];
        }

        return $sanitized;
    }

    /**
     * @param array<string, mixed> $values
     * @return array<string, mixed>
     */
    public static function values(array $values): array
    {
        $sanitized = [];
        foreach ($values as $key => $value) {
            $sanitized[$key] = self::value((string) $key, $value);
        }

        return $sanitized;
    }

    public static function isSecret(string $field): bool
    {
        $name = strtolower(self::lastSegment($field));
        foreach (self::SECRET_FRAGMENTS as $fragment) {
            if (str_contains($name, $fragment)) {
                return true;
            }
        }

        return false;
    }

    public static function isIban(string $field): bool
    {
        return str_contains(strtolower(self::lastSegment($field)), 'iban');
    }

    /** "DE89 3704 0044 0532 0130 00" => "DE** **** **** **** **30 00" */
    public static function maskIban(string $iban): string
    {
        $compact = strtoupper((string) preg_replace('/\s+/', '', $iban));
        $length = strlen($compact);
        if ($length <= 6) {
            return str_repeat('*', $length);
        }
        $masked = substr($compact, 0, 2) . str_repeat('*', $length - 6) . substr($compact, -4);

        return trim(chunk_split($masked, 4, ' '));
    }

    private static function value(string $field, mixed $value): mixed
    {
        if (is_array($value)) {
            return self::values($value);
        }
        if ($value === null || $value === '') {
            return $value;
        }
        if (self::isSecret($field)) {
            return self::SECRET_PLACEHOLDER;
        }
        if (self::isIban($field) && is_string($value)) {
            return self::maskIban($value);
        }

        return $value;
    }

    private static function lastSegment(string $field): string
    {
        $pos = strrpos($field, '.');
        $name = $pos === false ? $field : substr($field, $pos + 1);

        return (string) preg_replace('/\[\d+\]$/', '', $name);
    }
}
