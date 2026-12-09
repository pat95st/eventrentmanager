<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Controllers;

use App\Application\Command\CommandBus;
use App\Application\Command\CommandInterface;
use App\Application\Deposit\Command\CreateDepositPaymentLink;
use App\Application\Deposit\Command\OffsetDeposit;
use App\Application\Deposit\Command\RecordDepositTransaction;
use App\Application\Deposit\Command\RefundDepositOnlinePayment;
use App\Application\Deposit\Command\ReleaseDepositAuthorization;
use App\Application\Deposit\Command\ReverseDepositTransaction;
use App\Application\Deposit\Command\SetDepositAmount;
use App\Application\Deposit\DepositService;
use App\Application\Deposit\DepositStatus;
use App\Application\Deposit\DepositUrlBuilder;
use App\Application\Deposit\Query\DepositDetail;
use App\Application\Deposit\Query\GetDeposit;
use App\Application\Deposit\Query\ListDeposits;
use App\Application\Query\QueryBus;
use App\Domain\Customer\CustomerRepositoryInterface;
use App\Domain\Deposit\DepositOnlinePaymentRepositoryInterface;
use App\Domain\Deposit\DepositRepositoryInterface;
use App\Domain\Deposit\DepositTransactionRepositoryInterface;
use App\Domain\Exception\NotFoundException;
use App\Domain\Exception\ValidationException;
use App\Domain\Rental\RentalRepositoryInterface;
use App\Domain\Settings\CompanySettingsRepositoryInterface;
use App\Domain\User\Permission;
use App\Infrastructure\Http\Auth\CurrentUser;
use App\Infrastructure\Http\Flash;
use App\Infrastructure\Http\Origin;
use App\Infrastructure\Http\Request;
use App\Infrastructure\Http\Response;
use App\Infrastructure\Http\View;
use App\Infrastructure\Pdf\DepositReceiptPdfGenerator;

/**
 * Deposits (migration 193): list, deposit page of an event, bookings,
 * offset, payment link, online deposits and receipts. Collecting a deposit
 * and the payment link need "Ausgabe und Rücknahme" or "Kautionen und
 * Schäden"; refunds, offsets, manual amounts, reversals and online actions
 * only "Kautionen und Schäden" (see canManage()).
 */
final class DepositController
{
    public function __construct(
        private readonly CommandBus $commands,
        private readonly QueryBus $queries,
        private readonly RentalRepositoryInterface $rentals,
        private readonly CustomerRepositoryInterface $customers,
        private readonly DepositRepositoryInterface $deposits,
        private readonly DepositTransactionRepositoryInterface $transactions,
        private readonly DepositOnlinePaymentRepositoryInterface $onlinePayments,
        private readonly DepositService $service,
        private readonly DepositUrlBuilder $urls,
        private readonly CompanySettingsRepositoryInterface $companySettings,
        private readonly DepositReceiptPdfGenerator $receipts,
    ) {
    }

    public function index(Request $request): void
    {
        $status = DepositStatus::tryFrom((string) $request->query('status', ''));
        $overviews = $this->queries->ask(new ListDeposits($status?->value));
        $customerNames = [];
        foreach ($overviews as $overview) {
            $customerId = $overview->rental->customerId;
            $customerNames[$customerId] ??= $this->customers->findById($customerId)?->displayName();
        }
        echo View::page('deposits/index', [
            'overviews' => $overviews,
            'customerNames' => $customerNames,
            'selectedStatus' => $status,
        ], activeNav: 'deposits', title: 'Kautionen');
    }

    public function show(Request $request): void
    {
        try {
            $detail = $this->queries->ask(new GetDeposit($request->param('id')));
        } catch (NotFoundException $e) {
            Response::notFound($e->getMessage());

            return;
        }
        assert($detail instanceof DepositDetail);
        $rental = $detail->overview->rental;
        $token = $detail->overview->deposit?->paymentToken;
        $paymentUrl = null;
        if ($token !== null) {
            try {
                $paymentUrl = $this->urls->pageUrl($token, Origin::current());
            } catch (ValidationException) {
                $paymentUrl = null;
            }
        }
        $customer = $this->customers->findById($rental->customerId);

        echo View::page('deposits/show', [
            'detail' => $detail,
            'customer' => $customer,
            'paymentUrl' => $paymentUrl,
            'receiptId' => preg_match('/^[0-9a-f-]{36}$/', (string) $request->query('beleg', '')) === 1 ? (string) $request->query('beleg') : null,
            'canManage' => $this->canManage(),
        ], activeNav: 'rentals', title: 'Kaution · ' . $rental->eventName);
    }

    public function collect(Request $request): void
    {
        $this->record($request, 'collected', 'Die Kaution wurde als kassiert erfasst.');
    }

    public function refund(Request $request): void
    {
        if (!$this->requireManage()) {
            return;
        }
        $this->record($request, 'refunded', 'Die Erstattung wurde erfasst.');
    }

    public function setAmount(Request $request): void
    {
        if (!$this->requireManage()) {
            return;
        }
        $id = $request->param('id');
        $this->run(new SetDepositAmount($id, $request->input('amount'), $request->input('reason')), 'Der Kautionsbetrag wurde gespeichert.');
        Response::redirect($this->path($id));
    }

