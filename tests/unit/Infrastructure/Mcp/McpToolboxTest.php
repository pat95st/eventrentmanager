<?php

declare(strict_types=1);

namespace Tests\Unit\Infrastructure\Mcp;

use App\Domain\Api\ApiScope;
use App\Domain\Api\ApiToken;
use App\Infrastructure\Http\Api\ApiRequest;
use App\Infrastructure\Http\Api\ApiResponse;
use App\Infrastructure\Http\Api\ApiRoutes;
use App\Infrastructure\Mcp\McpToolbox;
use App\Infrastructure\Mcp\McpToolContext;
use App\Infrastructure\Mcp\McpToolError;
use App\Shared\InMemoryFile;
use Codeception\Test\Unit;
use DateTimeImmutable;

final class McpToolboxTest extends Unit
{
    private const SOURCE = __DIR__ . '/../../../../src/Infrastructure/Mcp/McpToolbox.php';

    /** Controller keys of bootstrap.php ($apiControllers) => class. */
    private const CONTROLLERS = [
        'customers' => \App\Infrastructure\Http\Controllers\Api\CustomerApiController::class,
        'articles' => \App\Infrastructure\Http\Controllers\Api\ArticleApiController::class,
        'categories' => \App\Infrastructure\Http\Controllers\Api\SimpleResourceApiController::class,
        'manufacturers' => \App\Infrastructure\Http\Controllers\Api\SimpleResourceApiController::class,
        'suppliers' => \App\Infrastructure\Http\Controllers\Api\SimpleResourceApiController::class,
        'rentals' => \App\Infrastructure\Http\Controllers\Api\RentalApiController::class,
        'offers' => \App\Infrastructure\Http\Controllers\Api\OfferApiController::class,
        'order-confirmations' => \App\Infrastructure\Http\Controllers\Api\OrderConfirmationApiController::class,
        'invoices' => \App\Infrastructure\Http\Controllers\Api\InvoiceApiController::class,
        'finance' => \App\Infrastructure\Http\Controllers\Api\FinanceApiController::class,
        'inventory' => \App\Infrastructure\Http\Controllers\Api\InventoryApiController::class,
        'inspections' => \App\Infrastructure\Http\Controllers\Api\InspectionApiController::class,
        'damages' => \App\Infrastructure\Http\Controllers\Api\DamageApiController::class,
        'deposits' => \App\Infrastructure\Http\Controllers\Api\DepositApiController::class,
        'reports' => \App\Infrastructure\Http\Controllers\Api\ReportApiController::class,
    ];

    public function testEveryReferencedControllerActionExistsAndIsARestRoute(): void
    {
        $routes = [];
        foreach (ApiRoutes::definitions() as [, , $scopes, $key, $action]) {
            $routes[$key . '::' . $action] = $scopes;
        }
        $calls = $this->referencedActions();
        $this->assertNotEmpty($calls);
        foreach ($calls as [$key, $action]) {
            $this->assertArrayHasKey($key, self::CONTROLLERS, 'Unknown controller key "' . $key . '".');
            $this->assertTrue(method_exists(self::CONTROLLERS[$key], $action), self::CONTROLLERS[$key] . '::' . $action . ' does not exist.');
            $this->assertArrayHasKey($key . '::' . $action, $routes, $key . '::' . $action . ' is not a route of ApiRoutes.');
        }
    }

    public function testNoIrreversibleOrDeletingActionIsUsed(): void
    {
        $forbidden = ['destroy', 'deleteItem', 'deleteImage', 'destroyInventoryNumber', 'destroyReceipt', 'destroyPurchaseOrder', 'finalize', 'cancel', 'email', 'emailPackingList', 'emailDunningNotice', 'emailCorrection'];
        foreach ($this->referencedActions() as [$key, $action]) {
            $this->assertNotContains($action, $forbidden, $key . '::' . $action . ' must not be reachable via MCP.');
        }
    }

