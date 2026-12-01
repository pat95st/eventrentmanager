<?php

declare(strict_types=1);

namespace App\Domain\Image;

/**
 * Lists the uploaded images that may be optimized: article gallery images
 * (without AI-generated ones), venue images, case images, RMA package photos
 * and image attachments of inspections. Documents (receipts, RMA documents,
 * notice documents) and AI ad images are deliberately not part of it.
 */
interface StoredImageCatalogInterface
{
    /** @return list<StoredImage> in a stable order */
    public function all(): array;

    /** Updates a stored file size column, for sources that keep one. */
    public function updateSize(StoredImage $image, int $sizeBytes): void;

    /** Flags an article gallery image as copy of an AI ad image (never optimized). */
    public function markArticleImageAsAiGenerated(string $articleImageId): void;
}
