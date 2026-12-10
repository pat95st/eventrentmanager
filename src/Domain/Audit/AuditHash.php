<?php

declare(strict_types=1);

namespace App\Domain\Audit;

/**
 * Hash chain of the audit log (migration 195).
 *
 *   payload_hash = sha256(changes "\x1f" refs "\x1f" context), over the JSON
 *                  strings exactly as stored (NULL as empty string)
 *   hash         = sha256(JSON list of prev_hash, id, occurred_at,
 *                  entity_type, entity_id, entity_label, action, user_id,
 *                  user_name, impersonator_user_id, impersonator_name,
 *                  channel, channel_detail, correlation_id, payload_hash)
 *
 * The payload is hashed separately so a later redaction (data protection)
 * can replace it without breaking the chain: the stored payload_hash still
 * links the row, only the payload itself can no longer be checked.
 */
final class AuditHash
{
    public const GENESIS = '0000000000000000000000000000000000000000000000000000000000000000';

    public static function payload(string $changes, ?string $refs, ?string $context): string
    {
        return hash('sha256', $changes . "\x1f" . ($refs ?? '') . "\x1f" . ($context ?? ''));
    }

    /** @param array<string, mixed> $row raw audit_log row (column => value) */
    public static function row(string $prevHash, array $row, string $payloadHash): string
    {
        $fields = [
            $prevHash,
            (string) $row['id'],
            (string) $row['occurred_at'],
            (string) $row['entity_type'],
            self::nullable($row['entity_id'] ?? null),
            self::nullable($row['entity_label'] ?? null),
            (string) $row['action'],
            self::nullable($row['user_id'] ?? null),
            self::nullable($row['user_name'] ?? null),
            self::nullable($row['impersonator_user_id'] ?? null),
            self::nullable($row['impersonator_name'] ?? null),
            (string) $row['channel'],
            self::nullable($row['channel_detail'] ?? null),
            (string) $row['correlation_id'],
            $payloadHash,
        ];

        return hash('sha256', json_encode($fields, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    }

    private static function nullable(mixed $value): ?string
    {
        return $value === null ? null : (string) $value;
    }
}
