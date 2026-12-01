<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Pdo;

use App\Domain\Image\ImageCompressionLevel;
use App\Domain\Image\OptimizedImageRegistryInterface;
use PDO;

final class MariadbOptimizedImageRegistry implements OptimizedImageRegistryInterface
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function isOptimized(string $filePath): bool
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM optimized_images WHERE file_path = :file_path');
        $stmt->execute(['file_path' => $filePath]);

        return $stmt->fetchColumn() !== false;
    }

    public function markOptimized(string $filePath, ImageCompressionLevel $level, int $originalBytes, int $optimizedBytes): void
    {
        // On a repeated optimization the first original size is kept, so the
        // statistics show the total savings.
        $stmt = $this->pdo->prepare(
            'INSERT INTO optimized_images (file_path, compression_level, original_bytes, optimized_bytes, optimized_at)
             VALUES (:file_path, :level, :original_bytes, :optimized_bytes, NOW())
             ON DUPLICATE KEY UPDATE compression_level = VALUES(compression_level),
                                     optimized_bytes = VALUES(optimized_bytes),
                                     optimized_at = VALUES(optimized_at)'
        );
        $stmt->execute([
            'file_path' => $filePath,
            'level' => $level->value,
            'original_bytes' => $originalBytes,
            'optimized_bytes' => $optimizedBytes,
        ]);
    }

    public function statistics(): array
    {
        $row = $this->pdo->query(
            'SELECT COUNT(*) AS cnt, COALESCE(SUM(GREATEST(CAST(original_bytes AS SIGNED) - CAST(optimized_bytes AS SIGNED), 0)), 0) AS saved FROM optimized_images'
        )->fetch();

        return ['count' => (int) ($row['cnt'] ?? 0), 'savedBytes' => (int) ($row['saved'] ?? 0)];
    }
}
