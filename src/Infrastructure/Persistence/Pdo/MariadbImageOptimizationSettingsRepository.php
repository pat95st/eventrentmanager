<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Pdo;

use App\Domain\Image\ImageCompressionLevel;
use App\Domain\Image\ImageOptimizationSettings;
use App\Domain\Image\ImageOptimizationSettingsRepositoryInterface;
use PDO;

final class MariadbImageOptimizationSettingsRepository implements ImageOptimizationSettingsRepositoryInterface
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function get(): ImageOptimizationSettings
    {
        $row = $this->pdo->query('SELECT * FROM image_optimization_settings WHERE id = 1')->fetch();
        if ($row === false) {
            return new ImageOptimizationSettings();
        }

        return new ImageOptimizationSettings(
            optimizeOnUpload: (bool) $row['optimize_on_upload'],
            compressionLevel: ImageCompressionLevel::tryFrom((string) $row['compression_level']) ?? ImageCompressionLevel::Medium,
        );
    }

    public function save(ImageOptimizationSettings $settings): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO image_optimization_settings (id, optimize_on_upload, compression_level)
             VALUES (1, :optimize_on_upload, :compression_level)
             ON DUPLICATE KEY UPDATE optimize_on_upload = VALUES(optimize_on_upload), compression_level = VALUES(compression_level)'
        );
        $stmt->execute([
            'optimize_on_upload' => $settings->optimizeOnUpload ? 1 : 0,
            'compression_level' => $settings->compressionLevel->value,
        ]);
    }
}
