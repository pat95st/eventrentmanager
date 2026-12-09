<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Api;

use App\Application\DigitalStagebox\DigitalStageboxInput;
use App\Application\DigitalStagebox\Query\ArticleDigitalStageboxDetail;
use App\Domain\DigitalStagebox\DigitalProtocol;
use App\Domain\Exception\ValidationException;

/**
 * Maps the "digital_stagebox" object of the article API (schema
 * DigitalStageboxInput in docs/openapi/components/common.yaml) to the
 * DigitalStageboxInput of the web form and back, so the API uses the same
 * validation (DigitalStageboxBuilder) as the web UI.
 *
 * The protocol may be given by id or by name (case-insensitive);
 * GET /api/v1/digital-protocols lists them.
 */
final class DigitalStageboxPayload
{
    use PayloadValues;

    public const FIELD = 'digital_stagebox';

    private const COUNTS = ['inputs_xlr', 'inputs_combo', 'outputs_analog', 'outputs_aes'];

    /**
     * @param DigitalProtocol[] $protocols
     * @throws ValidationException on a malformed payload
     */
    public static function toInput(mixed $raw, array $protocols): DigitalStageboxInput
    {
        $raw = self::object($raw);

        return new DigitalStageboxInput(
            self::resolve(self::str($raw['protocol_id'] ?? $raw['protocol'] ?? null), $protocols),
            self::str($raw['inputs_xlr'] ?? null),
            self::str($raw['inputs_combo'] ?? null),
            self::str($raw['outputs_analog'] ?? null),
            self::str($raw['outputs_aes'] ?? null),
        );
    }

    /**
     * Error keys of DigitalStageboxBuilder ("stagebox_inputs_xlr") as API
     * fields ("digital_stagebox.inputs_xlr").
     *
     * @param array<string, string> $errors
     * @return array<string, string>
     */
    public static function apiErrors(array $errors): array
    {
        $map = ['stagebox_protocol_id' => 'protocol_id'];
        foreach (self::COUNTS as $field) {
            $map['stagebox_' . $field] = $field;
        }

        return self::mapErrors($errors, $map);
    }

    /** @return array<string, mixed> representation in the article detail, same shape as the input */
    public static function toArray(ArticleDigitalStageboxDetail $detail): array
    {
        $stagebox = $detail->stagebox;

        return [
            'protocol_id' => $stagebox->protocolId,
            'protocol' => $detail->protocol?->name,
            'inputs_xlr' => $stagebox->inputsXlr,
            'inputs_combo' => $stagebox->inputsCombo,
            'outputs_analog' => $stagebox->outputsAnalog,
            'outputs_aes' => $stagebox->outputsAes,
        ];
    }

    /** @return array<string, mixed> entry of GET /api/v1/digital-protocols */
    public static function protocolToArray(DigitalProtocol $protocol): array
    {
        return ['id' => $protocol->id, 'name' => $protocol->name, 'is_ip_based' => $protocol->isIpBased];
    }
}
