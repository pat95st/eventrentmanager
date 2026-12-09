<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Controllers;

use App\Application\Command\CommandBus;
use App\Application\Deposit\Command\CancelDepositOnlinePayment;
use App\Application\Deposit\Command\ConfirmDepositOnlinePayment;
use App\Application\Deposit\Command\StartDepositOnlinePayment;
use App\Application\Deposit\DepositService;
use App\Domain\Customer\CustomerRepositoryInterface;
use App\Domain\Deposit\DepositOnlinePayment;
use App\Domain\Deposit\DepositOnlinePaymentStatus;
use App\Domain\Deposit\DepositRepositoryInterface;
use App\Domain\Exception\ConflictException;
use App\Domain\Exception\NotFoundException;
use App\Domain\Exception\ValidationException;
use App\Domain\OnlinePayment\OnlinePaymentProvider;
use App\Domain\OnlinePayment\OnlinePaymentSettingsRepositoryInterface;
use App\Domain\Rental\RentalRepositoryInterface;
use App\Domain\Settings\CompanySettingsRepositoryInterface;
use App\Infrastructure\Http\Flash;
use App\Infrastructure\Http\Origin;
use App\Infrastructure\Http\Request;
use App\Infrastructure\Http\Response;
use App\Infrastructure\Http\View;

/**
 * Public (not logged in!) deposit payment page /kaution/{token} (migration
 * 193), the return/cancel targets of PayPal and SumUp and the SumUp webhook
 * for deposits. Same structure as InvoicePaymentController.
 */
final class DepositPaymentController
{
    public function __construct(
        private readonly CommandBus $commands,
        private readonly DepositRepositoryInterface $deposits,
        private readonly RentalRepositoryInterface $rentals,
        private readonly CustomerRepositoryInterface $customers,
        private readonly DepositService $service,
        private readonly OnlinePaymentSettingsRepositoryInterface $onlineSettings,
        private readonly CompanySettingsRepositoryInterface $companySettings,
    ) {
    }

    public function show(Request $request): void
    {
        $token = $request->param('token');
        $deposit = $this->deposits->findByPaymentToken($token);
        $rental = $deposit !== null ? $this->rentals->findById($deposit->rentalId) : null;
        if ($deposit === null || $rental === null) {
            $this->unavailable();

            return;
        }
        $settings = $this->onlineSettings->get();
        $notice = $request->query('hinweis');

        echo View::render('public/deposit-payment', [
            'token' => $token,
            'overview' => $this->service->overview($rental),
            'customerName' => $this->customers->findById($rental->customerId)?->displayName(),
            'companyName' => trim((string) $this->companySettings->get()->name),
            'providers' => $settings->usableProviders(),
            'currency' => $settings->currency,
            'notice' => is_string($notice) ? $notice : null,
        ]);
    }

    public function start(Request $request): void
    {
        $token = $request->param('token');
        $provider = OnlinePaymentProvider::tryFrom($request->param('provider'));
        if ($provider === null) {
            $this->unavailable();

            return;
        }
        try {
            $redirectUrl = $this->commands->dispatch(new StartDepositOnlinePayment($token, $provider, Origin::current()));
        } catch (NotFoundException) {
            $this->unavailable();

            return;
        } catch (ConflictException | ValidationException $e) {
            Flash::error($e instanceof ValidationException ? implode(' ', $e->errors()) : $e->getMessage());
            Response::redirect($this->pagePath($token));

            return;
        }
        Response::redirect((string) $redirectUrl);
    }

    public function returnFromProvider(Request $request): void
    {
        $token = $request->param('token');
        $provider = OnlinePaymentProvider::tryFrom($request->param('provider'));
        $paymentId = (string) $request->query('zahlung', '');
        if ($provider === null || $paymentId === '') {
            Response::redirect($this->pagePath($token));

            return;
        }
        // PayPal appends ?token=<order id>; it has to match the stored order.
        $reference = $provider === OnlinePaymentProvider::PayPal ? $request->query('token') : null;
        try {
            /** @var DepositOnlinePayment $payment */
            $payment = $this->commands->dispatch(ConfirmDepositOnlinePayment::byPaymentId($paymentId, $reference !== null ? $provider : null, $reference));
        } catch (NotFoundException) {
            Response::redirect($this->pagePath($token));

            return;
        }
        $notice = match ($payment->status) {
            DepositOnlinePaymentStatus::Authorized => 'vorautorisiert',
            DepositOnlinePaymentStatus::Completed, DepositOnlinePaymentStatus::Closed => 'bezahlt',
            DepositOnlinePaymentStatus::Pending => 'in-bearbeitung',
            DepositOnlinePaymentStatus::Cancelled => 'abgebrochen',
            DepositOnlinePaymentStatus::Failed => 'fehlgeschlagen',
        };
        Response::redirect($this->pagePath($token) . '?hinweis=' . $notice);
    }

    public function cancel(Request $request): void
    {
        $token = $request->param('token');
        $paymentId = (string) $request->query('zahlung', '');
        if ($paymentId !== '') {
            $this->commands->dispatch(new CancelDepositOnlinePayment($token, $paymentId));
        }
        Response::redirect($this->pagePath($token) . '?hinweis=abgebrochen');
    }

    /** POST /api/payments/sumup/deposit-webhook — only triggers a status lookup at SumUp, see InvoicePaymentController::sumUpWebhook(). */
    public function sumUpWebhook(Request $request): void
    {
        $payload = json_decode((string) file_get_contents('php://input'), true);
        $checkoutId = is_array($payload) && is_string($payload['id'] ?? null) ? $payload['id'] : null;
        if ($checkoutId !== null && $checkoutId !== '' && strlen($checkoutId) <= 100) {
            try {
                $this->commands->dispatch(ConfirmDepositOnlinePayment::byProviderReference(OnlinePaymentProvider::SumUp, $checkoutId));
            } catch (NotFoundException) {
                // Not one of our deposit checkouts — ignore.
            }
        }
        Response::json(['ok' => true]);
    }

    private function pagePath(string $token): string
    {
        return '/kaution/' . rawurlencode($token);
    }

    private function unavailable(): void
    {
        http_response_code(404);
        echo View::render('public/invoice-payment-unavailable');
    }
}
