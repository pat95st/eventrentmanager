<?php

declare(strict_types=1);

namespace App\Domain\Audit;

/**
 * Blacks out personal data in stored audit entries (GDPR erasure of a
 * customer without documents that must be retained). Field names stay, every
 * value that is not empty is replaced by a placeholder. A redacted row keeps
 * its hashes; the chain check skips only its content hash (redacted_at).
 */
final class AuditRedaction
{
    public const PLACEHOLDER = '[geschwärzt]';

    /**
     * Replaces every non-empty leaf value.
     *
     * @param array<mixed> $values
     * @return array<mixed>
     */
    public static function all(array $values): array
    {
        foreach ($values as $key => $value) {
            $values[$key] = is_array($value) ? self::all($value) : ($value === null || $value === '' ? $value : self::PLACEHOLDER);
        }

        return $values;
    }

    /**
     * Replaces the names of the given referenced ids (refs column: id => name).
     *
     * @param array<string, string> $refs
     * @param list<string> $ids
     * @return array<string, string>
     */
    public static function refs(array $refs, array $ids): array
    {
        foreach ($ids as $id) {
            if (isset($refs[$id])) {
                $refs[$id] = self::PLACEHOLDER;
            }
        }

        return $refs;
    }
}
