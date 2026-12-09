<?php

declare(strict_types=1);

namespace Tests\Support\Fakes;

use App\Domain\Damage\DamageSettings;
use App\Domain\Damage\DamageSettingsRepositoryInterface;

/** In-memory test double for DamageSettingsRepositoryInterface. */
final class InMemoryDamageSettingsRepository implements DamageSettingsRepositoryInterface
{
    public function __construct(private DamageSettings $settings = new DamageSettings())
    {
    }

    public function get(): DamageSettings
    {
        return $this->settings;
    }

    public function save(DamageSettings $settings): void
    {
        $this->settings = $settings;
    }
}