    public function testToolScopesCoverTheScopesOfTheUnderlyingRoutes(): void
    {
        // Every tool must require at least one scope, and read tools only read scopes.
        foreach ((new McpToolbox([]))->tools() as $tool) {
            $this->assertNotEmpty($tool->scopes, $tool->name . ' has no scope.');
            if ($tool->readOnly) {
                foreach ($tool->scopes as $scope) {
                    $this->assertTrue($scope->isRead(), $tool->name . ' is read only but requires ' . $scope->value . '.');
                }
            }
        }
    }

    public function testToolDefinitionsAreValidJsonSchemaObjects(): void
    {
        $tools = (new McpToolbox([]))->tools();
        $this->assertGreaterThanOrEqual(30, count($tools));
        foreach ($tools as $name => $tool) {
            $this->assertMatchesRegularExpression('/^[a-z][a-z0-9_]{2,63}$/', $name);
            $this->assertNotSame('', $tool->description);
            $definition = $tool->definition();
            $this->assertSame('object', $definition['inputSchema']['type'], $name);
            $json = json_encode($definition, JSON_THROW_ON_ERROR);
            $this->assertStringNotContainsString('"nullable"', $json, $name . ': OpenAPI "nullable" must be converted.');
            $this->assertStringNotContainsString('$ref', $json, $name . ': references must be inlined.');
            foreach ((array) ($definition['inputSchema']['required'] ?? []) as $field) {
                $this->assertArrayHasKey($field, (array) $definition['inputSchema']['properties'], $name . ': required field "' . $field . '" is not a property.');
            }
        }
    }

    public function testEveryToolIsDocumentedWithItsScopes(): void
    {
        $docs = (string) file_get_contents(__DIR__ . '/../../../../docs/mcp.md');
        foreach ((new McpToolbox([]))->tools() as $name => $tool) {
            $this->assertMatchesRegularExpression('/^\| `' . preg_quote($name, '/') . '` \| ' . ($tool->readOnly ? 'read' : 'write') . ' \|/m', $docs, $name . ' is missing in the tool table of docs/mcp.md (or has the wrong type).');
            $row = (string) preg_replace('/^.*?(\| `' . preg_quote($name, '/') . '` \|[^\n]*).*$/s', '$1', $docs);
            foreach ($tool->scopes as $scope) {
                $this->assertStringContainsString('`' . $scope->value . '`', $row, $name . ': scope ' . $scope->value . ' is not documented.');
            }
        }
    }

    public function testCompactDropsEmptyValuesRecursively(): void
    {
        $this->assertSame(
            ['a' => 1, 'b' => false, 'c' => ['x' => '0'], 'list' => [['k' => 'v']]],
            McpToolbox::compact(['a' => 1, 'b' => false, 'n' => null, 'e' => '', 'c' => ['x' => '0', 'y' => null], 'd' => ['z' => []], 'list' => [['k' => 'v'], ['k' => null]]]),
        );
    }

    public function testPagingIsClamped(): void
    {
        $this->assertSame([25, 1], McpToolbox::paging([]));
        $this->assertSame([100, 3], McpToolbox::paging(['limit' => 1000, 'page' => '3']));
        $this->assertSame([1, 1], McpToolbox::paging(['limit' => 0, 'page' => -2]));
    }

    public function testOverdueInvoicesAreFilteredByDueDate(): void
    {
        $invoices = new class () {
            /** @var array<string, mixed> */
            public array $query = [];

            public function index(ApiRequest $request): ApiResponse
            {
                $this->query = $request->query;

                return ApiResponse::json(['data' => [
                    ['id' => 'i1', 'invoice_number' => 'R-1', 'status' => 'sent', 'due_date' => '2026-11-01'],
                    ['id' => 'i2', 'invoice_number' => 'R-2', 'status' => 'sent', 'due_date' => '2026-12-01'],
                    ['id' => 'i3', 'invoice_number' => 'R-3', 'status' => 'sent', 'due_date' => null],
                ], 'meta' => ['total' => 3, 'total_pages' => 1]]);
            }
        };
        $toolbox = new McpToolbox(['invoices' => $invoices], null, static fn () => new DateTimeImmutable('2026-11-24'));

        $result = $toolbox->find('list_invoices')->call(['status' => 'overdue'], $this->context([ApiScope::InvoicesRead]));

        $this->assertSame('sent', $invoices->query['status']);
        $this->assertSame(1, $result['total']);
        $this->assertSame('R-1', $result['items'][0]['invoice_number']);
        $this->assertTrue($result['items'][0]['overdue']);
        $this->assertSame('https://verleih.test/rechnungen/i1', $result['items'][0]['url']);
    }

