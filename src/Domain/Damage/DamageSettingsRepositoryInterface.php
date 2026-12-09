<?php

declare(strict_types=1);

namespace App\Domain\Damage;

interface DamageSettingsRepositoryInterface
{
    public function get(): DamageSettings;

    public function save(DamageSettings $settings): void;
}
