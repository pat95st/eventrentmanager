<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Controllers\Api;

use App\Application\Article\Query\GetInventoryNumberContext;
use App\Application\Command\CommandBus;
use App\Application\Inspection\InspectionService;
use App\Application\Inspection\InspectionStatusService;
use App\Application\Inspection\RecordInspectionInput;
use App\Application\Query\QueryBus;
use App\Domain\Inspection\Inspection;
use App\Domain\Inspection\InspectionField;
use App\Domain\Inspection\InspectionProviderRepositoryInterface;
use App\Domain\Inspection\InspectionRegulationRepositoryInterface;
use App\Domain\Inspection\InspectionRepositoryInterface;
use App\Domain\Inspection\InspectionType;
use App\Domain\Inspection\InspectionTypeRepositoryInterface;
use App\Infrastructure\Http\Api\ApiController;
use App\Infrastructure\Http\Api\ApiException;
use App\Infrastructure\Http\Api\ApiRequest;
use App\Infrastructure\Http\Api\ApiResponse;
use App\Infrastructure\Http\Api\CommandFactory;
use App\Infrastructure\Http\Api\Normalizer;
use DateTimeImmutable;

/**
 * Inspections (migration 190): /api/v1/inspections, /inspection-types,
 * /inspection-regulations, /inspection-providers and the inspections of an
 * inventory number — scope inventory:read; recording needs inventory:write.
 * The former /electrical-inspections endpoints stay as deprecated aliases
 * (see InventoryApiController).
 */
final class InspectionApiController extends ApiController
{
    public function __construct(
        QueryBus $queries,
        CommandBus $commands,
        private readonly InspectionService $service,
        private readonly InspectionStatusService $status,
        private readonly InspectionRepositoryInterface $inspections,
        private readonly InspectionTypeRepositoryInterface $types,
        private readonly InspectionRegulationRepositoryInterface $regulations,
        private readonly InspectionProviderRepositoryInterface $providers,
    ) {
        parent::__construct($queries, $commands);
    }

    public function types(ApiRequest $request): ApiResponse
    {
        return $this->listResponse($request, array_map(self::typeData(...), $this->types->findAll()));
    }

    public function type(ApiRequest $request): ApiResponse
    {
        $type = $this->types->findById($request->param('id')) ?? throw ApiException::notFound('Prüfungstyp wurde nicht gefunden.');

        return ApiResponse::data(self::typeData($type));
    }

    public function regulations(ApiRequest $request): ApiResponse
    {
        return $this->listResponse($request, Normalizer::list($this->regulations->findAll()));
    }

    public function providers(ApiRequest $request): ApiResponse
    {
        return $this->listResponse($request, Normalizer::list($this->providers->findAll()));
    }

    /** Most recent inspections (max. 500), optionally filtered by inspection_type_id. */
    public function index(ApiRequest $request): ApiResponse
    {
        $typeId = $request->query('inspection_type_id');
        $rows = $this->inspections->findRecent(self::MAX_PAGE_SIZE, $typeId !== null && $typeId !== '' ? $typeId : null);

        return $this->listResponse($request, array_map(static fn (array $row) => self::inspection($row['inspection']) + [
            'inventory_number' => $row['inventoryNumber'],
            'article_label' => $row['articleLabel'],
        ], $rows));
    }

    public function show(ApiRequest $request): ApiResponse
    {
        $inspection = $this->inspections->findById($request->param('id')) ?? throw ApiException::notFound('Prüfung wurde nicht gefunden.');

        return ApiResponse::data(self::inspection($inspection));
    }

