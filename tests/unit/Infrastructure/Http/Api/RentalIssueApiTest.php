<?php

declare(strict_types=1);

namespace Tests\Unit\Infrastructure\Http\Api;

use App\Application\Command\CommandBus;
use App\Application\Command\CommandHandlerInterface;
use App\Application\Command\CommandInterface;
use App\Application\Query\QueryBus;
use App\Application\Query\QueryHandlerInterface;
use App\Application\Query\QueryInterface;
use App\Application\Rental\Command\IssueRentalItem;
use App\Application\Rental\Command\ReturnRentalItem;
use App\Application\Rental\Command\UnissueRentalItem;
use App\Application\Rental\Query\GetRental;
use App\Application\Rental\Query\RentalDetail;
use App\Application\Rental\Query\RentalIssuedItemWithDetails;
use App\Application\Rental\Query\RentalItemWithArticle;
use App\Domain\Api\ApiToken;
use App\Domain\Article\Article;
use App\Domain\Article\ArticleAccessory;
use App\Domain\Customer\Customer;
use App\Domain\Customer\CustomerType;
use App\Domain\Exception\ValidationException;
use App\Domain\InventoryNumber\InventoryNumber;
use App\Domain\InventoryNumber\InventoryNumberRepositoryInterface;
use App\Domain\Rental\Rental;
use App\Domain\Rental\RentalIssuedItem;
use App\Domain\Rental\RentalIssuedItemRepositoryInterface;
use App\Domain\Rental\RentalItem;
use App\Infrastructure\Http\Api\ApiException;
use App\Infrastructure\Http\Api\ApiRequest;
use App\Infrastructure\Http\Controllers\Api\RentalApiController;
use App\Infrastructure\Pdf\PackingListPdfGenerator;
use Codeception\Test\Unit;
use DateTimeImmutable;

/**
 * Issue and return of material via /api/v1 (RentalApiController): status of
 * the checklists, lookup of units by their label number and the guards
 * around return and undo.
 */
final class RentalIssueApiTest extends Unit
{
    /** @var list<CommandInterface> */
    private array $dispatched = [];
    /** @var array<string, RentalIssuedItem> */
    private array $issued = [];
    private ?DateTimeImmutable $termsSignedAt;

    protected function _before(): void
    {
        $this->dispatched = [];
        $this->termsSignedAt = new DateTimeImmutable('2026-12-01T10:00:00+01:00');
        $this->issued = [
            'is1' => new RentalIssuedItem('is1', 'r1', 'a1', 'u1', new DateTimeImmutable('2026-12-01T11:00:00+01:00')),
            'is2' => new RentalIssuedItem('is2', 'r1', 'a1', 'u2', new DateTimeImmutable('2026-12-01T11:00:00+01:00'), new DateTimeImmutable('2026-12-03T09:00:00+01:00'), true),
        ];
    }

    public function testIssueStatusListsCountsChecksAndFreeUnits(): void
    {
        $data = $this->controller()->issueStatus($this->request(['id' => 'r1']))->body()['data'];

        $this->assertTrue($data['ready_to_issue']);
        $this->assertSame(['planned' => 4, 'issued' => 2, 'returned' => 1], $data['totals']);
        $item = $data['items'][0];
        $this->assertSame('ri1', $item['rental_item_id']);
        $this->assertSame(2, $item['open_to_issue']);
        $this->assertSame(1, $item['open_to_return']);
        $this->assertFalse($item['accessories_confirmed']);
        $this->assertSame([['quantity' => 1, 'description' => 'Netzkabel']], $item['accessories']);
        $this->assertNull($item['pre_issue_checks_confirmed'], 'no pre-issue checks defined');
        $this->assertSame(['LS-0004'], array_column($item['available_units'], 'number'), 'units issued here or elsewhere are not free');
        $this->assertSame(['LS-0001', 'LS-0002'], array_column(array_column($data['issued_items'], 'inventory_number'), 'number'));
    }

    public function testIssueStatusShowsMissingTermsSignature(): void
    {
        $this->termsSignedAt = null;

        $this->assertFalse($this->controller()->issueStatus($this->request(['id' => 'r1']))->body()['data']['ready_to_issue']);
    }

