<?php

declare(strict_types=1);

namespace App\Application\Deposit;

use App\Domain\Exception\ValidationException;
use App\Domain\OnlinePayment\OnlinePaymentProvider;
use App\Domain\Settings\IntegrationBaseSettingsRepositoryInterface;

/** Absolute URLs of the public deposit payment page (like InvoicePaymentUrlBuilder). */
final class DepositUrlBuilder
{
    public function __construct(private readonly IntegrationBaseSettingsRepositoryInterface $baseSettings)
    {
    }

    public function hasConfiguredBaseUrl(): bool
    {
        $baseUrl = $this->baseSettings->get()->baseUrl;

        return $baseUrl !== null && trim($baseUrl) !== '';
    }

    public function pageUrl(string $token, ?string $fallbackBaseUrl = null): string
    {
        return $this->base($fallbackBaseUrl) . '/kaution/' . rawurlencode($token);
    }

    public function returnUrl(string $token, OnlinePaymentProvider $provider, string $paymentId, ?string $fallbackBaseUrl = null): string
    {
        return $this->pageUrl($token, $fallbackBaseUrl) . '/' . $provider->value . '/zurueck?zahlung=' . rawurlencode($paymentId);
    }

    public function cancelUrl(string $token, string $paymentId, ?string $fallbackBaseUrl = null): string
    {
        return $this->pageUrl($token, $fallbackBaseUrl) . '/abbrechen?zahlung=' . rawurlencode($paymentId);
    }

    public function sumUpWebhookUrl(?string $fallbackBaseUrl = null): string
    {
        return $this->base($fallbackBaseUrl) . '/api/payments/sumup/deposit-webhook';
    }

    private function base(?string $fallbackBaseUrl): string
    {
        $baseUrl = $this->baseSettings->get()->baseUrl;
        if ($baseUrl === null || trim($baseUrl) === '') {
            $baseUrl = $fallbackBaseUrl;
        }
        if ($baseUrl === null || trim($baseUrl) === '') {
            throw new ValidationException([
                'base_url' => 'Es ist keine Basis-URL dieser Installation hinterlegt (siehe Einstellungen > Integrationen) — ohne sie kann kein von außen erreichbarer Zahlungslink gebaut werden.',
            ]);
        }

        return rtrim(trim($baseUrl), '/');
    }
}
