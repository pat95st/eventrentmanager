<?php

declare(strict_types=1);

namespace Tests\Unit\Infrastructure\Http\Api;

use App\Application\PowerDistributor\PowerDistributorBuilder;
use App\Domain\Exception\ValidationException;
use App\Domain\PowerDistributor\ConnectorType;
use App\Domain\PowerDistributor\ProtectiveDeviceType;
use App\Infrastructure\Http\Api\PowerDistributorPayload;
use Codeception\Test\Unit;

final class PowerDistributorPayloadTest extends Unit
{
    /** @return array<string, mixed> */
    private function payload(): array
    {
        return [
            'inlet_type' => 'cee_red_32',
            'notes' => 'Mit Kontrollleuchten',
            'devices' => [
                ['label' => 'FI1', 'type' => 'rcd', 'poles' => 4, 'rcd_type' => 'A', 'residual_current_ma' => 30],
                ['key' => 'ls', 'type' => 'mcb', 'poles' => 1, 'characteristic' => 'B', 'rated_current_a' => 16, 'phase' => 'L2', 'upstream_key' => 'fi1'],
                ['type' => 'fuse', 'three_single' => true, 'fuse_system' => 'neozed', 'rated_current_a' => 32],
            ],
            'outlets' => [
                ['connector_type' => 'schuko', 'quantity' => 3, 'device_key' => 'ls'],
                ['connector_type' => 'cee_red_16', 'device_key' => 'device-3'],
                ['connector_type' => 'cee_red_32', 'label' => 'Durchgang'],
            ],
        ];
    }

    public function testPayloadBuildsAValidDistributor(): void
    {
        $input = PowerDistributorPayload::toInput($this->payload());
        $this->assertSame('FI1', $input->devices[0]['key'], 'without key the label is the key');
        $this->assertSame('FI1', $input->devices[1]['upstream_key'], 'references by label (case-insensitive) are resolved');
        $this->assertSame('device-3', $input->devices[2]['key']);
        $this->assertSame('1', $input->devices[2]['three_single']);
        $this->assertSame('30', $input->devices[0]['residual_current_ma']);

        [$errors, $distributor] = (new PowerDistributorBuilder())->build('a1', $input, null);
        $this->assertSame([], $errors);
        $this->assertNotNull($distributor);
        $this->assertSame(ConnectorType::CeeRed32, $distributor->inletType);
        $this->assertSame('Mit Kontrollleuchten', $distributor->notes);
        [$rcd, $mcb, $fuse] = $distributor->devices;
        $this->assertSame(ProtectiveDeviceType::Rcd, $rcd->type);
        $this->assertSame($rcd->id, $mcb->upstreamDeviceId);
        $this->assertSame('L2', $mcb->phase);
        $this->assertSame('F1', $mcb->label, 'empty labels are numbered');
        $this->assertTrue($fuse->threeSingle);
        $this->assertSame($mcb->id, $distributor->outlets[0]->deviceId);
        $this->assertSame(3, $distributor->outlets[0]->quantity);
        $this->assertSame($fuse->id, $distributor->outlets[1]->deviceId);
        $this->assertNull($distributor->outlets[2]->deviceId);
        $this->assertSame('Durchgang', $distributor->outlets[2]->label);
    }

    public function testDetailRoundTripKeepsTheIds(): void
    {
        [, $distributor] = (new PowerDistributorBuilder())->build('a1', PowerDistributorPayload::toInput($this->payload()), null);
        $this->assertNotNull($distributor);

        $data = PowerDistributorPayload::toArray($distributor);
        $this->assertSame('cee_red_32', $data['inlet_type']);
        $this->assertSame($distributor->devices[0]->id, $data['devices'][0]['key']);
        $this->assertSame($distributor->devices[0]->id, $data['devices'][1]['upstream_key']);
        $this->assertSame('rcd', $data['devices'][0]['type']);
        $this->assertSame(30, $data['devices'][0]['residual_current_ma']);
        $this->assertSame($distributor->outlets[0]->id, $data['outlets'][0]['key']);
        $this->assertSame('Schuko', $data['outlets'][0]['connector']);

        [$errors, $again] = (new PowerDistributorBuilder())->build('a1', PowerDistributorPayload::toInput($data), $distributor);
        $this->assertSame([], $errors);
        $this->assertNotNull($again);
        $this->assertSame(array_map(static fn ($d) => $d->id, $distributor->devices), array_map(static fn ($d) => $d->id, $again->devices));
        $this->assertSame(array_map(static fn ($o) => $o->id, $distributor->outlets), array_map(static fn ($o) => $o->id, $again->outlets));
        $this->assertSame($again->devices[1]->id, $again->outlets[0]->deviceId);
    }

    public function testBuilderErrorsAreMappedToApiFields(): void
    {
        [$errors] = (new PowerDistributorBuilder())->build('a1', PowerDistributorPayload::toInput(['devices' => [['type' => 'rcd']]]), null);

        $mapped = PowerDistributorPayload::apiErrors($errors + ['prefix' => 'x']);
        $this->assertSame(['power_distributor.inlet_type', 'power_distributor.devices', 'prefix'], array_keys($mapped));
    }

    public function testMalformedRowsAreRejected(): void
    {
        try {
            PowerDistributorPayload::toInput(['inlet_type' => 'schuko', 'outlets' => ['schuko']]);
            $this->fail('expected ValidationException');
        } catch (ValidationException $e) {
            $this->assertSame(['power_distributor.outlets' => 'Liste von Objekten erwartet.'], $e->errors());
        }
    }
}
