<?php

declare(strict_types=1);

namespace App\Domain\Image;

interface ImageOptimizationSettingsRepositoryInterface
{
    public function get(): ImageOptimizationSettings;

    public function save(ImageOptimizationSettings $settings): void;
}
