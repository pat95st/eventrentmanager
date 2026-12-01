<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Pdo;

use App\Domain\Image\StoredImage;
use App\Domain\Image\StoredImageCatalogInterface;
use PDO;

final class MariadbStoredImageCatalog implements StoredImageCatalogInterface
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function all(): array
    {
        $images = [];

        // file_path of article, venue and case images is "<owner id>/<file name>".
        foreach ($this->pdo->query('SELECT id, article_id, file_path FROM article_images WHERE is_ai_generated = 0 ORDER BY id') as $row) {
            $images[] = $this->fromFilePath(StoredImage::SOURCE_ARTICLE, 'articles', $row['id'], $row['file_path'], $row['article_id']);
        }
        foreach ($this->pdo->query('SELECT id, file_path FROM venue_images ORDER BY id') as $row) {
            $images[] = $this->fromFilePath(StoredImage::SOURCE_VENUE, 'venues', $row['id'], $row['file_path']);
        }
        foreach ($this->pdo->query('SELECT id, file_path FROM case_inventory_number_images ORDER BY id') as $row) {
            $images[] = $this->fromFilePath(StoredImage::SOURCE_CASE, 'cases', $row['id'], $row['file_path']);
        }
        foreach ($this->pdo->query('SELECT id, rma_id, stored_filename FROM rma_package_photos ORDER BY id') as $row) {
            $images[] = new StoredImage(StoredImage::SOURCE_RMA_PACKAGE_PHOTO, $row['id'], 'rma-versandfotos/' . $row['rma_id'], $row['stored_filename']);
        }
        foreach ($this->pdo->query("SELECT id, inspection_id, stored_filename FROM inspection_attachments WHERE mime_type LIKE 'image/%' ORDER BY id") as $row) {
            $images[] = new StoredImage(StoredImage::SOURCE_INSPECTION_ATTACHMENT, $row['id'], 'inspections/' . $row['inspection_id'], $row['stored_filename']);
        }

        return $images;
    }

    public function updateSize(StoredImage $image, int $sizeBytes): void
    {
        $table = match ($image->source) {
            StoredImage::SOURCE_RMA_PACKAGE_PHOTO => 'rma_package_photos',
            StoredImage::SOURCE_INSPECTION_ATTACHMENT => 'inspection_attachments',
            default => null,
        };
        if ($table === null) {
            return;
        }

        $stmt = $this->pdo->prepare("UPDATE {$table} SET size_bytes = :size WHERE id = :id");
        $stmt->execute(['size' => $sizeBytes, 'id' => $image->id]);
    }

    public function markArticleImageAsAiGenerated(string $articleImageId): void
    {
        $stmt = $this->pdo->prepare('UPDATE article_images SET is_ai_generated = 1 WHERE id = :id');
        $stmt->execute(['id' => $articleImageId]);
    }

    private function fromFilePath(string $source, string $baseDirectory, string $id, string $filePath, ?string $articleId = null): StoredImage
    {
        $directory = dirname($filePath);

        return new StoredImage(
            source: $source,
            id: $id,
            subDirectory: $baseDirectory . ($directory !== '.' && $directory !== '' ? '/' . $directory : ''),
            filename: basename($filePath),
            articleId: $articleId,
        );
    }
}
