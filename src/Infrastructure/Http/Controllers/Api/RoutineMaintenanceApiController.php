<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Controllers\Api;

use App\Application\Command\CommandBus;
use App\Application\Query\QueryBus;
use App\Application\RoutineMaintenance\RoutineMaintenanceService;
use App\Application\RoutineMaintenance\UnitMaintenanceState;
use App\Domain\InventoryNumber\InventoryNumber;
use App\Domain\InventoryNumber\InventoryNumberRepositoryInterface;
use App\Domain\RoutineMaintenance\CounterReading;
use App\Domain\RoutineMaintenance\RoutineMaintenanceConfigRepositoryInterface;
use App\Domain\User\UserRepositoryInterface;
use App\Infrastructure\Http\Api\ApiController;
use App\Infrastructure\Http\Api\ApiException;
use App\Infrastructure\Http\Api\ApiRequest;
use App\Infrastructure\Http\Api\ApiResponse;

/**
 * Routine maintenance (migration 208): due maintenances, the maintenance
 * state and hour counters of a unit (scope inventory:read) and recording of
 * counter readings (inventory:write). Templates and their assignment to
 * articles are only maintained in the web interface.
 */
final class RoutineMaintenanceApiController extends ApiController
{
    public function __construct(
        QueryBus $queries,
        CommandBus $commands,
        private readonly RoutineMaintenanceService $service,
        private readonly RoutineMaintenanceConfigRepositoryInterface $config,
        private readonly InventoryNumberRepositoryInterface $inventoryNumbers,
        private readonly ?UserRepositoryInterface $users = null,
    ) {
        parent::__construct($queries, $commands);
    }

    /** GET /routine-maintenance: due, in progress and due soon maintenances (all with ?all=1). */
    public function index(ApiRequest $request): ApiResponse
    {
        $all = in_array($request->query('all'), ['1', 'true'], true);

        return $this->listResponse($request, array_map(static fn (array $row) => [
            'inventory_number_id' => $row['inventoryNumberId'],
            'inventory_number' => $row['number'],
            'article_id' => $row['articleId'],
            'article_label' => $row['articleLabel'],
        ] + self::state($row['state']), $this->service->overview(null, !$all)));
    }

    /** GET /inventory-numbers/{id}/routine-maintenance: rules with state, hour counters with latest reading. */
    public function forInventoryNumber(ApiRequest $request): ApiResponse
    {
        $unit = $this->unit($request->param('id'));
        $latest = $this->service->latestReadings($unit);
        $settings = $this->service->settingsFor($unit);
        $counters = array_map(static fn ($counter) => [
            'id' => $counter->id,
            'name' => $counter->name,
            'required_on_return' => $counter->requiredOnReturn,
            'latest_reading' => isset($latest[$counter->id]) ? $latest[$counter->id]->value : null,
            'latest_recorded_at' => isset($latest[$counter->id]) ? $latest[$counter->id]->recordedAt->format(DATE_ATOM) : null,
        ], $this->config->countersForArticle($unit->articleId));

        return ApiResponse::data([
            'inventory_number_id' => $unit->id,
            'inventory_number' => $unit->number,
            'no_hour_meter' => $settings->noHourMeter,
            'fallback_rentals' => $settings->fallbackRentals,
            'fallback_months' => $settings->fallbackMonths,
            'hour_counters' => $counters,
            'maintenances' => array_map(self::state(...), $this->service->statesForUnit($unit)),
        ]);
    }

    /** GET /inventory-numbers/{id}/counter-readings: history of counter readings, newest first. */
    public function readings(ApiRequest $request): ApiResponse
    {
        $unit = $this->unit($request->param('id'));

        return $this->listResponse($request, array_map(self::reading(...), $this->service->history($unit)));
    }

    /**
     * POST /inventory-numbers/{id}/counter-readings {readings: [{counter_id,
     * value, reset}], confirm_implausible, note}: records readings outside a
     * return and checks the maintenance rules (creates RMAs for due ones).
     */
    public function storeReadings(ApiRequest $request): ApiResponse
    {
        $unit = $this->unit($request->param('id'));
        $input = self::readingInput($request->input('readings'));
        if ($input === []) {
            throw ApiException::badRequest('readings muss eine Liste aus {counter_id, value, reset} sein.');
        }
        $user = $request->token->userId !== null ? $this->users?->findById($request->token->userId) : null;
        $note = $request->input('note');
        $this->service->recordManual(
            $unit,
            $input,
            self::truthy($request->input('confirm_implausible', false)),
            $user?->id,
            $user?->displayName() ?? 'API: ' . $request->token->name,
            is_string($note) ? $note : null,
        );

        return $this->created([
            'readings' => array_map(self::reading(...), array_slice($this->service->history($unit), 0, count($input))),
            'notices' => $this->service->pullNotices(),
            'maintenances' => array_map(self::state(...), $this->service->statesForUnit($unit)),
        ]);
    }

    /**
     * Counter readings of a request body: a list of {counter_id, value, reset}
     * or an object counter id => value.
     *
     * @return array<string, array{value: string, reset: bool}>
     */
    public static function readingInput(mixed $raw): array
    {
        if (!is_array($raw)) {
            return [];
        }
        $input = [];
        foreach ($raw as $key => $entry) {
            if (is_array($entry)) {
                $counterId = (string) ($entry['counter_id'] ?? '');
                $value = $entry['value'] ?? null;
                $reset = self::truthy($entry['reset'] ?? false);
            } else {
                $counterId = (string) $key;
                $value = $entry;
                $reset = false;
            }
            if ($counterId !== '' && (is_int($value) || is_float($value) || is_string($value))) {
                $input[$counterId] = ['value' => (string) $value, 'reset' => $reset];
            }
        }

        return $input;
    }

    public static function truthy(mixed $value): bool
    {
        return in_array($value, [true, 1, '1', 'true', 'yes', 'ja'], true);
    }

    private function unit(string $id): InventoryNumber
    {
        return $this->inventoryNumbers->findById($id) ?? throw ApiException::notFound('Inventurnummer wurde nicht gefunden.');
    }

    /** @return array<string, mixed> */
    private static function state(UnitMaintenanceState $state): array
    {
        $thresholds = $state->progress->thresholds;

        return [
            'template_id' => $state->template->id,
            'template' => $state->template->name,
            'status' => $state->status()->value,
            'interval_hours' => $thresholds->hours,
            'interval_rentals' => $thresholds->rentals,
            'interval_months' => $thresholds->months,
            'counter_id' => $state->counter?->id,
            'hours_used' => $state->progress->hoursUsed,
            'rentals' => $state->progress->rentals,
            'due_date' => $state->progress->dueDate?->format('Y-m-d'),
            'cycle_started_at' => $state->cycleStart->format(DATE_ATOM),
            'open_rma_id' => $state->openRma?->rmaId,
            'on_due' => $state->template->onDue->value,
            'uses_fallback' => $state->usesFallback,
        ];
    }

    /** @return array<string, mixed> */
    private static function reading(CounterReading $reading): array
    {
        return [
            'id' => $reading->id,
            'counter_id' => $reading->counterId,
            'value' => $reading->value,
            'reset' => $reading->isReset,
            'source' => $reading->source->value,
            'rental_id' => $reading->rentalId,
            'issued_item_id' => $reading->issuedItemId,
            'rma_id' => $reading->rmaId,
            'recorded_by' => $reading->userName,
            'note' => $reading->note,
            'recorded_at' => $reading->recordedAt->format(DATE_ATOM),
        ];
    }
}
