<?php

declare(strict_types=1);

namespace App\Application\Offer\OnlineAcceptance;

use App\Domain\Exception\ValidationException;
use App\Domain\Settings\IntegrationBaseSettingsRepositoryInterface;

/** Builds the public offer link {baseUrl}/angebot/{token} (Migration 205). */
final class OfferAcceptanceUrlBuilder
{
    public function __construct(private readonly IntegrationBaseSettingsRepositoryInterface $baseSettings)
    {
    }

    public function url(string $token): string
    {
        $baseUrl = $this->baseSettings->get()->baseUrl;
        if ($baseUrl === null || trim($baseUrl) === '') {
            throw new ValidationException([
                'base_url' => 'Es ist keine Basis-URL dieser Installation hinterlegt (siehe Einstellungen > Integrationen) — ohne sie kann kein von außen erreichbarer Angebotslink gebaut werden.',
            ]);
        }

        return rtrim($baseUrl, '/') . '/angebot/' . $token;
    }

    public function isConfigured(): bool
    {
        $baseUrl = $this->baseSettings->get()->baseUrl;

        return $baseUrl !== null && trim($baseUrl) !== '';
    }
}