    public function testCreateOfferFillsMissingUnitPricesFromTheArticle(): void
    {
        $offers = new class () {
            /** @var array<string, mixed> */
            public array $body = [];

            public function store(ApiRequest $request): ApiResponse
            {
                $this->body = $request->body;

                return ApiResponse::data(['id' => 'o1', 'offer_number' => 'A-1', 'note' => ''], 201);
            }
        };
        $articles = new class () {
            public int $lookups = 0;

            public function show(ApiRequest $request): ApiResponse
            {
                $this->lookups++;

                return ApiResponse::data(['id' => $request->param('id'), 'daily_rental_price' => '12.50']);
            }
        };
        $toolbox = new McpToolbox(['offers' => $offers, 'articles' => $articles]);

        $result = $toolbox->find('create_offer')->call([
            'customer_id' => 'c1', 'start_date' => '2026-12-05', 'end_date' => '2026-12-06', 'event_location' => 'Halle', 'valid_until' => '2026-12-01',
            'items' => [['article_id' => 'a1', 'quantity' => 2], ['article_id' => 'a1', 'quantity' => 1, 'unit_price' => 10], ['article_id' => 'a1', 'quantity' => 4]],
        ], $this->context([ApiScope::SalesWrite, ApiScope::ArticlesRead]));

        $this->assertSame(['article_id' => 'a1', 'quantity' => '2', 'unit_price' => '12.50'], $offers->body['items'][0]);
        $this->assertSame('10', $offers->body['items'][1]['unit_price'], 'explicit prices are kept');
        $this->assertSame('12.50', $offers->body['items'][2]['unit_price']);
        $this->assertSame(1, $articles->lookups, 'each article is looked up once');
        $this->assertSame('', $offers->body['note']);
        $this->assertSame('https://verleih.test/angebote/o1', $result['url']);
    }

    public function testConvertOfferChecksTheScopesOfTheTarget(): void
    {
        $offers = new class () {
            public function createOrderConfirmation(ApiRequest $request): ApiResponse
            {
                return ApiResponse::data(['id' => 'oc1'], 201);
            }

            public function convertToRental(ApiRequest $request): ApiResponse
            {
                return ApiResponse::data(['id' => 'r1'], 201);
            }
        };
        $tool = (new McpToolbox(['offers' => $offers]))->find('convert_offer');
        $context = $this->context([ApiScope::SalesRead, ApiScope::SalesWrite]);

        $result = $tool->call(['offer_id' => 'o1', 'target' => 'order_confirmation'], $context);
        $this->assertSame('https://verleih.test/auftragsbestaetigungen/oc1', $result['url']);

        try {
            $tool->call(['offer_id' => 'o1', 'target' => 'rental'], $context);
            $this->fail('rentals:write must be required.');
        } catch (McpToolError $e) {
            $this->assertStringContainsString('rentals:write', $e->getMessage());
            $this->assertSame(403, $e->logStatus);
        }
    }

