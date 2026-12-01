<?php

declare(strict_types=1);

namespace App\Application\Image\Command;

use App\Application\Command\CommandHandlerInterface;
use App\Application\Command\CommandInterface;
use App\Application\Image\ImageOptimizerInterface;
use App\Domain\Article\ArticleAdImageRepositoryInterface;
use App\Domain\Exception\ValidationException;
use App\Domain\Image\ImageOptimizationSettingsRepositoryInterface;
use App\Domain\Image\OptimizedImageRegistryInterface;
use App\Domain\Image\StoredImage;
use App\Domain\Image\StoredImageCatalogInterface;
use App\Infrastructure\FileStorage\LocalFileStorage;
use RuntimeException;

/**
 * Optimizes existing uploaded images in batches (see OptimizeStoredImages).
 *
 * AI-generated images are never touched: ad images are not part of the
 * catalog, flagged gallery copies are excluded by it, and gallery images
 * added before the flag existed are recognized by being byte-identical to
 * one of the article's ad images (they are flagged on the way).
 */
final class OptimizeStoredImagesHandler implements CommandHandlerInterface
{
    private const MAX_ERRORS = 20;

    /** @var array<string, list<string>> article ID => md5 hashes of its ad images */
    private array $adImageHashes = [];

    public function __construct(
        private readonly StoredImageCatalogInterface $catalog,
        private readonly OptimizedImageRegistryInterface $registry,
        private readonly ImageOptimizationSettingsRepositoryInterface $settings,
        private readonly ImageOptimizerInterface $optimizer,
        private readonly LocalFileStorage $fileStorage,
        private readonly ?ArticleAdImageRepositoryInterface $adImages = null,
    ) {
    }

    public function handle(CommandInterface $command): OptimizeStoredImagesResult
    {
        assert($command instanceof OptimizeStoredImages);

        if (!$this->optimizer->isAvailable()) {
            throw new ValidationException(['optimize' => 'ImageMagick ist auf dem Server nicht installiert.']);
        }

        $level = $this->settings->get()->compressionLevel;
        $images = $this->catalog->all();
        $total = count($images);
        $startedAt = microtime(true);
        $offset = max(0, $command->offset);
        $optimized = $skipped = $failed = $savedBytes = 0;
        $errors = [];

        for ($index = $offset; $index < $total; $index++) {
            if ($command->timeBudgetSeconds !== null && $index > $offset && microtime(true) - $startedAt >= $command->timeBudgetSeconds) {
                break;
            }

            $image = $images[$index];
            $relativePath = $image->relativePath();
            $path = $this->fileStorage->absolutePath($image->subDirectory, $image->filename);

            if (!$command->includeAlreadyOptimized && $this->registry->isOptimized($relativePath)) {
                $skipped++;
                continue;
            }
            if (!is_file($path)) {
                $skipped++;
                continue;
            }
            if ($this->isCopyOfAiImage($image, $path)) {
                $this->catalog->markArticleImageAsAiGenerated($image->id);
                $skipped++;
                continue;
            }

            try {
                $result = $this->optimizer->optimize($path, $level);
            } catch (RuntimeException $e) {
                $failed++;
                if (count($errors) < self::MAX_ERRORS) {
                    $errors[] = $relativePath . ': ' . $e->getMessage();
                }
                continue;
            }

            if ($result === null) {
                $skipped++;
                continue;
            }

            $this->registry->markOptimized(
                $relativePath,
                $level,
                $result->originalBytes,
                $result->replaced ? $result->optimizedBytes : $result->originalBytes,
            );
            if ($result->replaced) {
                $this->catalog->updateSize($image, $result->optimizedBytes);
                $optimized++;
                $savedBytes += $result->savedBytes();
            } else {
                $skipped++;
            }
        }

        return new OptimizeStoredImagesResult($total, $index, $optimized, $skipped, $failed, $savedBytes, $errors);
    }

    private function isCopyOfAiImage(StoredImage $image, string $path): bool
    {
        if ($image->source !== StoredImage::SOURCE_ARTICLE || $image->articleId === null || $this->adImages === null) {
            return false;
        }

        if (!isset($this->adImageHashes[$image->articleId])) {
            $hashes = [];
            foreach ($this->adImages->findByArticle($image->articleId) as $adImage) {
                $adPath = $this->fileStorage->absolutePath('article-ad-images', $adImage->filePath);
                if (is_file($adPath)) {
                    $hashes[] = (string) md5_file($adPath);
                }
            }
            $this->adImageHashes[$image->articleId] = $hashes;
        }

        return $this->adImageHashes[$image->articleId] !== []
            && in_array((string) md5_file($path), $this->adImageHashes[$image->articleId], true);
    }
}
