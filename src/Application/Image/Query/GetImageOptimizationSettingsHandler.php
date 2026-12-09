<?php

declare(strict_types=1);

namespace App\Application\Image\Query;

use App\Application\Query\QueryHandlerInterface;
use App\Application\Query\QueryInterface;
use App\Domain\Image\ImageOptimizationSettings;
use App\Domain\Image\ImageOptimizationSettingsRepositoryInterface;

final class GetImageOptimizationSettingsHandler implements QueryHandlerInterface
{
    public function __construct(private readonly ImageOptimizationSettingsRepositoryInterface $settings)
    {
    }

    public function handle(QueryInterface $query): ImageOptimizationSettings
    {
        assert($query instanceof GetImageOptimizationSettings);

        return $this->settings->get();
    }
}
