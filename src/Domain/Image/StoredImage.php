<?php

declare(strict_types=1);

namespace App\Domain\Image;

/** An uploaded image that can be optimized afterwards (see StoredImageCatalogInterface). */
final class StoredImage
{
    public const SOURCE_ARTICLE = 'article';
    public const SOURCE_VENUE = 'venue';
    public const SOURCE_CASE = 'case';
    public const SOURCE_RMA_PACKAGE_PHOTO = 'rma_package_photo';
    public const SOURCE_INSPECTION_ATTACHMENT = 'inspection_attachment';

    public function __construct(
        public readonly string $source,
        public readonly string $id,
        public readonly string $subDirectory, // relative to storage/uploads/
        public readonly string $filename,
        // Article images only: owning article, used to detect copies of AI ad images.
        public readonly ?string $articleId = null,
    ) {
    }

    public function relativePath(): string
    {
        return trim($this->subDirectory, '/') . '/' . $this->filename;
    }
}