    public function testInventoryNumberCanBeLookedUpByItsNumber(): void
    {
        $articles = new class () {
            public function showInventoryNumber(ApiRequest $request): ApiResponse
            {
                return ApiResponse::data(['id' => $request->param('id'), 'number' => 'LS-0042', 'article' => ['id' => 'a9', 'name' => 'Box']]);
            }
        };
        $repository = $this->makeEmpty(\App\Domain\InventoryNumber\InventoryNumberRepositoryInterface::class, [
            'findByNumber' => fn (string $number) => $number === 'LS-0042' ? $this->inventoryNumber('in1') : null,
        ]);
        $tool = (new McpToolbox(['articles' => $articles], $repository))->find('get_inventory_number');

        $result = $tool->call(['number' => ' LS-0042 '], $this->context([ApiScope::ArticlesRead]));
        $this->assertSame('in1', $result['id']);
        $this->assertSame('https://verleih.test/artikel/a9', $result['url']);
        $this->assertArrayNotHasKey('inspections', $result, 'inspections need inventory:read');

        $this->expectException(McpToolError::class);
        $tool->call(['number' => 'nope'], $this->context([ApiScope::ArticlesRead]));
    }

    public function testArticlesAndTheirUnitsCanBeCreated(): void
    {
        $articles = new class () {
            /** @var array<string, mixed> */
            public array $body = [];
            /** @var array<string, string> */
            public array $params = [];

            public function store(ApiRequest $request): ApiResponse
            {
                $this->body = $request->body;

                return ApiResponse::data(['id' => 'a1', 'name' => $request->body['name'], 'images' => [['id' => 'img']], 'description' => null], 201);
            }

            public function storeInventoryNumber(ApiRequest $request): ApiResponse
            {
                $this->params = $request->routeParams;
                $this->body = $request->body;

                return ApiResponse::data(['id' => 'in1', 'number' => 'K12-0001'], 201);
            }
        };
        $toolbox = new McpToolbox(['articles' => $articles]);
        $context = $this->context([ApiScope::ArticlesWrite]);

        $schema = $toolbox->find('create_article')->definition()['inputSchema'];
        foreach (['name', 'manufacturer_id', 'prefix'] as $field) {
            $this->assertContains($field, $schema['required']);
        }
        $this->assertSame(['article_id', 'quantity'], $toolbox->find('update_article')->definition()['inputSchema']['properties']['bundle_components']['items']['required']);
        foreach (['create_article', 'update_article'] as $tool) {
            $console = $toolbox->find($tool)->definition()['inputSchema']['properties']['mixing_console'];
            $this->assertSame(['type'], $console['required'], $tool . ' offers the mixing console details');
            $this->assertSame(['analog', 'digital'], $console['properties']['type']['enum']);
        }

        $result = $toolbox->find('create_article')->call(['name' => 'K12.2', 'manufacturer_id' => 'm1', 'prefix' => 'K12', 'daily_rental_price' => '25.00'], $context);
        $this->assertSame('K12.2', $articles->body['name']);
        $this->assertSame(['id' => 'a1', 'name' => 'K12.2', 'url' => 'https://verleih.test/artikel/a1'], $result, 'images and empty fields are dropped');

        $toolbox->find('create_article')->call(['name' => 'MG10', 'manufacturer_id' => 'm1', 'prefix' => 'MG', 'mixing_console' => ['type' => 'analog', 'mic_inputs' => 4]], $context);
        $this->assertSame(['type' => 'analog', 'mic_inputs' => 4], $articles->body['mixing_console'], 'passed on to the REST API');

        $unit = $toolbox->find('add_inventory_number')->call(['article_id' => 'a1', 'storage_location' => 'Regal 3'], $context);
        $this->assertSame(['id' => 'a1'], $articles->params);
        $this->assertSame(['storage_location' => 'Regal 3'], $articles->body);
        $this->assertSame('K12-0001', $unit['number']);
    }

