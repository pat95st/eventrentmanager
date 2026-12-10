<?php

declare(strict_types=1);

namespace App\Application\Audit;

/**
 * Field-level differences between two snapshots (field => scalar value).
 * Lists of positions (invoice items etc.) are compared by their position:
 * "items[2].unit_price_per_day" => ["12.00", "10.00"]; an added or removed
 * position appears as "items[3]" => [null, {...}] or [{...}, null].
 */
final class AuditDiff
{
    /**
     * @param array<string, mixed>|null $before null = record did not exist
     * @param array<string, mixed>|null $after null = record was deleted
     * @param list<string> $ignore fields that are never recorded (e.g. updated_at)
     * @return array<string, array{0: mixed, 1: mixed}>
     */
    public static function fields(?array $before, ?array $after, array $ignore = []): array
    {
        $changes = [];
        $keys = array_values(array_unique(array_merge(array_keys($before ?? []), array_keys($after ?? []))));
        foreach ($keys as $field) {
            if (in_array($field, $ignore, true)) {
                continue;
            }
            $old = $before[$field] ?? null;
            $new = $after[$field] ?? null;
            if (!self::equal($old, $new)) {
                $changes[$field] = [$old, $new];
            }
        }

        return $changes;
    }

    /**
     * @param list<array<string, mixed>> $before
     * @param list<array<string, mixed>> $after
     * @return array<string, array{0: mixed, 1: mixed}>
     */
    public static function rows(string $prefix, array $before, array $after): array
    {
        $changes = [];
        $count = max(count($before), count($after));
        for ($i = 0; $i < $count; $i++) {
            $old = $before[$i] ?? null;
            $new = $after[$i] ?? null;
            $key = $prefix . '[' . ($i + 1) . ']';
            if ($old === null || $new === null) {
                $changes[$key] = [$old, $new];

                continue;
            }
            foreach (self::fields($old, $new) as $field => $pair) {
                $changes[$key . '.' . $field] = $pair;
            }
        }

        return $changes;
    }

    private static function equal(mixed $a, mixed $b): bool
    {
        if ($a === $b) {
            return true;
        }
        $na = self::decimal($a);
        $nb = self::decimal($b);

        // "12.50" and "12.5" or 3 and "3" (different code paths) are the same value;
        // leading zeros stay significant ("01234" is a postcode, not 1234).
        return $na !== null && $na === $nb;
    }

    private static function decimal(mixed $value): ?string
    {
        if (is_int($value)) {
            return (string) $value;
        }
        if (is_float($value)) {
            $value = rtrim(rtrim(number_format($value, 10, '.', ''), '0'), '.');
        }
        if (!is_string($value) || preg_match('/^-?\d+(\.\d+)?$/', $value) !== 1) {
            return null;
        }

        return str_contains($value, '.') ? rtrim(rtrim($value, '0'), '.') : $value;
    }
}
