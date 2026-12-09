<?php

declare(strict_types=1);

namespace Tests\Unit\Infrastructure\Http\Api;

use App\Application\Article\Command\CreateArticle;
use App\Application\Article\Command\UpdateArticle;
use App\Application\Article\Query\ArticleDetail;
use App\Application\Article\Query\GetArticle;
use App\Application\Cable\Query\ArticleCableDetail;
use App\Application\Cable\Query\CableSettings;
use App\Application\Cable\Query\GetArticleCable;
use App\Application\Cable\Query\GetCableSettings;
use App\Application\Command\CommandBus;
use App\Application\Command\CommandHandlerInterface;
use App\Application\Command\CommandInterface;
use App\Application\DigitalStagebox\Query\DigitalStageboxSettings;
use App\Application\DigitalStagebox\Query\GetArticleDigitalStagebox;
use App\Application\DigitalStagebox\Query\GetDigitalStageboxSettings;
use App\Application\MixingConsole\Query\GetArticleMixingConsole;
use App\Application\PowerDistributor\Query\GetPowerDistributor;
use App\Application\Query\QueryBus;
use App\Application\Query\QueryHandlerInterface;
use App\Application\Query\QueryInterface;
use App\Domain\Api\ApiToken;
use App\Domain\Article\Article;
use App\Domain\Cable\ArticleCable;
use App\Domain\Cable\CableType;
use App\Domain\Cable\ConnectorType;
use App\Domain\DigitalStagebox\DigitalProtocol;
use App\Domain\Exception\ValidationException;
use App\Infrastructure\FileStorage\LocalFileStorage;
use App\Infrastructure\Http\Api\ApiRequest;
use App\Infrastructure\Http\Controllers\Api\ArticleApiController;
use Codeception\Test\Unit;
use DateTimeImmutable;

/**
 * Category details of articles via /api/v1/articles (ArticleApiController):
 * the "cable", "digital_stagebox" and "power_distributor" objects reach the
 * commands, builder errors come back under "<object>.<field>", the detail
 * shows the stored sections and the lookup lists offer the possible values.
 */
final class ArticleCategoryDetailsApiTest extends Unit
{
    /** @var list<CommandInterface> */
    private array $dispatched = [];
    /** @var array<string, string> */
    private array $commandErrors = [];
    private ?ArticleCable $storedCable = null;

    protected function _before(): void
    {
        $this->dispatched = [];
        $this->commandErrors = [];
        $this->storedCable = null;
    }

    public function testCableIsPassedToCreateArticleWithResolvedNames(): void
    {
        $this->storedCable = new ArticleCable('a1', 't-h07', '10.00', 'c-m', 'c-f');
        $response = $this->controller()->store($this->request([], [
            'name' => '',
            'manufacturer_id' => 'm-generic',
            'prefix' => 'KAB',
            'category_id' => 'cat-cable',
            'cable' => ['cable_type_id' => 'H07RN-F 3G2,5', 'length' => 10, 'connector_a_id' => 'Schuko Stecker', 'connector_b_id' => 'c-f'],
        ]));

        $command = $this->dispatched[0];
        $this->assertInstanceOf(CreateArticle::class, $command);
        $this->assertNotNull($command->cable);
        $this->assertSame('t-h07', $command->cable->cableTypeId);
        $this->assertSame('c-m', $command->cable->connectorAId);
        $this->assertSame('c-f', $command->cable->connectorBId);
        $this->assertNull($command->digitalStagebox);
        $this->assertNull($command->powerDistributor);

        $data = $response->body()['data'];
        $this->assertSame(201, $response->status);
        $this->assertSame('H07RN-F 3G2,5', $data['cable']['cable_type']);
        $this->assertSame(10.0, $data['cable']['length']);
        $this->assertArrayNotHasKey('digital_stagebox', $data);
    }

    public function testStageboxAndPowerDistributorArePassedOn(): void
    {
        $this->controller()->store($this->request([], [
            'name' => 'Stagebox 16/8',
            'manufacturer_id' => 'm1',
            'prefix' => 'SB',
            'digital_stagebox' => ['protocol_id' => 'dante', 'inputs_xlr' => 16, 'outputs_analog' => 8],
            'power_distributor' => ['inlet_type' => 'schuko', 'outlets' => [['connector_type' => 'schuko', 'quantity' => 4]]],
        ]));

        $command = $this->dispatched[0];
        $this->assertInstanceOf(CreateArticle::class, $command);
        $this->assertSame('p-dante', $command->digitalStagebox?->protocolId);
        $this->assertSame('16', $command->digitalStagebox->inputsXlr);
        $this->assertSame('schuko', $command->powerDistributor?->inletType);
        $this->assertSame('4', $command->powerDistributor->outlets[0]['quantity']);
    }