    public function testReceiptsAreFiledWithTheirDocument(): void
    {
        $finance = new class () {
            public ?ApiRequest $request = null;
            public string $action = '';

            public function storeReceipt(ApiRequest $request): ApiResponse
            {
                return $this->answer('storeReceipt', $request, 201);
            }

            public function updateReceipt(ApiRequest $request): ApiResponse
            {
                return $this->answer('updateReceipt', $request);
            }

            public function markReceiptPaid(ApiRequest $request): ApiResponse
            {
                return $this->answer('markReceiptPaid', $request);
            }

            private function answer(string $action, ApiRequest $request, int $status = 200): ApiResponse
            {
                $this->action = $action;
                $this->request = $request;

                return ApiResponse::data(['id' => $request->param('id') !== '' ? $request->param('id') : 'b1', 'amount' => '119.00', 'note' => null, 'file_url' => '/api/v1/receipts/b1/file'], $status);
            }
        };
        $toolbox = new McpToolbox(['finance' => $finance]);
        $context = $this->context([ApiScope::FinanceWrite]);
        $pdf = "%PDF-1.4\n%%EOF\n";

        $schema = $toolbox->find('create_receipt')->definition()['inputSchema'];
        $this->assertEqualsCanonicalizing(['supplier_id', 'amount', 'receipt_date', 'file_base64'], $schema['required']);
        $this->assertArrayNotHasKey('uploaded_file', $schema['properties']);
        $this->assertArrayNotHasKey('file_content', $schema['properties']);

        $result = $toolbox->find('create_receipt')->call(['supplier_id' => 's1', 'amount' => '119.00', 'receipt_date' => '2026-11-30', 'file_base64' => base64_encode($pdf), 'file_name' => 'R-4711.pdf'], $context);
        $file = $finance->request->inMemoryFile('file');
        $this->assertInstanceOf(InMemoryFile::class, $file);
        $this->assertSame($pdf, $file->bytes);
        $this->assertSame('R-4711.pdf', $file->filename);
        $this->assertNull($finance->request->file('file'), 'no $_FILES upload');
        $this->assertSame(['supplier_id' => 's1', 'amount' => '119.00', 'receipt_date' => '2026-11-30', 'receipt_number' => '', 'category' => '', 'note' => ''], $finance->request->body);
        $this->assertSame(['id' => 'b1', 'amount' => '119.00', 'url' => 'https://verleih.test/belege/b1'], $result, 'file_url (REST path) is dropped');

        $toolbox->find('update_receipt')->call(['receipt_id' => 'b7', 'note' => 'bar bezahlt'], $context);
        $this->assertSame('updateReceipt', $finance->action);
        $this->assertSame(['note' => 'bar bezahlt'], $finance->request->body);
        $this->assertSame(['id' => 'b7'], $finance->request->routeParams);
        $this->assertNull($finance->request->inMemoryFile('file'), 'the document is kept without file_base64');

        $toolbox->find('set_receipt_status')->call(['receipt_id' => 'b7', 'status' => 'paid'], $context);
        $this->assertSame('markReceiptPaid', $finance->action);

        try {
            $toolbox->find('create_receipt')->call(['supplier_id' => 's1', 'amount' => '1', 'receipt_date' => '2026-11-30', 'file_base64' => 'kein base64!'], $context);
            $this->fail('Invalid base64 must be reported.');
        } catch (McpToolError $e) {
            $this->assertArrayHasKey('file_base64', $e->fieldErrors);
            $this->assertSame(422, $e->logStatus);
        }
    }

    public function testIssueUnitsReportsFailuresPerUnit(): void
    {
        $rentals = new class () {
            /** @var list<array<string, mixed>> */
            public array $bodies = [];

            public function issueUnit(ApiRequest $request): ApiResponse
            {
                $this->bodies[] = $request->body;
                if (($request->body['number'] ?? null) === 'LS-0009') {
                    throw new \App\Domain\Exception\ValidationException(['inventoryNumberId' => 'Bitte zuerst die Vollständigkeit des Zubehörs für diesen Artikel prüfen und bestätigen.']);
                }

                return ApiResponse::data(['id' => 'is-' . count($this->bodies), 'inventory_number' => ['number' => $request->body['number'] ?? 'X'], 'article' => ['name' => 'Box']], 201);
            }

            public function issueStatus(ApiRequest $request): ApiResponse
            {
                return ApiResponse::data(['totals' => ['planned' => 4, 'issued' => 1, 'returned' => 0]]);
            }
        };
        $tool = (new McpToolbox(['rentals' => $rentals]))->find('issue_units');

        $result = $tool->call(['rental_id' => 'r1', 'units' => [['number' => 'LS-0001'], ['number' => 'LS-0009']]], $this->context([ApiScope::RentalsWrite]));

        $this->assertSame([['issued_item_id' => 'is-1', 'number' => 'LS-0001', 'article' => 'Box']], $result['issued']);
        $this->assertSame('LS-0009', $result['failed'][0]['unit']);
        $this->assertStringContainsString('Zubehör', $result['failed'][0]['error']);
        $this->assertSame(1, $result['totals']['issued']);
        $this->assertSame('https://verleih.test/veranstaltungen/r1/ausgabe', $result['url']);
    }

