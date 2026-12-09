<?php

declare(strict_types=1);

namespace App\Application\Deposit\Command;

use App\Application\Command\CommandHandlerInterface;
use App\Application\Command\CommandInterface;
use App\Application\Deposit\DepositCheckoutRequest;
use App\Application\Deposit\DepositPaymentGatewayRegistry;
use App\Application\Deposit\DepositService;
use App\Application\Deposit\DepositUrlBuilder;
use App\Application\OnlinePayment\PaymentGatewayException;
use App\Domain\Deposit\DepositOnlinePayment;
use App\Domain\Deposit\DepositOnlinePaymentRepositoryInterface;
use App\Domain\Deposit\DepositOnlinePaymentStatus;
use App\Domain\Deposit\DepositRepositoryInterface;
use App\Domain\Deposit\Money;
use App\Domain\Exception\ConflictException;
use App\Domain\Exception\NotFoundException;
use App\Domain\Exception\ValidationException;
use App\Domain\OnlinePayment\OnlinePaymentSettingsRepositoryInterface;
use App\Domain\Rental\RentalRepositoryInterface;
use App\Domain\Settings\CompanySettingsRepositoryInterface;
use App\Shared\Uuid;
use DateTimeImmutable;

/** The amount is always the outstanding deposit computed server-side. */
final class StartDepositOnlinePaymentHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly DepositRepositoryInterface $deposits,
        private readonly RentalRepositoryInterface $rentals,
        private readonly DepositService $service,
        private readonly OnlinePaymentSettingsRepositoryInterface $settings,
        private readonly DepositOnlinePaymentRepositoryInterface $payments,
        private readonly DepositPaymentGatewayRegistry $gateways,
        private readonly DepositUrlBuilder $urls,
        private readonly CompanySettingsRepositoryInterface $companySettings,
    ) {
    }

    public function handle(CommandInterface $command): string
    {
        assert($command instanceof StartDepositOnlinePayment);

        $deposit = $this->deposits->findByPaymentToken($command->token);
        $rental = $deposit !== null ? $this->rentals->findById($deposit->rentalId) : null;
        if ($deposit === null || $rental === null) {
            throw new NotFoundException('Zahlungslink ist ungültig.');
        }
        $outstanding = $this->service->overview($rental)->outstandingCents();
        if ($outstanding <= 0) {
            throw new ConflictException('Für diese Veranstaltung ist keine Kaution (mehr) offen.');
        }
        $settings = $this->settings->get();
        if (!$settings->isProviderUsable($command->provider)) {
            throw new ValidationException(['provider' => 'Diese Zahlungsart steht derzeit nicht zur Verfügung.']);
        }

        $now = new DateTimeImmutable();
        $payment = new DepositOnlinePayment(
            id: Uuid::v4(),
            depositId: $deposit->id,
            provider: $command->provider,
            providerReference: null,
            transactionId: null,
            amount: Money::fromCents($outstanding),
            currency: $settings->currency,
            status: DepositOnlinePaymentStatus::Pending,
            failureReason: null,
            expiresAt: null,
            createdAt: $now,
            updatedAt: $now,
        );
        $this->payments->save($payment);

        $companyName = trim((string) $this->companySettings->get()->name);
        $description = 'Kaution ' . $rental->eventName . ($companyName !== '' ? ' – ' . $companyName : '');

        try {
            $session = $this->gateways->get($command->provider)->createDepositCheckout($settings, new DepositCheckoutRequest(
                paymentId: $payment->id,
                depositId: $deposit->id,
                amount: $payment->amount,
                currency: $payment->currency,
                description: mb_substr($description, 0, 120),
                returnUrl: $this->urls->returnUrl($command->token, $command->provider, $payment->id, $command->fallbackBaseUrl),
                cancelUrl: $this->urls->cancelUrl($command->token, $payment->id, $command->fallbackBaseUrl),
                webhookUrl: $this->urls->sumUpWebhookUrl($command->fallbackBaseUrl),
            ));
        } catch (PaymentGatewayException $e) {
            error_log('[Materialverleih] Deposit payment could not be started: ' . $e->getMessage());
            $payment->status = DepositOnlinePaymentStatus::Failed;
            $payment->failureReason = mb_substr($e->getMessage(), 0, 500);
            $payment->updatedAt = new DateTimeImmutable();
            $this->payments->save($payment);

            throw new ValidationException(['provider' => 'Die Zahlung konnte beim Zahlungsanbieter nicht gestartet werden. Bitte versuchen Sie es später erneut oder wählen Sie eine andere Zahlungsart.']);
        }

        $payment->providerReference = $session->providerReference;
        $payment->updatedAt = new DateTimeImmutable();
        $this->payments->save($payment);

        return $session->redirectUrl;
    }
}
