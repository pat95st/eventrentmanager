<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Api;

use App\Domain\Exception\ValidationException;

/**
 * Helpers for the payload mappers of the article API (CablePayload,
 * DigitalStageboxPayload, PowerDistributorPayload, MixingConsolePayload):
 * convert JSON values to the raw strings of the web form inputs. Errors are
 * reported under the using class' FIELD constant.
 */
trait PayloadValues
{
    /**
     * @return array<array-key, mixed>
     * @throws ValidationException
     */
    private static function object(mixed $raw): array
    {
        if (!is_array($raw) || ($raw !== [] && array_is_list($raw))) {
            throw new ValidationException([self::FIELD => 'Objekt erwartet.']);
        }

        return $raw;
    }

    /**
     * @param array<array-key, mixed> $raw
     * @return list<array<string, mixed>>
     */
    private static function rows(array $raw, string $field): array
    {
        $rows = $raw[$field] ?? [];
        if (!is_array($rows) || !array_is_list($rows)) {
            throw new ValidationException([self::FIELD . '.' . $field => 'Liste erwartet.']);
        }
        foreach ($rows as $row) {
            if (!is_array($row)) {
                throw new ValidationException([self::FIELD . '.' . $field => 'Liste von Objekten erwartet.']);
            }
        }

        /** @var list<array<string, mixed>> $rows */
        return $rows;
    }

    private static function str(mixed $value): ?string
    {
        return match (true) {
            $value === null => null,
            is_bool($value) => $value ? '1' : '0',
            is_scalar($value) => trim((string) $value),
            default => throw new ValidationException([self::FIELD => 'Text oder Zahl erwartet.']),
        };
    }

    private static function flag(mixed $value): bool
    {
        return in_array($value, [true, 1, '1', 'true', 'on', 'yes'], true);
    }

    /**
     * Id of the entry whose id or name (case-insensitive) is $value; the
     * value itself if none matches, so the builder reports it.
     *
     * @param list<object{id: string, name: string}>|array<string, object{id: string, name: string}> $entries
     */
    private static function resolve(?string $value, array $entries): ?string
    {
        if ($value === null || $value === '') {
            return $value;
        }
        foreach ($entries as $entry) {
            if ($entry->id === $value) {
                return $entry->id;
            }
        }
        foreach ($entries as $entry) {
            if (mb_strtolower($entry->name) === mb_strtolower($value)) {
                return $entry->id;
            }
        }

        return $value;
    }

    /**
     * Builder error keys as API fields ("prefix_field" → "<FIELD>.<mapped>").
     *
     * @param array<string, string> $errors
     * @param array<string, string> $map builder key => field inside the object
     * @return array<string, string>
     */
    private static function mapErrors(array $errors, array $map): array
    {
        $result = [];
        foreach ($errors as $key => $message) {
            $result[isset($map[$key]) ? self::FIELD . '.' . $map[$key] : $key] = $message;
        }

        return $result;
    }
}