    public function testReturnUnitsPassesTheFunctionTestResult(): void
    {
        $rentals = new class () {
            /** @var list<array<string, mixed>> */
            public array $bodies = [];

            public function returnUnit(ApiRequest $request): ApiResponse
            {
                $this->bodies[] = $request->body;
                $passed = $request->body['function_test_passed'];

                return ApiResponse::data(['id' => 'is1', 'inventory_number' => ['number' => 'LS-0001'], 'function_test_passed' => $passed, 'rma_created' => !$passed]);
            }

            public function issueStatus(ApiRequest $request): ApiResponse
            {
                return ApiResponse::data(['totals' => []]);
            }
        };
        $tool = (new McpToolbox(['rentals' => $rentals]))->find('return_units');

        $result = $tool->call(['rental_id' => 'r1', 'units' => [['number' => 'LS-0001'], ['number' => 'LS-0002', 'function_test_passed' => false]]], $this->context([ApiScope::RentalsWrite]));

        $this->assertTrue($rentals->bodies[0]['function_test_passed'], 'passed by default');
        $this->assertFalse($rentals->bodies[1]['function_test_passed']);
        $this->assertArrayNotHasKey('rma_created', $result['returned'][0]);
        $this->assertTrue($result['returned'][1]['rma_created']);
        $this->assertSame('https://verleih.test/veranstaltungen/r1/rueckgabe', $result['url']);
    }

    public function testConfirmItemChecksNeedsSomethingToConfirm(): void
    {
        $rentals = new class () {
            /** @var list<string> */
            public array $calls = [];

            public function confirmAccessories(ApiRequest $request): ApiResponse
            {
                $this->calls[] = 'accessories:' . $request->param('id');

                return ApiResponse::json(['ok' => true]);
            }

            public function confirmPreIssueChecks(ApiRequest $request): ApiResponse
            {
                $this->calls[] = 'checks:' . $request->param('id');

                return ApiResponse::json(['ok' => true]);
            }
        };
        $tool = (new McpToolbox(['rentals' => $rentals]))->find('confirm_item_checks');
        $context = $this->context([ApiScope::RentalsWrite]);

        $result = $tool->call(['rental_item_id' => 'ri1', 'accessories' => true], $context);
        $this->assertSame(['accessories:ri1'], $rentals->calls);
        $this->assertSame(['accessories'], $result['confirmed']);

        $this->expectException(McpToolError::class);
        $tool->call(['rental_item_id' => 'ri1'], $context);
    }

    public function testOnlyUndoIssueIsMarkedDestructive(): void
    {
        foreach ((new McpToolbox([]))->tools() as $name => $tool) {
            $this->assertSame($name === 'undo_issue', $tool->definition()['annotations']['destructiveHint'], $name);
        }
    }

