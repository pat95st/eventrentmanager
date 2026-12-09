<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Api;

use App\Application\MixingConsole\MixingConsoleInput;
use App\Application\MixingConsole\Query\ArticleMixingConsoleDetail;
use App\Domain\DigitalStagebox\DigitalProtocol;
use App\Domain\Exception\ValidationException;
use App\Domain\MixingConsole\MixingConsoleChannel;
use App\Domain\MixingConsole\MixingConsoleExpansionCard;
use App\Domain\MixingConsole\MixingConsoleInterface;
use App\Domain\MixingConsole\MixingConsoleStagebox;

/**
 * Maps the "mixing_console" object of the article API (schema
 * MixingConsoleInput in docs/openapi/components/common.yaml) to the
 * MixingConsoleInput of the web form and back, so the API uses the same
 * validation (MixingConsoleBuilder) as the web UI.
 *
 * Protocols may be given by id or by name (case-insensitive), because API
 * clients have no endpoint to list the digital protocols.
 */
final class MixingConsolePayload
{
    public const FIELD = 'mixing_console';

    /** Count fields of the payload => MixingConsoleInput parameter. */
    private const COUNTS = [
        'mic_inputs' => 'micInputs',
        'stereo_inputs' => 'stereoInputs',
        'combo_inputs' => 'comboInputs',
        'aux_pre' => 'auxPre',
        'aux_post' => 'auxPost',
        'aux_switchable' => 'auxSwitchable',
        'subgroups' => 'subgroups',
        'local_inputs' => 'localInputs',
        'local_outputs' => 'localOutputs',
        'expansion_slots' => 'expansionSlots',
    ];

    /**
     * @param DigitalProtocol[] $protocols
     * @throws ValidationException on a malformed payload
     */
    public static function toInput(mixed $raw, array $protocols): MixingConsoleInput
    {
        if (!is_array($raw) || ($raw !== [] && array_is_list($raw))) {
            throw new ValidationException([self::FIELD => 'Objekt erwartet.']);
        }
        $protocolId = static function (string $value) use ($protocols): string {
            foreach ($protocols as $protocol) {
                if ($protocol->id === $value || mb_strtolower($protocol->name) === mb_strtolower($value)) {
                    return $protocol->id;
                }
            }

            return $value; // unknown: MixingConsoleBuilder reports it
        };

        $counts = [];
        foreach (self::COUNTS as $field => $param) {
            $counts[$param] = self::str($raw[$field] ?? null);
        }

        $interfaces = [];
        foreach (self::rows($raw, 'interfaces') as $row) {
            $interfaces[] = [
                'protocol_id' => $protocolId(self::str($row['protocol_id'] ?? $row['protocol'] ?? null) ?? ''),
                'quantity' => self::str($row['quantity'] ?? null) ?? '',
            ];
        }
        $channels = [];
        foreach (self::rows($raw, 'channels') as $row) {
            $channels[] = [
                'kind' => self::str($row['kind'] ?? null) ?? '',
                'quantity' => self::str($row['quantity'] ?? null) ?? '',
                'stereo' => self::flag($row['stereo'] ?? false) ? '1' : '',
                'label' => self::str($row['label'] ?? null) ?? '',
            ];
        }
        $cards = [];
        foreach (self::rows($raw, 'cards') as $row) {
            $protocol = self::str($row['protocol_id'] ?? $row['protocol'] ?? null) ?? '';
            $cards[] = [
                'name' => self::str($row['name'] ?? null) ?? '',
                'protocol_id' => $protocol !== '' ? $protocolId($protocol) : '',
                'inputs' => self::str($row['inputs'] ?? null) ?? '',
                'outputs' => self::str($row['outputs'] ?? null) ?? '',
                'notes' => self::str($row['notes'] ?? null) ?? '',
            ];
        }
        $stageboxes = [];
        foreach (self::rows($raw, 'stageboxes') as $row) {
            $id = self::str($row['article_id'] ?? null) ?? '';
            if ($id !== '') {
                $stageboxes[$id] = self::str($row['compatibility'] ?? null) ?? 'limited';
            }
        }

        return new MixingConsoleInput(
            self::str($raw['type'] ?? null),
            micInputs: $counts['micInputs'],
            stereoInputs: $counts['stereoInputs'],
            comboInputs: $counts['comboInputs'],
            auxPre: $counts['auxPre'],
            auxPost: $counts['auxPost'],
            auxSwitchable: $counts['auxSwitchable'],
            subgroups: $counts['subgroups'],
            hasMonoMaster: self::flag($raw['has_mono_master'] ?? false),
            localInputs: $counts['localInputs'],
            localOutputs: $counts['localOutputs'],
            expansionSlots: $counts['expansionSlots'],
            expansionSlotType: self::str($raw['expansion_slot_type'] ?? null),
            interfaces: $interfaces,
            channels: $channels,
            cards: $cards,
            stageboxes: $stageboxes,
        );
    }

    /**
     * Error keys of MixingConsoleBuilder ("mc_mic_inputs") as API fields
     * ("mixing_console.mic_inputs").
     *
     * @param array<string, string> $errors
     * @return array<string, string>
     */
    public static function apiErrors(array $errors): array
    {
        $result = [];
        foreach ($errors as $field => $message) {
            $result[str_starts_with($field, 'mc_') ? self::FIELD . '.' . substr($field, 3) : $field] = $message;
        }

        return $result;
    }

    /** @return array<string, mixed> representation in the article detail, same shape as the input */
    public static function toArray(ArticleMixingConsoleDetail $detail): array
    {
        $console = $detail->console;
        $data = ['type' => $console->type->value];
        if (!$console->isDigital()) {
            foreach (['mic_inputs', 'stereo_inputs', 'combo_inputs', 'aux_pre', 'aux_post', 'aux_switchable', 'subgroups'] as $field) {
                $data[$field] = $console->{self::COUNTS[$field]};
            }
            $data['has_mono_master'] = $console->hasMonoMaster;

            return $data;
        }

        $protocol = static fn (?string $id): ?array => $id !== null ? ['protocol_id' => $id, 'protocol' => $detail->protocolName($id)] : null;

        return $data + [
            'local_inputs' => $console->localInputs,
            'local_outputs' => $console->localOutputs,
            'expansion_slots' => $console->expansionSlots,
            'expansion_slot_type' => $console->expansionSlotType,
            'interfaces' => array_map(
                static fn (MixingConsoleInterface $i) => $protocol($i->protocolId) + ['quantity' => $i->quantity],
                $console->interfaces,
            ),
            'channels' => array_map(
                static fn (MixingConsoleChannel $c) => ['kind' => $c->kind->value, 'quantity' => $c->quantity, 'stereo' => $c->isStereo, 'label' => $c->manufacturerLabel],
                $console->channels,
            ),
            'cards' => array_map(
                static fn (MixingConsoleExpansionCard $c) => ['name' => $c->name] + ($protocol($c->protocolId) ?? ['protocol_id' => null, 'protocol' => null])
                    + ['inputs' => $c->inputs, 'outputs' => $c->outputs, 'notes' => $c->notes],
                $console->cards,
            ),
            'stageboxes' => array_map(
                static fn (MixingConsoleStagebox $s) => [
                    'article_id' => $s->stageboxArticleId,
                    'name' => isset($detail->stageboxOptions[$s->stageboxArticleId]) ? $detail->stageboxOptions[$s->stageboxArticleId]->displayName() : null,
                    'compatibility' => $s->compatibility->value,
                ],
                $console->stageboxes,
            ),
        ];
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
}
