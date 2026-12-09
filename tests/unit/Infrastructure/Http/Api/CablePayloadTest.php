<?php

declare(strict_types=1);

namespace Tests\Unit\Infrastructure\Http\Api;

use App\Application\Cable\Query\ArticleCableDetail;
use App\Domain\Cable\ArticleCable;
use App\Domain\Cable\CableMulticore;
use App\Domain\Cable\CableType;
use App\Domain\Cable\ConnectorType;
use App\Domain\Exception\ValidationException;
use App\Infrastructure\Http\Api\CablePayload;
use Codeception\Test\Unit;

final class CablePayloadTest extends Unit
{
    public function testTypeAndConnectorsResolveByIdOrName(): void
    {
        [$types, $connectors] = $this->settings();
        $input = CablePayload::toInput([
            'cable_type_id' => 'h07rn-f 3g2,5',
            'length' => 10,
            'connector_a_id' => 'c-schuko-m',
            'connector_b_id' => 'Schuko Kupplung',
        ], $types, $connectors);

        $this->assertSame('t-h07', $input->cableTypeId);
        $this->assertSame('10', $input->length);
        $this->assertSame('c-schuko-m', $input->connectorAId);
        $this->assertSame('c-schuko-f', $input->connectorBId);
        $this->assertNull($input->multicoreSends);
        $this->assertFalse($input->multicoreOnDrum);
    }

    public function testUnknownNamesAndMulticoreFieldsArePassedOn(): void
    {
        [$types, $connectors] = $this->settings();
        $input = CablePayload::toInput([
            'cable_type_id' => 'Gibt es nicht',
            'length' => '2,5',
            'multicore_sends' => 24,
            'multicore_returns' => '8',
            'multicore_on_drum' => true,
            'multicore_has_harting' => 'true',
        ], $types, $connectors);

        $this->assertSame('Gibt es nicht', $input->cableTypeId, 'CableBuilder reports the unknown type');
        $this->assertSame('2,5', $input->length);
        $this->assertNull($input->connectorAId);
        $this->assertSame('24', $input->multicoreSends);
        $this->assertSame('8', $input->multicoreReturns);
        $this->assertTrue($input->multicoreOnDrum);
        $this->assertTrue($input->multicoreHasHarting);
    }

    public function testMalformedPayloadIsRejected(): void
    {
        try {
            CablePayload::toInput(['H07RN-F'], [], []);
            $this->fail('expected ValidationException');
        } catch (ValidationException $e) {
            $this->assertSame(['cable' => 'Objekt erwartet.'], $e->errors());
        }
    }

    public function testBuilderErrorKeysAreMappedToApiFields(): void
    {
        $this->assertSame(
            [
                'cable.cable_type_id' => 'a',
                'cable.length' => 'b',
                'cable.connector_a_id' => 'c',
                'cable.connector_b_id' => 'd',
                'cable.multicore_sends' => 'e',
                'manufacturerId' => 'f',
            ],
            CablePayload::apiErrors([
                'cable_type_id' => 'a',
                'cable_length' => 'b',
                'cable_connector_a' => 'c',
                'cable_connector_b' => 'd',
                'multicore_sends' => 'e',
                'manufacturerId' => 'f',
            ]),
        );
    }

    public function testDetailHasTheShapeOfTheInput(): void
    {
        [$types, $connectors] = $this->settings();
        $cable = new ArticleCable('a1', 't-h07', '2.50', 'c-schuko-m', 'c-schuko-f');
        $data = CablePayload::toArray(new ArticleCableDetail($cable, $types[0], $connectors[0], $connectors[1]));
        $this->assertSame([
            'cable_type_id' => 't-h07',
            'cable_type' => 'H07RN-F 3G2,5',
            'length' => 2.5,
            'connector_a_id' => 'c-schuko-m',
            'connector_a' => 'Schuko Stecker',
            'connector_b_id' => 'c-schuko-f',
            'connector_b' => 'Schuko Kupplung',
        ], $data);

        $multicore = new ArticleCable('a2', 't-mc', '30.00', 'c-harting', 'c-harting', new CableMulticore(24, 8, true, true));
        $data = CablePayload::toArray(new ArticleCableDetail($multicore, $types[1], null, null));
        $this->assertSame(24, $data['multicore_sends']);
        $this->assertSame(8, $data['multicore_returns']);
        $this->assertTrue($data['multicore_on_drum']);
        $this->assertTrue($data['multicore_has_harting']);
        $this->assertNull($data['connector_a']);

        // The detail can be sent back unchanged.
        $input = CablePayload::toInput($data, $types, $connectors);
        $this->assertSame('t-mc', $input->cableTypeId);
        $this->assertSame('30', $input->length);
    }

    public function testCableTypeListsItsAllowedConnectors(): void
    {
        [$types, $connectors] = $this->settings();
        $byId = array_combine(array_map(static fn (ConnectorType $c) => $c->id, $connectors), $connectors);

        $this->assertSame([
            'id' => 't-h07',
            'name' => 'H07RN-F 3G2,5',
            'description' => null,
            'is_analog_multicore' => false,
            'requires_inspection' => true,
            'connectors' => [['id' => 'c-schuko-m', 'name' => 'Schuko Stecker'], ['id' => 'c-schuko-f', 'name' => 'Schuko Kupplung']],
        ], CablePayload::typeToArray($types[0], $byId));
        $this->assertTrue(CablePayload::typeToArray($types[1], $byId)['is_analog_multicore']);
        $this->assertFalse(CablePayload::typeToArray($types[1], $byId)['requires_inspection']);
    }

    /** @return array{0: list<CableType>, 1: list<ConnectorType>} */
    private function settings(): array
    {
        return [
            [
                new CableType('t-h07', 'H07RN-F 3G2,5', null, ['it-electrical'], null, ['c-schuko-m', 'c-schuko-f', 'c-gone']),
                new CableType('t-mc', 'Analoges Multicore', null, [], null, ['c-harting'], isAnalogMulticore: true),
            ],
            [
                new ConnectorType('c-schuko-m', 'Schuko Stecker'),
                new ConnectorType('c-schuko-f', 'Schuko Kupplung'),
                new ConnectorType('c-harting', 'Harting-Stecker'),
            ],
        ];
    }
}
