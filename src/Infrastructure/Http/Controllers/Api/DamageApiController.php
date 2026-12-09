<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Controllers\Api;

use App\Application\Command\CommandBus;
use App\Application\Damage\Command\ReportDamage;
use App\Application\Query\QueryBus;
use App\Domain\Damage\Damage;
use App\Domain\Damage\DamageFilter;
use App\Domain\Damage\DamageLiability;
use App\Domain\Damage\DamageRepositoryInterface;
use App\Domain\Damage\DamageStatus;
use App\Domain\Exception\ValidationException;
use App\Domain\InventoryNumber\InventoryNumberRepositoryInterface;
use App\Domain\Rental\RentalRepositoryInterface;
use App\Infrastructure\Http\Api\ApiController;
use App\Infrastructure\Http\Api\ApiException;
use App\Infrastructure\Http\Api\ApiRequest;
use App\Infrastructure\Http\Api\ApiResponse;
use App\Infrastructure\Http\Api\Normalizer;

/**
 * Damages (migration 192): /api/v1/damages and the damages of an event —
 * scope rentals:read; reporting a damage needs rentals:write. Assessing,
 * billing and closing damages stay in the web interface.
 */
final class DamageApiController extends ApiController
{
    public function __construct(
        QueryBus $queries,
        CommandBus $commands,
        private readonly DamageRepositoryInterface $damages,
        private readonly InventoryNumberRepositoryInterface $inventoryNumbers,
        private readonly RentalRepositoryInterface $rentals,
    ) {
        parent::__construct($queries, $commands);
    }

    /** Damages, newest first (max. 500), filterable by status, open, liability, rental_id and inventory_number_id. */
    public function index(ApiRequest $request): ApiResponse
    {
        $status = $request->query('status');
        $liability = $request->query('liability');
        $filter = new DamageFilter(
            status: $status !== null && $status !== '' ? (DamageStatus::tryFrom($status) ?? throw ApiException::badRequest('Unbekannter Status.')) : null,
            openOnly: in_array($request->query('open'), ['1', 'true', 'yes'], true),
            liability: $liability !== null && $liability !== '' ? (DamageLiability::tryFrom($liability) ?? throw ApiException::badRequest('Unbekannte Haftung.')) : null,
            rentalId: self::blankToNull($request->query('rental_id')),
            inventoryNumberId: self::blankToNull($request->query('inventory_number_id')),
        );

        return $this->listResponse($request, array_map($this->resource(...), $this->damages->search($filter, self::MAX_PAGE_SIZE, 0)));
    }

    public function show(ApiRequest $request): ApiResponse
    {
        return ApiResponse::data($this->resource($this->damageOrFail($request->param('id'))));
    }

    /** GET /rentals/{id}/damages */
    public function forRental(ApiRequest $request): ApiResponse
    {
        $rental = $this->rentals->findById($request->param('id')) ?? throw ApiException::notFound('Veranstaltung wurde nicht gefunden.');

        return $this->listResponse($request, array_map($this->resource(...), $this->damages->findByRental($rental->id)));
    }

    /** POST /damages — reports a damage (status "gemeldet"); the unit may be given by its number. */
    public function store(ApiRequest $request): ApiResponse
    {
        $overrides = ['reportedByUserId' => null, 'reportedByName' => 'API: ' . $request->token->name];
        $number = trim((string) $request->input('number', ''));
        if ($number !== '' && trim((string) $request->input('inventory_number_id', '')) === '') {
            $unit = $this->inventoryNumbers->findByNumber($number)
                ?? throw new ValidationException(['number' => 'Diese Inventurnummer gibt es nicht.']);
            $overrides['inventoryNumberId'] = $unit->id;
        }
        $id = (string) $this->run(ReportDamage::class, $request, $overrides, aliases: ['block_unit' => 'blocksUnit']);

        return $this->created($this->resource($this->damageOrFail($id)));
    }

    private function damageOrFail(string $id): Damage
    {
        return $this->damages->findById($id) ?? throw ApiException::notFound('Schaden wurde nicht gefunden.');
    }

    /** @return array<string, mixed> */
    private function resource(Damage $damage): array
    {
        $unit = $damage->inventoryNumberId !== null ? $this->inventoryNumbers->findById($damage->inventoryNumberId) : null;

        return Normalizer::normalize($damage) + [
            'inventory_number' => $unit?->number,
            'status_label' => $damage->status->label(),
            'liability_label' => $damage->liability->label(),
            'billable_amount' => $damage->billableAmount(),
        ];
    }

    private static function blankToNull(?string $value): ?string
    {
        return $value !== null && trim($value) !== '' ? trim($value) : null;
    }
}
