<?php

declare(strict_types=1);

namespace App\Application\Image\Command;

use App\Application\Command\CommandHandlerInterface;
use App\Application\Command\CommandInterface;
use App\Domain\Exception\ValidationException;
use App\Domain\Image\ImageCompressionLevel;
use App\Domain\Image\ImageOptimizationSettings;
use App\Domain\Image\ImageOptimizationSettingsRepositoryInterface;

final class UpdateImageOptimizationSettingsHandler implements CommandHandlerInterface
{
    public function __construct(private readonly ImageOptimizationSettingsRepositoryInterface $settings)
    {
    }

    public function handle(CommandInterface $command): mixed
    {
        assert($command instanceof UpdateImageOptimizationSettings);

        $level = ImageCompressionLevel::fromInput($command->compressionLevel);
        if ($level === null) {
            throw new ValidationException(['compression_level' => 'Bitte eine Komprimierungsstufe auswählen.']);
        }

        $this->settings->save(new ImageOptimizationSettings(
            optimizeOnUpload: $command->optimizeOnUpload,
            compressionLevel: $level,
        ));

        return null;
    }
}
