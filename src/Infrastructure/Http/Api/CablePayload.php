<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Api;

use App\Application\Cable\CableInput;
use App\Application\Cable\Query\ArticleCableDetail;
use App\Domain\Cable\CableType;
use App\Domain\Cable\ConnectorType;
use App\Domain\Exception\ValidationException;

/**
 * Maps the "cable" object of the article API (schema CableInput in
 * docs/openapi/components/common.yaml) to the CableInput of the web form and
 * back, so the API uses the same validation (CableBuilder) as the web UI.
 *
 * Cable types and connectors may be given by id or by name
 * (case-insensitive); GET /api/v1/cable-types lists them.
 */
final class CablePayload
{
    use PayloadValues;

    public const FIELD = 'cable';

    /** CableBuilder error keys => fields of the payload. */
    private const ERRORS = [
        'cable_type_id' => 'cable_type_id',
        'cable_length' => 'length',
        'cable_connector_a' => 'connector_a_id',
        'cable_connector_b' => 'connector_b_id',
        'multicore_sends' => 'multicore_sends',
        'multicore_returns' => 'multicore_returns',
    ];

    /**
     * @param CableType[] $types
     * @param ConnectorType[] $connectors
     * @throws ValidationException on a malformed payload
     */
    public static function toInput(mixed $raw, array $types, array $connectors): CableInput
    {
        $raw = self::object($raw);

        return new CableInput(
            self::resolve(self::str($raw['cable_type_id'] ?? $raw['cable_type'] ?? null), $types),
            self::str($raw['length'] ?? null),
            self::resolve(self::str($raw['connector_a_id'] ?? $raw['connector_a'] ?? null), $connectors),
            self::resolve(self::str($raw['connector_b_id'] ?? $raw['connector_b'] ?? null), $connectors),
            multicoreSends: self::str($raw['multicore_sends'] ?? null),
            multicoreReturns: self::str($raw['multicore_returns'] ?? null),
            multicoreOnDrum: self::flag($raw['multicore_on_drum'] ?? false),
            multicoreHasHarting: self::flag($raw['multicore_has_harting'] ?? false),
        );
    }

    /**
     * @param array<string, string> $errors
     * @return array<string, string>
     */
    public static function apiErrors(array $errors): array
    {
        return self::mapErrors($errors, self::ERRORS);
    }

    /** @return array<string, mixed> representation in the article detail, same shape as the input */
    public static function toArray(ArticleCableDetail $detail): array
    {
        $cable = $detail->cable;
        $data = [
            'cable_type_id' => $cable->cableTypeId,
            'cable_type' => $detail->type?->name,
            'length' => (float) $cable->lengthM,
            'connector_a_id' => $cable->connectorAId,
            'connector_a' => $detail->connectorA?->name,
            'connector_b_id' => $cable->connectorBId,
            'connector_b' => $detail->connectorB?->name,
        ];
        if ($cable->multicore !== null) {
            $data += [
                'multicore_sends' => $cable->multicore->sends,
                'multicore_returns' => $cable->multicore->returns,
                'multicore_on_drum' => $cable->multicore->onDrum,
                'multicore_has_harting' => $cable->multicore->hasHarting,
            ];
        }

        return $data;
    }

    /**
     * Entry of GET /api/v1/cable-types: the type with its allowed connectors.
     *
     * @param array<string, ConnectorType> $connectorsById
     * @return array<string, mixed>
     */
    public static function typeToArray(CableType $type, array $connectorsById): array
    {
        $connectors = [];
        foreach ($type->connectorIds as $id) {
            if (isset($connectorsById[$id])) {
                $connectors[] = ['id' => $id, 'name' => $connectorsById[$id]->name];
            }
        }

        return [
            'id' => $type->id,
            'name' => $type->name,
            'description' => $type->description,
            'is_analog_multicore' => $type->isAnalogMulticore,
            'requires_inspection' => $type->requiresInspection(),
            'connectors' => $connectors,
        ];
    }
}
