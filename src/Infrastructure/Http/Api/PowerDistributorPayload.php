<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Api;

use App\Application\PowerDistributor\PowerDistributorInput;
use App\Domain\Exception\ValidationException;
use App\Domain\PowerDistributor\Outlet;
use App\Domain\PowerDistributor\PowerDistributor;
use App\Domain\PowerDistributor\ProtectiveDevice;

/**
 * Maps the "power_distributor" object of the article API (schema
 * PowerDistributorInput in docs/openapi/components/common.yaml) to the
 * PowerDistributorInput of the web form and back, so the API uses the same
 * validation (PowerDistributorBuilder) as the web UI.
 *
 * Protective devices are referenced (outlets → device_key, devices →
 * upstream_key) by their "key" or, if they have none, by their label. The
 * article detail returns the stored ids as keys, so sending the devices and
 * outlets back unchanged keeps their ids (power plans refer to outlets).
 */
final class PowerDistributorPayload
{
    use PayloadValues;

    public const FIELD = 'power_distributor';

    /** Text fields of a device row, passed on as they are. */
    private const DEVICE_FIELDS = ['label', 'type', 'poles', 'rcd_type', 'residual_current_ma', 'rated_current_a', 'characteristic', 'fuse_system', 'phase'];

    /** @throws ValidationException on a malformed payload */
    public static function toInput(mixed $raw): PowerDistributorInput
    {
        $raw = self::object($raw);

        $devices = [];
        $keys = [];
        $byLabel = [];
        foreach (self::rows($raw, 'devices') as $i => $row) {
            $device = [];
            foreach (self::DEVICE_FIELDS as $field) {
                $device[$field] = self::str($row[$field] ?? null) ?? '';
            }
            $device['three_single'] = self::flag($row['three_single'] ?? false) ? '1' : '';
            $key = self::str($row['key'] ?? null) ?? '';
            $device['key'] = $key !== '' ? $key : ($device['label'] !== '' ? $device['label'] : 'device-' . ($i + 1));
            $device['upstream_key'] = self::str($row['upstream_key'] ?? null) ?? '';
            $keys[$device['key']] = true;
            if ($device['label'] !== '') {
                $byLabel[mb_strtolower($device['label'])] ??= $device['key'];
            }
            $devices[] = $device;
        }
        // A reference that is no key but a label points to that device.
        $reference = static fn (string $ref): string => $ref === '' || isset($keys[$ref]) ? $ref : ($byLabel[mb_strtolower($ref)] ?? $ref);
        foreach ($devices as &$device) {
            $device['upstream_key'] = $reference($device['upstream_key']);
        }
        unset($device);

        $outlets = [];
        foreach (self::rows($raw, 'outlets') as $row) {
            $outlets[] = [
                'key' => self::str($row['key'] ?? null) ?? '',
                'connector_type' => self::str($row['connector_type'] ?? null) ?? '',
                'quantity' => self::str($row['quantity'] ?? null) ?? '',
                'label' => self::str($row['label'] ?? null) ?? '',
                'device_key' => $reference(self::str($row['device_key'] ?? null) ?? ''),
                'phase' => self::str($row['phase'] ?? null) ?? '',
            ];
        }

        return new PowerDistributorInput(self::str($raw['inlet_type'] ?? null), self::str($raw['notes'] ?? null), $devices, $outlets);
    }

    /**
     * Error keys of PowerDistributorBuilder ("powerDistributorInlet") as API
     * fields ("power_distributor.inlet_type").
     *
     * @param array<string, string> $errors
     * @return array<string, string>
     */
    public static function apiErrors(array $errors): array
    {
        return self::mapErrors($errors, [
            'powerDistributorInlet' => 'inlet_type',
            'powerDistributorDevices' => 'devices',
            'powerDistributorOutlets' => 'outlets',
        ]);
    }

    /** @return array<string, mixed> representation in the article detail, same shape as the input */
    public static function toArray(PowerDistributor $distributor): array
    {
        return [
            'inlet_type' => $distributor->inletType->value,
            'notes' => $distributor->notes,
            'devices' => array_map(static fn (ProtectiveDevice $d): array => [
                'key' => $d->id,
                'label' => $d->label,
                'type' => $d->type->value,
                'poles' => $d->poles,
                'three_single' => $d->threeSingle,
                'rcd_type' => $d->rcdType,
                'residual_current_ma' => $d->residualCurrentMa,
                'rated_current_a' => $d->ratedCurrentA,
                'characteristic' => $d->characteristic,
                'fuse_system' => $d->fuseSystem,
                'phase' => $d->phase,
                'upstream_key' => $d->upstreamDeviceId,
                'specification' => $d->specification(),
            ], $distributor->devices),
            'outlets' => array_map(static fn (Outlet $o): array => [
                'key' => $o->id,
                'connector_type' => $o->connectorType->value,
                'connector' => $o->connectorType->label(),
                'quantity' => $o->quantity,
                'label' => $o->label,
                'device_key' => $o->deviceId,
                'phase' => $o->phase,
            ], $distributor->outlets),
        ];
    }
}