    /** Inspections of a unit, newest first; meta.status holds the state per assigned type. */
    public function forInventoryNumber(ApiRequest $request): ApiResponse
    {
        $context = $this->ask(new GetInventoryNumberContext($request->param('id')));
        $unitId = $context->inventoryNumber->id;
        $states = $this->status->statesForUnits([$unitId => $context->article->id], new DateTimeImmutable('today'))[$unitId] ?? [];

        return $this->listResponse(
            $request,
            array_map(self::inspection(...), $this->inspections->findByInventoryNumber($unitId)),
            ['status' => array_map(static fn ($state) => [
                'inspection_type_id' => $state->type->id,
                'inspection_type' => $state->type->name,
                'status' => $state->status->value,
                'interval_months' => $state->intervalMonths,
                'due_date' => $state->dueDate()?->format('Y-m-d'),
                'last_inspected_at' => $state->latest?->inspectedAt->format('Y-m-d'),
                'blocked' => $state->blocksIssue(),
            ], $states)],
        );
    }

    /** POST /inventory-numbers/{id}/inspections — scope inventory:write. */
    public function store(ApiRequest $request): ApiResponse
    {
        $this->ask(new GetInventoryNumberContext($request->param('id')));
        $body = $request->body;
        if (isset($body['values']) && !is_array($body['values'])) {
            throw ApiException::badRequest('values muss ein Objekt aus Prüfwert-ID und Wert sein.');
        }
        /** @var RecordInspectionInput $input */
        $input = CommandFactory::create(RecordInspectionInput::class, $body, ['inventoryNumberId' => $request->param('id')]);
        $values = [];
        foreach ((array) ($body['values'] ?? []) as $fieldId => $value) {
            $values[(string) $fieldId] = is_bool($value) ? ($value ? '1' : '0') : (is_scalar($value) ? (string) $value : null);
        }
        $input = new RecordInspectionInput(
            inventoryNumberId: $input->inventoryNumberId,
            inspectionTypeId: $input->inspectionTypeId,
            inspectedAt: $input->inspectedAt,
            intervalMonths: $input->intervalMonths,
            passed: $input->passed,
            overrideReason: $input->overrideReason,
            providerId: $input->providerId,
            inspectorName: $input->inspectorName,
            notes: $input->notes,
            values: $values,
        );
        $id = $this->service->record($input, null);
        $inspection = $this->inspections->findById($id) ?? throw ApiException::notFound('Prüfung wurde nicht gefunden.');

        return $this->created(self::inspection($inspection));
    }

    /** @return array<string, mixed> */
    private static function inspection(Inspection $inspection): array
    {
        return Normalizer::normalize($inspection) + [
            'valid_until' => $inspection->validUntil()?->format('Y-m-d'),
            'violations' => $inspection->violations(),
        ];
    }

    /** @return array<string, mixed> */
    private static function typeData(InspectionType $type): array
    {
        return [
            'id' => $type->id,
            'system_key' => $type->systemKey,
            'name' => $type->name,
            'description' => $type->description,
            'interval_months' => $type->intervalMonths,
            'due_soon_days' => $type->dueSoonDays,
            'on_fail_block' => $type->onFailBlock,
            'on_fail_create_rma' => $type->onFailCreateRma,
            'on_fail_rma_kind' => $type->onFailRmaKind?->value,
            'on_fail_notify' => $type->onFailNotify,
            'on_expired' => $type->onExpired->value,
            'is_active' => $type->isActive,
            'regulation_ids' => $type->regulationIds,
            'right_ids' => $type->rightIds,
            'fields' => array_map(static fn (InspectionField $field) => [
                'id' => $field->id,
                'label' => $field->label,
                'field_type' => $field->fieldType->value,
                'unit' => $field->unit,
                'min_value' => $field->minValue,
                'max_value' => $field->maxValue,
                'expected_bool' => $field->expectedBool,
                'protection_classes' => array_map(static fn ($c) => $c->value, $field->protectionClasses),
                'class_limits' => (object) $field->classLimits,
                'is_required' => $field->isRequired,
                'is_active' => $field->isActive,
                'sort_order' => $field->sortOrder,
            ], $type->fields),
        ];
    }
}