    public function testIssueByLabelNumberIsNormalized(): void
    {
        $response = $this->controller()->issueUnit($this->request(['id' => 'r1'], ['number' => ' ls-0004 ']));

        $this->assertSame(201, $response->status);
        $command = $this->dispatched[0];
        $this->assertInstanceOf(IssueRentalItem::class, $command);
        $this->assertSame('u4', $command->inventoryNumberId);
        $this->assertSame('LS-0004', $response->body()['data']['inventory_number']['number']);
    }

    public function testUnknownLabelNumberIsAValidationError(): void
    {
        try {
            $this->controller()->issueUnit($this->request(['id' => 'r1'], ['number' => 'XX-1']));
            $this->fail('ValidationException expected');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('XX-1', $e->errors()['number']);
        }
        $this->assertSame([], $this->dispatched);
    }

    public function testInspectionUnitKeyIsNotExposed(): void
    {
        $controller = $this->controller(issueError: new ValidationException(['inventoryNumberId' => 'Prüfung abgelaufen.', '_inspectionUnit' => 'u4']));
        try {
            $controller->issueUnit($this->request(['id' => 'r1'], ['inventory_number_id' => 'u4']));
            $this->fail('ValidationException expected');
        } catch (ValidationException $e) {
            $this->assertSame(['inventoryNumberId' => 'Prüfung abgelaufen.'], $e->errors());
        }
    }

    public function testReturnByNumberWithFailedFunctionTest(): void
    {
        $data = $this->controller()->returnUnit($this->request(['id' => 'r1'], ['number' => 'LS-0001', 'function_test_passed' => false]))->body()['data'];

        $command = $this->dispatched[0];
        $this->assertInstanceOf(ReturnRentalItem::class, $command);
        $this->assertSame('is1', $command->issuedItemId);
        $this->assertFalse($command->functionTestPassed);
        $this->assertTrue($data['rma_created']);
    }

    public function testReturnDefaultsToPassedAndRejectsForeignOrReturnedEntries(): void
    {
        $this->controller()->returnUnit($this->request(['id' => 'r1'], ['issued_item_id' => 'is1']));
        $this->assertTrue($this->dispatched[0]->functionTestPassed);

        try {
            $this->controller()->returnUnit($this->request(['id' => 'r1'], ['issued_item_id' => 'is2']));
            $this->fail('already returned');
        } catch (ApiException $e) {
            $this->assertSame(409, $e->status);
        }

        $this->issued['is3'] = new RentalIssuedItem('is3', 'r9', 'a1', 'u3', new DateTimeImmutable());
        $this->expectException(ValidationException::class);
        $this->controller()->returnUnit($this->request(['id' => 'r1'], ['issued_item_id' => 'is3']));
    }

    public function testReturnedUnitsCannotBeUnissued(): void
    {
        try {
            $this->controller()->unissueUnit($this->request(['id' => 'is2']));
            $this->fail('returned units must not be unissued');
        } catch (ApiException $e) {
            $this->assertSame(409, $e->status);
        }

        $this->controller()->unissueUnit($this->request(['id' => 'is1']));
        $this->assertInstanceOf(UnissueRentalItem::class, $this->dispatched[0]);
    }

    // --- helpers -------------------------------------------------------------

