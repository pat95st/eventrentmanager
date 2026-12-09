<?php

declare(strict_types=1);

namespace Tests\Support\Fakes;

use App\Application\Deposit\DepositCheckoutRequest;
use App\Application\Deposit\DepositGatewayResult;
use App\Application\Deposit\DepositPaymentGatewayInterface;
use App\Application\OnlinePayment\CheckoutSession;
use App\Domain\OnlinePayment\OnlinePaymentProvider;
use App\Domain\OnlinePayment\OnlinePaymentSettings;

/** Records calls; the next confirm result is set by the test. */
final class FakeDepositPaymentGateway implements DepositPaymentGatewayInterface
{
    public ?DepositGatewayResult $nextResult = null;
    /** @var DepositCheckoutRequest[] */
    public array $checkouts = [];
    /** @var array<int, array{string, string}> transaction id, amount */
    public array $captures = [];
    /** @var string[] */
    public array $releases = [];
    /** @var array<int, array{string, string}> */
    public array $refunds = [];

    public function __construct(private readonly OnlinePaymentProvider $provider)
    {
    }

    public function provider(): OnlinePaymentProvider
    {
        return $this->provider;
    }

    public function authorizesDeposits(): bool
    {
        return $this->provider === OnlinePaymentProvider::PayPal;
    }

    public function createDepositCheckout(OnlinePaymentSettings $settings, DepositCheckoutRequest $request): CheckoutSession
    {
        $this->checkouts[] = $request;

        return new CheckoutSession('ref-' . count($this->checkouts), 'https://provider.test/checkout/' . count($this->checkouts));
    }

    public function confirmDeposit(OnlinePaymentSettings $settings, string $providerReference): DepositGatewayResult
    {
        return $this->nextResult ?? throw new \LogicException('no result set');
    }

    public function captureDeposit(OnlinePaymentSettings $settings, string $transactionId, string $amount, string $currency): string
    {
        $this->captures[] = [$transactionId, $amount];

        return 'capture-' . count($this->captures);
    }

    public function releaseDeposit(OnlinePaymentSettings $settings, string $transactionId): void
    {
        $this->releases[] = $transactionId;
    }

    public function refundDeposit(OnlinePaymentSettings $settings, string $transactionId, string $amount, string $currency): void
    {
        $this->refunds[] = [$transactionId, $amount];
    }
}
