<?php

declare(strict_types=1);

namespace App\Infrastructure\Costing;

use App\Application\Costing\WearDataReadModelInterface;
use DateTimeImmutable;
use PDO;

/** Raw data for the wear of an event's equipment from MariaDB (migration 203). */
final class PdoWearDataReadModel implements WearDataReadModelInterface
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function issuedUnits(string $rentalId): array
    {
        $statement = $this->pdo->prepare(
            'SELECT COALESCE(n.purchase_price, a.purchase_price) AS price, a.category_id, i.issued_at, i.returned_at
             FROM rental_issued_items i
             JOIN inventory_numbers n ON n.id = i.inventory_number_id
             JOIN articles a ON a.id = i.article_id
             WHERE i.rental_id = :rental_id'
        );
        $statement->execute(['rental_id' => $rentalId]);

        $units = [];
        foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $units[] = [
                'price' => $row['price'] !== null ? (float) $row['price'] : null,
                'categoryId' => $row['category_id'] !== null ? (string) $row['category_id'] : null,
                'issuedAt' => new DateTimeImmutable((string) $row['issued_at']),
                'returnedAt' => $row['returned_at'] !== null ? new DateTimeImmutable((string) $row['returned_at']) : null,
            ];
        }

        return $units;
    }

    public function plannedArticles(string $rentalId): array
    {
        $statement = $this->pdo->prepare(
            "SELECT ri.article_id, ri.quantity + ri.tour_extra_quantity AS quantity, a.category_id,
                    COALESCE(a.purchase_price,
                             (SELECT AVG(n.purchase_price) FROM inventory_numbers n WHERE n.article_id = a.id AND n.purchase_price IS NOT NULL)) AS price,
                    COALESCE((SELECT SUM(si.quantity)
                              FROM subrental_items si
                              JOIN subrentals s ON s.id = si.subrental_id
                              WHERE s.rental_id = ri.rental_id AND si.article_id = ri.article_id
                                AND s.status NOT IN ('draft', 'cancelled')), 0) AS subrented
             FROM rental_items ri
             JOIN articles a ON a.id = ri.article_id
             WHERE ri.rental_id = :rental_id"
        );
        $statement->execute(['rental_id' => $rentalId]);

        $articles = [];
        foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $articles[] = [
                'articleId' => (string) $row['article_id'],
                'quantity' => (int) $row['quantity'],
                'subrented' => (int) $row['subrented'],
                'price' => $row['price'] !== null ? (float) $row['price'] : null,
                'categoryId' => $row['category_id'] !== null ? (string) $row['category_id'] : null,
            ];
        }

        return $articles;
    }
}