    private function controller(?ValidationException $issueError = null): RentalApiController
    {
        $queries = new QueryBus();
        $queries->register(GetRental::class, new class (fn () => $this->detail()) implements QueryHandlerInterface {
            public function __construct(private readonly \Closure $detail)
            {
            }

            public function handle(QueryInterface $query): mixed
            {
                return ($this->detail)();
            }
        });

        $commands = new CommandBus();
        $handler = new class ($this, $issueError) implements CommandHandlerInterface {
            public function __construct(private readonly RentalIssueApiTest $test, private readonly ?ValidationException $issueError)
            {
            }

            public function handle(CommandInterface $command): mixed
            {
                if ($command instanceof IssueRentalItem && $this->issueError !== null) {
                    throw $this->issueError;
                }

                return $this->test->record($command);
            }
        };
        foreach ([IssueRentalItem::class, ReturnRentalItem::class, UnissueRentalItem::class] as $class) {
            $commands->register($class, $handler);
        }

        $units = ['u1' => 'LS-0001', 'u2' => 'LS-0002', 'u3' => 'LS-0003', 'u4' => 'LS-0004'];
        $inventoryNumbers = $this->makeEmpty(InventoryNumberRepositoryInterface::class, [
            'findByNumber' => fn (string $number) => ($id = array_search($number, $units, true)) !== false ? $this->unit((string) $id, $number) : null,
            'findActiveByArticle' => fn () => array_map(fn (string $id) => $this->unit($id, $units[$id]), array_keys($units)),
        ]);
        $issuedItems = $this->makeEmpty(RentalIssuedItemRepositoryInterface::class, [
            'findById' => fn (string $id) => $this->issued[$id] ?? null,
            'findActiveByRentalAndInventoryNumber' => function (string $rentalId, string $unitId) {
                foreach ($this->issued as $item) {
                    if ($item->rentalId === $rentalId && $item->inventoryNumberId === $unitId && $item->returnedAt === null) {
                        return $item;
                    }
                }

                return null;
            },
            // u3 is out with another event.
            'isInventoryNumberIssued' => fn (string $unitId) => $unitId === 'u3',
        ]);
        $pdf = (new \ReflectionClass(PackingListPdfGenerator::class))->newInstanceWithoutConstructor();

        return new RentalApiController($queries, $commands, $pdf, $inventoryNumbers, $issuedItems);
    }

    /** @internal called by the command handler stub */
    public function record(CommandInterface $command): mixed
    {
        $this->dispatched[] = $command;
        if ($command instanceof IssueRentalItem) {
            $this->issued['new'] = new RentalIssuedItem('new', $command->rentalId, 'a1', $command->inventoryNumberId, new DateTimeImmutable());

            return 'new';
        }
        if ($command instanceof ReturnRentalItem) {
            $this->issued[$command->issuedItemId]->returnedAt = new DateTimeImmutable();
            $this->issued[$command->issuedItemId]->functionTestPassed = $command->functionTestPassed;
        }

        return null;
    }

    private function detail(): RentalDetail
    {
        $now = new DateTimeImmutable('2026-11-01');
        $rental = new Rental('r1', 'c1', new DateTimeImmutable('2026-12-01'), new DateTimeImmutable('2026-12-03'), 'Stadtfest', 'Marktplatz', null, 3, $now, $now, termsSignedAt: $this->termsSignedAt);
        $customer = new Customer('c1', 'K-1', CustomerType::Privat, null, 'Erika', 'Muster', 'Weg 1', null, '12345', 'Ort', null, null, null, $now, $now, idCheckedAt: $now);
        $article = (new \ReflectionClass(Article::class))->newInstanceWithoutConstructor();
        foreach (['id' => 'a1', 'name' => 'Lautsprecher'] as $property => $value) {
            (new \ReflectionProperty(Article::class, $property))->setValue($article, $value);
        }
        $item = new RentalItem('ri1', 'r1', 'a1', 4, false, $now, $now);
        $accessory = new ArticleAccessory('acc1', 'a1', 1, 'Netzkabel', $now, $now);
        $issued = [];
        foreach ($this->issued as $entry) {
            if ($entry->rentalId === 'r1') {
                $issued[] = new RentalIssuedItemWithDetails($entry, $this->unit($entry->inventoryNumberId, 'LS-000' . substr($entry->inventoryNumberId, 1)), $article);
            }
        }

        return new RentalDetail($rental, $customer, [new RentalItemWithArticle($item, $article, count($issued), [$accessory])], $issued);
    }

    private function unit(string $id, string $number): InventoryNumber
    {
        $now = new DateTimeImmutable('2026-01-01');

        return new InventoryNumber($id, 'a1', $number, null, null, null, null, null, null, $now, $now);
    }

    /**
     * @param array<string, string> $params
     * @param array<string, mixed> $body
     */
    private function request(array $params, array $body = []): ApiRequest
    {
        $token = new ApiToken('t1', 'Test', str_repeat('0', 64), '0000', null, true, null, new DateTimeImmutable(), [], false);

        return new ApiRequest('POST', '/api/v1/test', $params, [], $body, [], $token);
    }
}
