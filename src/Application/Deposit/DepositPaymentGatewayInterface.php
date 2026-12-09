<?php

declare(strict_types=1);

namespace App\Application\Deposit;

use App\Application\OnlinePayment\CheckoutSession;
use App\Application\OnlinePayment\PaymentGatewayException;
use App\Domain\OnlinePayment\OnlinePaymentProvider;
use App\Domain\OnlinePayment\OnlinePaymentSettings;

/**
 * Online deposits (migration 194). PayPal pre-authorizes the amount
 * (capture on offset, void to release); SumUp has no pre-authorization for
 * online payments, so the amount is charged and refunded via the API.
 * All methods throw PaymentGatewayException on provider errors.
 */
interface DepositPaymentGatewayInterface
{
    public function provider(): OnlinePaymentProvider;

    /** true = the amount is only reserved (capture/release), false = charged (refund). */
    public function authorizesDeposits(): bool;

    /** @throws PaymentGatewayException */
    public function createDepositCheckout(OnlinePaymentSettings $settings, DepositCheckoutRequest $request): CheckoutSession;

    /** After the customer returned: authorize the approved order (PayPal) or read the checkout (SumUp). */
    public function confirmDeposit(OnlinePaymentSettings $settings, string $providerReference): DepositGatewayResult;

    /** PayPal: capture part of an authorization and release the rest; returns the capture id. */
    public function captureDeposit(OnlinePaymentSettings $settings, string $transactionId, string $amount, string $currency): string;

    /** PayPal: void an authorization. */
    public function releaseDeposit(OnlinePaymentSettings $settings, string $transactionId): void;

    /** SumUp: refund (part of) a charged deposit. */
    public function refundDeposit(OnlinePaymentSettings $settings, string $transactionId, string $amount, string $currency): void;
}
