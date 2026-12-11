<?php

declare(strict_types=1);

namespace App\Domain\Offer;

interface OfferAcceptanceSettingsRepositoryInterface
{
    public function get(): OfferAcceptanceSettings;

    public function save(OfferAcceptanceSettings $settings): void;
}