    public function offset(Request $request): void
    {
        if (!$this->requireManage()) {
            return;
        }
        $id = $request->param('id');
        $user = CurrentUser::get();
        $pool = (string) $request->input('pool', '');
        $this->run(new OffsetDeposit(
            rentalId: $id,
            invoiceId: (string) $request->input('invoice_id', ''),
            amount: $request->input('amount'),
            onlinePaymentId: $pool !== '' && $pool !== 'manual' ? $pool : null,
            note: $request->input('note'),
            userId: $user?->id,
            userName: $user?->displayName(),
        ), 'Die Kaution wurde mit der Schadensabrechnung verrechnet.');
        Response::redirect($this->path($id));
    }

    public function paymentLink(Request $request): void
    {
        $id = $request->param('id');
        $this->run(new CreateDepositPaymentLink($id, $request->input('renew') === '1'), 'Der Zahlungslink ist bereit. Senden Sie ihn dem Kunden.');
        Response::redirect($this->path($id));
    }

    public function reverse(Request $request): void
    {
        if (!$this->requireManage()) {
            return;
        }
        $transaction = $this->transactions->findById($request->param('id'));
        if ($transaction === null) {
            Response::notFound('Die Buchung wurde nicht gefunden.');

            return;
        }
        $user = CurrentUser::get();
        $this->run(new ReverseDepositTransaction($transaction->id, $request->input('note'), $user?->id, $user?->displayName()), 'Die Buchung wurde storniert.');
        Response::redirect($this->pathForDeposit($transaction->depositId));
    }

    public function releaseOnline(Request $request): void
    {
        if (!$this->requireManage()) {
            return;
        }
        $payment = $this->onlinePayments->findById($request->param('id'));
        if ($payment === null) {
            Response::notFound('Die Online-Kaution wurde nicht gefunden.');

            return;
        }
        $user = CurrentUser::get();
        $this->run(new ReleaseDepositAuthorization($payment->id, $user?->id, $user?->displayName()), 'Die PayPal-Vorautorisierung wurde freigegeben.');
        Response::redirect($this->pathForDeposit($payment->depositId));
    }

    public function refundOnline(Request $request): void
    {
        if (!$this->requireManage()) {
            return;
        }
        $payment = $this->onlinePayments->findById($request->param('id'));
        if ($payment === null) {
            Response::notFound('Die Online-Kaution wurde nicht gefunden.');

            return;
        }
        $user = CurrentUser::get();
        $this->run(new RefundDepositOnlinePayment($payment->id, $request->input('amount'), $user?->id, $user?->displayName()), 'Die Kaution wurde über den Zahlungsanbieter erstattet.');
        Response::redirect($this->pathForDeposit($payment->depositId));
    }

    public function receipt(Request $request): void
    {
        $transaction = $this->transactions->findById($request->param('id'));
        $deposit = $transaction !== null ? $this->deposits->findById($transaction->depositId) : null;
        $rental = $deposit !== null ? $this->rentals->findById($deposit->rentalId) : null;
        if ($transaction === null || $rental === null) {
            Response::notFound('Die Buchung wurde nicht gefunden.');

            return;
        }
        $pdf = $this->receipts->generate(
            $this->service->overview($rental),
            $transaction,
            $this->customers->findById($rental->customerId),
            $this->companySettings->get(),
        );
        $name = 'Kaution-' . $transaction->bookedOn->format('Y-m-d') . '-' . substr($transaction->id, 0, 8) . '.pdf';
        Response::raw($pdf, 200, 'application/pdf', ['Content-Disposition' => 'inline; filename="' . $name . '"']);
    }

    private function record(Request $request, string $type, string $success): void
    {
        $id = $request->param('id');
        $user = CurrentUser::get();
        try {
            $transactionId = (string) $this->commands->dispatch(new RecordDepositTransaction(
                rentalId: $id,
                type: $type,
                amount: $request->input('amount'),
                method: (string) $request->input('method', ''),
                bookedOn: $request->input('booked_on'),
                reference: $request->input('reference'),
                note: $request->input('note'),
                userId: $user?->id,
                userName: $user?->displayName(),
            ));
            Flash::success($success);
            Response::redirect($this->path($id) . '?beleg=' . rawurlencode($transactionId));

            return;
        } catch (ValidationException $e) {
            Flash::error(implode(' ', $e->errors()));
        } catch (NotFoundException $e) {
            Response::notFound($e->getMessage());

            return;
        }
        Response::redirect($this->path($id));
    }

    private function run(CommandInterface $command, string $success): void
    {
        try {
            $this->commands->dispatch($command);
            Flash::success($success);
        } catch (ValidationException $e) {
            Flash::error(implode(' ', $e->errors()));
        } catch (NotFoundException $e) {
            Flash::error($e->getMessage());
        }
    }

    private function path(string $rentalId): string
    {
        return '/veranstaltungen/' . rawurlencode($rentalId) . '/kaution';
    }

    private function pathForDeposit(string $depositId): string
    {
        $deposit = $this->deposits->findById($depositId);

        return $deposit !== null ? $this->path($deposit->rentalId) : '/kautionen';
    }

    private function canManage(): bool
    {
        return CurrentUser::get()?->has(Permission::KautionenSchaeden) ?? false;
    }

    private function requireManage(): bool
    {
        if ($this->canManage()) {
            return true;
        }
        http_response_code(403);
        echo View::page('errors/403', [], title: 'Keine Berechtigung');

        return false;
    }
}
