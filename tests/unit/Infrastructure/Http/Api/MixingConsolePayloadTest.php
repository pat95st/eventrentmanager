<?php

declare(strict_types=1);

namespace Tests\Unit\Infrastructure\Http\Api;

use App\Application\MixingConsole\Query\ArticleMixingConsoleDetail;
use App\Domain\DigitalStagebox\DigitalProtocol;
use App\Domain\Exception\ValidationException;
use App\Domain\MixingConsole\ArticleMixingConsole;
use App\Domain\MixingConsole\MixingConsoleChannel;
use App\Domain\MixingConsole\MixingConsoleChannelKind;
use App\Domain\MixingConsole\MixingConsoleInterface;
use App\Domain\MixingConsole\MixingConsoleType;
use App\Infrastructure\Http\Api\MixingConsolePayload;
use Codeception\Test\Unit;

final class MixingConsolePayloadTest extends Unit
{
    public function testAnalogPayloadBecomesFormInput(): void
    {
        $input = MixingConsolePayload::toInput(['type' => 'analog', 'mic_inputs' => 16, 'stereo_inputs' => '4', 'aux_pre' => 2, 'has_mono_master' => true], []);

        $this->assertSame('analog', $input->type);
        $this->assertSame('16', $input->micInputs);
        $this->assertSame('4', $input->stereoInputs);
        $this->assertSame('2', $input->auxPre);
        $this->assertNull($input->comboInputs);
        $this->assertTrue($input->hasMonoMaster);
    }

    public function testDigitalRowsResolveProtocolNames(): void
    {
        $dante = new DigitalProtocol('p-dante', 'Dante');
        $input = MixingConsolePayload::toInput([
            'type' => 'digital',
            'local_inputs' => 16,
            'expansion_slots' => 1,
            'interfaces' => [['protocol_id' => 'dante', 'quantity' => 2]],
            'channels' => [['kind' => 'aux', 'quantity' => 8, 'stereo' => true, 'label' => 'Mix Bus']],
            'cards' => [['name' => 'MADI-Karte', 'protocol_id' => 'MADI', 'inputs' => 64, 'outputs' => 64]],
            'stageboxes' => [['article_id' => 'sb1', 'compatibility' => 'native'], ['article_id' => 'sb2']],
        ], [$dante]);

        $this->assertSame([['protocol_id' => 'p-dante', 'quantity' => '2']], $input->interfaces);
        $this->assertSame([['kind' => 'aux', 'quantity' => '8', 'stereo' => '1', 'label' => 'Mix Bus']], $input->channels);
        $this->assertSame('MADI', $input->cards[0]['protocol_id'], 'unknown protocols are left for the builder to report');
        $this->assertSame(['sb1' => 'native', 'sb2' => 'limited'], $input->stageboxes);
    }

    public function testMalformedPayloadIsRejected(): void
    {
        $this->expectException(ValidationException::class);
        MixingConsolePayload::toInput('analog', []);
    }

    public function testMalformedRowsAreRejected(): void
    {
        try {
            MixingConsolePayload::toInput(['type' => 'digital', 'interfaces' => 'Dante'], []);
            $this->fail('expected ValidationException');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('mixing_console.interfaces', $e->errors());
        }
    }

    public function testBuilderErrorKeysAreMappedToApiFields(): void
    {
        $this->assertSame(
            ['mixing_console.type' => 'x', 'name' => 'y'],
            MixingConsolePayload::apiErrors(['mc_type' => 'x', 'name' => 'y']),
        );
    }

    public function testDetailHasTheShapeOfTheInput(): void
    {
        $analog = new ArticleMixingConsole('a1', MixingConsoleType::Analog, micInputs: 12, auxPost: 2, hasMonoMaster: true);
        $data = MixingConsolePayload::toArray(new ArticleMixingConsoleDetail($analog, [], []));
        $this->assertSame('analog', $data['type']);
        $this->assertSame(12, $data['mic_inputs']);
        $this->assertSame(2, $data['aux_post']);
        $this->assertTrue($data['has_mono_master']);
        $this->assertArrayNotHasKey('local_inputs', $data);

        $digital = new ArticleMixingConsole(
            'a2',
            MixingConsoleType::Digital,
            localInputs: 8,
            interfaces: [new MixingConsoleInterface('p-dante', 2)],
            channels: [new MixingConsoleChannel(MixingConsoleChannelKind::Input, 32)],
        );
        $data = MixingConsolePayload::toArray(new ArticleMixingConsoleDetail($digital, ['p-dante' => new DigitalProtocol('p-dante', 'Dante')], []));
        $this->assertSame([['protocol_id' => 'p-dante', 'protocol' => 'Dante', 'quantity' => 2]], $data['interfaces']);
        $this->assertSame([['kind' => 'input', 'quantity' => 32, 'stereo' => false, 'label' => null]], $data['channels']);
        $this->assertArrayNotHasKey('mic_inputs', $data);
    }
}
