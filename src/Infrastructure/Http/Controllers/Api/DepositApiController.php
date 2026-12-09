<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Controllers\Api;

use App\Application\Command\CommandBus;
use App\Application\Deposit\DepositOverview;
use App\Application\Deposit\DepositService;
use App\Application\Deposit\DepositStatus;
use App\Application\Deposit\Query\ListDeposits;
use App\Application\Query\QueryBus;
use App\Domain\Deposit\Money;
use App\Domain\Rental\RentalRepositoryInterface;
use App\Infrastructure\Http\Api\ApiController;
use App\Infrastructure\Http\Api\ApiException;
use App\Infrastructure\Http\Api\ApiRequest;
use App\Infrastructure\Http\Api\ApiResponse;

/**
 * Deposits (migration 193), read only: /api/v1/deposits and the deposit of
 * an event — scope rentals:read. Bookings, offsets and refunds stay in the
 * web interface.
 */
final class DepositApiController extends ApiController
{
    public function __construct(
        QueryBus $queries,
        CommandBus $commands,
        private readonly RentalRepositoryInterface $rentals,
        private readonly DepositService $service,
    ) {
        parent::__construct($queries, $commands);
    }

    /** Events with a deposit (last 90 / next 180 days plus every deposit still held), filterable by status. */
    public function index(ApiRequest $request): ApiResponse
    {
        $status = $request->query('status');
        if ($status !== null && $status !== '' && DepositStatus::tryFrom($status) === null) {
            throw ApiException::badRequest('Unbekannter Status.');
        }
        /** @var DepositOverview[] $overviews */
        $overviews = $this->queries->ask(new ListDeposits($status !== null && $status !== '' ? $status : null));

        return $this->listResponse($request, array_map(fn (DepositOverview $o) => $this->summary($o), $overviews));
    }

    /** GET /rentals/{id}/deposit — amount, status, ledger and online deposits of one event. */
    public function forRental(ApiRequest $request): ApiResponse
    {
        $rental = $this->rentals->findById($request->param('id')) ?? throw ApiException::notFound('Veranstaltung wurde nicht gefunden.');
        $overview = $this->service->overview($rental);
        $ledger = $overview->ledger;

        return ApiResponse::data($this->summary($overview) + [
            'manual_amount' => $overview->deposit?->amountOverride,
            'manual_amount_reason' => $overview->deposit?->overrideReason,
            'transactions' => array_map(static fn ($t) => [
                'id' => $t->id,
                'type' => $t->type->value,
                'type_label' => $t->type->label(),
                'amount' => $t->amount,
                'method' => $t->method?->value,
                'booked_on' => $t->bookedOn->format('Y-m-d'),
                'invoice_id' => $t->invoiceId,
                'online_payment_id' => $t->onlinePaymentId,
                'reverses_id' => $t->reversesId,
                'reversed' => $ledger->isReversed($t->id),
                'reference' => $t->reference,
                'note' => $t->note,
                'created_by' => $t->createdByName,
            ], $ledger->transactions()),
            'online_payments' => array_map(static fn ($p) => [
                'id' => $p->id,
                'provider' => $p->provider->value,
                'status' => $p->status->value,
                'amount' => $p->amount,
                'currency' => $p->currency,
                'remaining_amount' => Money::fromCents($ledger->remainingOf($p)),
                'expires_at' => $p->expiresAt?->format(DATE_ATOM),
                'created_at' => $p->createdAt->format(DATE_ATOM),
            ], $overview->onlinePayments),
        ]);
    }

    /** @return array<string, mixed> */
    private function summary(DepositOverview $overview): array
    {
        $rental = $overview->rental;
        $status = $overview->status();

        return [
            'rental_id' => $rental->id,
            'event_name' => $rental->eventName,
            'customer_id' => $rental->customerId,
            'start_date' => $rental->startDate->format('Y-m-d'),
            'end_date' => $rental->endDate->format('Y-m-d'),
            'required_amount' => Money::fromCents($overview->requirement->cents),
            'required_source' => $overview->requirement->source->value,
            'secured_amount' => Money::fromCents($overview->securedCents()),
            'outstanding_amount' => Money::fromCents($overview->outstandingCents()),
            'status' => $status->value,
            'status_label' => $status->label(),
            'material_returned' => $overview->materialReturned,
        ];
    }
}
