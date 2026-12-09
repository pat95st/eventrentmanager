<?php

declare(strict_types=1);

namespace Tests\Unit\Infrastructure\Http\Api;

use App\Application\DigitalStagebox\Query\ArticleDigitalStageboxDetail;
use App\Domain\DigitalStagebox\ArticleDigitalStagebox;
use App\Domain\DigitalStagebox\DigitalProtocol;
use App\Domain\Exception\ValidationException;
use App\Infrastructure\Http\Api\DigitalStageboxPayload;
use Codeception\Test\Unit;

final class DigitalStageboxPayloadTest extends Unit
{
    public function testProtocolResolvesByNameAndCountsBecomeStrings(): void
    {
        $input = DigitalStageboxPayload::toInput(
            ['protocol_id' => 'DANTE', 'inputs_xlr' => 16, 'outputs_analog' => '8', 'outputs_aes' => 0],
            [new DigitalProtocol('p-aes50', 'AES50'), new DigitalProtocol('p-dante', 'Dante')],
        );

        $this->assertSame('p-dante', $input->protocolId);
        $this->assertSame('16', $input->inputsXlr);
        $this->assertNull($input->inputsCombo);
        $this->assertSame('8', $input->outputsAnalog);
        $this->assertSame('0', $input->outputsAes);
    }

    public function testUnknownProtocolIsPassedOn(): void
    {
        $this->assertSame('MADI', DigitalStageboxPayload::toInput(['protocol_id' => 'MADI'], [])->protocolId);
        $this->assertSame('p-1', DigitalStageboxPayload::toInput(['protocol' => 'p-1'], [new DigitalProtocol('p-1', 'Dante')])->protocolId, '"protocol" is accepted as well');
    }

    public function testMalformedValuesAreRejected(): void
    {
        try {
            DigitalStageboxPayload::toInput(['protocol_id' => 'Dante', 'inputs_xlr' => [16]], []);
            $this->fail('expected ValidationException');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('digital_stagebox', $e->errors());
        }
    }

    public function testBuilderErrorKeysAreMappedToApiFields(): void
    {
        $this->assertSame(
            ['digital_stagebox.protocol_id' => 'a', 'digital_stagebox.inputs_xlr' => 'b', 'digital_stagebox.outputs_aes' => 'c', 'prefix' => 'd'],
            DigitalStageboxPayload::apiErrors(['stagebox_protocol_id' => 'a', 'stagebox_inputs_xlr' => 'b', 'stagebox_outputs_aes' => 'c', 'prefix' => 'd']),
        );
    }

    public function testDetailHasTheShapeOfTheInput(): void
    {
        $detail = new ArticleDigitalStageboxDetail(new ArticleDigitalStagebox('a1', 'p-dante', 16, 0, 8, 2), new DigitalProtocol('p-dante', 'Dante'));

        $this->assertSame(
            ['protocol_id' => 'p-dante', 'protocol' => 'Dante', 'inputs_xlr' => 16, 'inputs_combo' => 0, 'outputs_analog' => 8, 'outputs_aes' => 2],
            DigitalStageboxPayload::toArray($detail),
        );
        $this->assertSame(['id' => 'p-dante', 'name' => 'Dante', 'is_ip_based' => true], DigitalStageboxPayload::protocolToArray(new DigitalProtocol('p-dante', 'Dante', isIpBased: true)));
    }
}
