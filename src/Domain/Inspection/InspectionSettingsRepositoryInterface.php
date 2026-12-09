<?php

declare(strict_types=1);

namespace App\Domain\Inspection;

interface InspectionSettingsRepositoryInterface
{
    public function get(): InspectionSettings;

    public function save(InspectionSettings $settings): void;
}
