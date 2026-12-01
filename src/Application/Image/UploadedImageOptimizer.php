<?php

declare(strict_types=1);

namespace App\Application\Image;

use App\Domain\Image\ImageOptimizationSettingsRepositoryInterface;
use App\Domain\Image\OptimizedImageRegistryInterface;
use App\Infrastructure\FileStorage\LocalFileStorage;
use RuntimeException;

/**
 * Optimizes a freshly uploaded image right after it has been stored, if
 * "Bilder beim Hochladen automatisch optimieren" is switched on under
 * Settings › Bildoptimierung. Failures never break the upload: the original
 * file is kept and the error is only logged.
 *
 * Not used for AI-generated images (article ad images and their gallery copies).
 */
final class UploadedImageOptimizer
{
    public function __construct(
        private readonly ImageOptimizationSettingsRepositoryInterface $settings,
        private readonly ImageOptimizerInterface $optimizer,
        private readonly LocalFileStorage $fileStorage,
        private readonly ?OptimizedImageRegistryInterface $registry = null,
    ) {
    }

    /**
     * @param array{storedFilename: string, mimeType: string, sizeBytes: int, originalFilename: string} $stored Result of LocalFileStorage::storeUploadedFile()
     * @return array{storedFilename: string, mimeType: string, sizeBytes: int, originalFilename: string} $stored with the new file size
     */
    public function optimizeStored(array $stored, string $subDirectory): array
    {
        try {
            $settings = $this->settings->get();
            if (!$settings->optimizeOnUpload || !$this->optimizer->isAvailable()) {
                return $stored;
            }

            $path = $this->fileStorage->absolutePath($subDirectory, $stored['storedFilename']);
            $result = $this->optimizer->optimize($path, $settings->compressionLevel);
            if ($result === null) {
                return $stored;
            }

            $this->registry?->markOptimized(
                trim($subDirectory, '/') . '/' . $stored['storedFilename'],
                $settings->compressionLevel,
                $result->originalBytes,
                $result->replaced ? $result->optimizedBytes : $result->originalBytes,
            );
            if ($result->replaced) {
                $stored['sizeBytes'] = $result->optimizedBytes;
            }
        } catch (RuntimeException $e) {
            error_log('Bildoptimierung beim Hochladen fehlgeschlagen: ' . $e->getMessage());
        }

        return $stored;
    }
}
