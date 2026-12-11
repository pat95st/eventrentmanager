<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Pdo;

use App\Domain\CustomerPortal\CustomerPortalCatalogRepositoryInterface;
use PDO;

final class MariadbCustomerPortalCatalogRepository implements CustomerPortalCatalogRepositoryInterface
{
    private const VISIBLE = 'a.is_active = 1 AND a.is_rentable_individually = 1 AND a.is_billable = 1';

    public function __construct(private readonly PDO $pdo)
    {
    }

    public function isListed(string $articleId): bool
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM customer_portal_catalog_articles WHERE article_id = :id');
        $stmt->execute(['id' => $articleId]);

        return $stmt->fetchColumn() !== false;
    }

    public function setListed(string $articleId, bool $listed): void
    {
        if ($listed) {
            $this->pdo->prepare('INSERT IGNORE INTO customer_portal_catalog_articles (article_id) VALUES (:id)')->execute(['id' => $articleId]);

            return;
        }
        $this->pdo->prepare('DELETE FROM customer_portal_catalog_articles WHERE article_id = :id')->execute(['id' => $articleId]);
    }

    public function visibleEntries(): array
    {
        // Image: the document image if set, otherwise the first gallery image.
        $rows = $this->pdo->query(
            'SELECT a.id, a.name, a.document_short_text, c.name AS category, a.daily_rental_price,
                    COALESCE(
                        (SELECT i.file_path FROM article_images i WHERE i.id = a.document_image_id AND i.article_id = a.id),
                        (SELECT i.file_path FROM article_images i WHERE i.article_id = a.id ORDER BY i.position, i.created_at LIMIT 1)
                    ) AS image_path
             FROM customer_portal_catalog_articles p
             JOIN articles a ON a.id = p.article_id
             LEFT JOIN categories c ON c.id = a.category_id
             WHERE ' . self::VISIBLE . '
             ORDER BY c.name IS NULL, c.name, a.name'
        )->fetchAll(PDO::FETCH_ASSOC);

        return array_map(static fn (array $row): array => [
            'id' => (string) $row['id'],
            'name' => (string) $row['name'],
            'shortText' => $row['document_short_text'] !== null && trim((string) $row['document_short_text']) !== '' ? (string) $row['document_short_text'] : null,
            'category' => $row['category'] !== null ? (string) $row['category'] : null,
            'dailyPrice' => $row['daily_rental_price'] !== null ? (string) $row['daily_rental_price'] : null,
            'imagePath' => $row['image_path'] !== null ? (string) $row['image_path'] : null,
        ], $rows);
    }

    public function listedArticles(): array
    {
        $rows = $this->pdo->query(
            'SELECT a.id, a.name, (' . self::VISIBLE . ') AS visible
             FROM customer_portal_catalog_articles p
             JOIN articles a ON a.id = p.article_id
             ORDER BY a.name'
        )->fetchAll(PDO::FETCH_ASSOC);

        return array_map(static fn (array $row): array => [
            'id' => (string) $row['id'],
            'name' => (string) $row['name'],
            'visible' => (bool) $row['visible'],
        ], $rows);
    }
}