    public function testCustomerOverviewOnlyContainsSectionsOfGrantedScopes(): void
    {
        $customers = new class () {
            public function show(ApiRequest $request): ApiResponse
            {
                return ApiResponse::data(['id' => $request->param('id'), 'display_name' => 'Erika Muster']);
            }
        };
        $rentals = new class () {
            /** @var array<string, mixed> */
            public array $query = [];

            public function index(ApiRequest $request): ApiResponse
            {
                $this->query = $request->query;

                return ApiResponse::json(['data' => [
                    ['id' => 'r1', 'event_name' => 'Alt', 'start_date' => '2026-10-01', 'end_date' => '2026-10-02'],
                    ['id' => 'r2', 'event_name' => 'Älter', 'start_date' => '2026-09-01', 'end_date' => '2026-09-01'],
                    ['id' => 'r3', 'event_name' => 'Bald', 'start_date' => '2026-12-20', 'end_date' => '2026-12-21'],
                ]]);
            }
        };
        $invoices = new class () {
            public function index(ApiRequest $request): ApiResponse
            {
                return ApiResponse::json(['data' => [
                    ['id' => 'i1', 'invoice_number' => 'R-1', 'status' => 'sent', 'due_date' => '2026-11-01'],
                    ['id' => 'i2', 'invoice_number' => 'R-2', 'status' => 'paid', 'due_date' => '2026-10-01'],
                ]]);
            }
        };
        $toolbox = new McpToolbox(['customers' => $customers, 'rentals' => $rentals, 'invoices' => $invoices], null, static fn () => new DateTimeImmutable('2026-12-03'));

        $result = $toolbox->find('get_customer_overview')->call(['customer_id' => 'c1', 'recent_events' => 1], $this->context([ApiScope::CustomersRead, ApiScope::RentalsRead, ApiScope::InvoicesRead]));

        $this->assertSame('c1', $rentals->query['customer_id']);
        $this->assertSame(['r3'], array_column($result['upcoming_events'], 'id'));
        $this->assertSame(['r1'], array_column($result['recent_events'], 'id'), 'most recent past event first, limited');
        $this->assertSame(3, $result['events_total']);
        $this->assertSame(['R-1'], array_column($result['unpaid_invoices'], 'invoice_number'));
        $this->assertTrue($result['unpaid_invoices'][0]['overdue']);
        $this->assertArrayNotHasKey('open_offers', $result, 'sales:read is missing');

        $minimal = $toolbox->find('get_customer_overview')->call(['customer_id' => 'c1'], $this->context([ApiScope::CustomersRead]));
        $this->assertSame(['customer'], array_keys($minimal));
    }

    // --- helpers -------------------------------------------------------------

    /** @return list<array{string, string}> [controller key, action] referenced via $this->api() */
    private function referencedActions(): array
    {
        preg_match_all("/\\\$this->api\\(\\\$ctx, '([a-z-]+)', '([A-Za-z]+)'/", (string) file_get_contents(self::SOURCE), $matches, PREG_SET_ORDER);
        $actions = array_map(static fn (array $m) => [$m[1], $m[2]], $matches);
        // Actions chosen at runtime via match().
        $dynamic = [
            'offers' => ['markSent', 'accept', 'decline', 'createOrderConfirmation', 'convertToRental', 'createInvoice'],
            'reports' => ['incomeExpense', 'revenueForecast', 'depreciation'],
            'finance' => ['markReceiptPaid', 'markReceiptOpen'],
        ];
        foreach ($dynamic as $key => $names) {
            foreach ($names as $name) {
                $actions[] = [$key, $name];
            }
        }

        return $actions;
    }

    /** @param list<ApiScope> $scopes */
    private function context(array $scopes): McpToolContext
    {
        return new McpToolContext(new ApiToken('t1', 'Claude', str_repeat('0', 64), '0000', null, true, null, new DateTimeImmutable(), $scopes, false, null, true), 'https://verleih.test');
    }

    private function inventoryNumber(string $id): \App\Domain\InventoryNumber\InventoryNumber
    {
        $reflection = new \ReflectionClass(\App\Domain\InventoryNumber\InventoryNumber::class);
        $instance = $reflection->newInstanceWithoutConstructor();
        $property = $reflection->getProperty('id');
        $property->setValue($instance, $id);

        return $instance;
    }
}