    public function testBuilderErrorsAreReportedUnderTheObject(): void
    {
        $this->commandErrors = [
            'cable_type_id' => 'Bitte einen Leitungstyp wählen.',
            'cable_length' => 'Bitte die Länge in Metern angeben (0,1 bis 1000).',
            'stagebox_protocol_id' => 'Bitte ein digitales Protokoll wählen.',
            'powerDistributorInlet' => 'Bitte die Art der Zuleitung auswählen.',
            'mc_type' => 'Bitte analog oder digital wählen.',
            'prefix' => 'Bitte ein Präfix angeben.',
        ];
        try {
            $this->controller()->store($this->request([], ['name' => 'X', 'manufacturer_id' => 'm1', 'prefix' => '']));
            $this->fail('ValidationException expected');
        } catch (ValidationException $e) {
            $this->assertSame(
                ['cable.cable_type_id', 'cable.length', 'digital_stagebox.protocol_id', 'power_distributor.inlet_type', 'mixing_console.type', 'prefix'],
                array_keys($e->errors()),
            );
        }
    }

    public function testUpdateLeavesSectionsThatAreNotSentUnchanged(): void
    {
        $this->controller()->update($this->request(['id' => 'a1'], ['cable' => ['cable_type_id' => 't-h07', 'length' => 5, 'connector_a_id' => 'c-m', 'connector_b_id' => 'c-m']]));

        $command = $this->dispatched[0];
        $this->assertInstanceOf(UpdateArticle::class, $command);
        $this->assertSame('a1', $command->id);
        $this->assertSame('5', $command->cable?->length);
        $this->assertNull($command->powerDistributor, 'null = keep the stored power distributor');
        $this->assertNull($command->digitalStagebox);
        $this->assertNull($command->mixingConsole);
        $this->assertSame('Kabel', $command->name, 'omitted fields keep their value');
    }

    public function testLookupListsOfferCableTypesAndProtocols(): void
    {
        $controller = $this->controller();

        $types = $controller->cableTypes($this->request([]))->body()['data'];
        $this->assertSame(['t-h07'], array_column($types, 'id'));
        $this->assertSame([['id' => 'c-m', 'name' => 'Schuko Stecker'], ['id' => 'c-f', 'name' => 'Schuko Kupplung']], $types[0]['connectors']);

        $protocols = $controller->digitalProtocols($this->request([]))->body()['data'];
        $this->assertSame([['id' => 'p-dante', 'name' => 'Dante', 'is_ip_based' => true]], $protocols);
    }

    private function controller(): ArticleApiController
    {
        $type = new CableType('t-h07', 'H07RN-F 3G2,5', null, [], null, ['c-m', 'c-f']);
        $connectors = [new ConnectorType('c-m', 'Schuko Stecker'), new ConnectorType('c-f', 'Schuko Kupplung')];
        $article = new Article('a1', 'Kabel', 'm1', 'KAB', null, null, null, null, null, false, null, null, null, null, false, true, true, null, new DateTimeImmutable(), new DateTimeImmutable());

        $queries = new QueryBus();
        $answers = [
            GetArticle::class => static fn () => new ArticleDetail($article, null, null, [], null, []),
            GetCableSettings::class => static fn () => new CableSettings([$type], $connectors, []),
            GetDigitalStageboxSettings::class => static fn () => new DigitalStageboxSettings([new DigitalProtocol('p-dante', 'Dante', isIpBased: true)], []),
            GetArticleCable::class => fn () => $this->storedCable !== null ? new ArticleCableDetail($this->storedCable, $type, $connectors[0], $connectors[1]) : null,
            GetArticleDigitalStagebox::class => static fn () => null,
            GetPowerDistributor::class => static fn () => null,
            GetArticleMixingConsole::class => static fn () => throw new \PDOException('table missing'),
        ];
        foreach ($answers as $class => $answer) {
            $queries->register($class, new class ($answer) implements QueryHandlerInterface {
                public function __construct(private readonly \Closure $answer)
                {
                }

                public function handle(QueryInterface $query): mixed
                {
                    return ($this->answer)();
                }
            });
        }

        $commands = new CommandBus();
        $handler = new class (function (CommandInterface $command): string {
            $this->dispatched[] = $command;
            if ($this->commandErrors !== []) {
                throw new ValidationException($this->commandErrors);
            }

            return 'a1';
        }) implements CommandHandlerInterface {
            public function __construct(private readonly \Closure $handle)
            {
            }

            public function handle(CommandInterface $command): mixed
            {
                return ($this->handle)($command);
            }
        };
        $commands->register(CreateArticle::class, $handler);
        $commands->register(UpdateArticle::class, $handler);

        return new ArticleApiController($queries, $commands, new LocalFileStorage(sys_get_temp_dir()));
    }

    /**
     * @param array<string, string> $params
     * @param array<string, mixed> $body
     */
    private function request(array $params, array $body = []): ApiRequest
    {
        $token = new ApiToken('t1', 'Test', str_repeat('0', 64), '0000', null, true, null, new DateTimeImmutable(), [], false);

        return new ApiRequest('POST', '/api/v1/articles', $params, [], $body, [], $token);
    }
}
