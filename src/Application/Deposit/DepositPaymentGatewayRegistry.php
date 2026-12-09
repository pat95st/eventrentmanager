<?php

declare(strict_types=1);

namespace App\Application\Deposit;

use App\Domain\OnlinePayment\OnlinePaymentProvider;
use RuntimeException;

final class DepositPaymentGatewayRegistry
{
    /** @var array<string, DepositPaymentGatewayInterface> */
    private array $gateways = [];

    public function __construct(DepositPaymentGatewayInterface ...$gateways)
    {
        foreach ($gateways as $gateway) {
            $this->gateways[$gateway->provider()->value] = $gateway;
        }
    }

    public function get(OnlinePaymentProvider $provider): DepositPaymentGatewayInterface
    {
        return $this->gateways[$provider->value]
            ?? throw new RuntimeException('No deposit gateway registered for ' . $provider->value . '.');
    }
}
