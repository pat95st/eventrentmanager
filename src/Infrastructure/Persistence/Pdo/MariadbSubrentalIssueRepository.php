<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Pdo;

use App\Domain\Subrental\SubrentalIssue;
use App\Domain\Subrental\SubrentalIssueRepositoryInterface;
use DateTimeImmutable;
use PDO;

/** Foreign quantities handed out to events (migration 198). */
final class MariadbSubrentalIssueRepository implements SubrentalIssueRepositoryInterface
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function save(SubrentalIssue $issue): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO subrental_issues (id, rental_id, subrental_item_id, article_id, quantity_issued, quantity_returned, issued_at, updated_at)
             VALUES (:id, :rental_id, :subrental_item_id, :article_id, :quantity_issued, :quantity_returned, :issued_at, :updated_at)
             ON DUPLICATE KEY UPDATE quantity_issued = VALUES(quantity_issued), quantity_returned = VALUES(quantity_returned),
                updated_at = VALUES(updated_at)'
        );
        $stmt->execute([
            'id' => $issue->id,
            'rental_id' => $issue->rentalId,
            'subrental_item_id' => $issue->subrentalItemId,
            'article_id' => $issue->articleId,
            'quantity_issued' => $issue->quantityIssued,
            'quantity_returned' => $issue->quantityReturned,
            'issued_at' => $issue->issuedAt->format('Y-m-d H:i:s'),
            'updated_at' => $issue->updatedAt->format('Y-m-d H:i:s'),
        ]);
    }

    public function delete(string $id): void
    {
        $this->pdo->prepare('DELETE FROM subrental_issues WHERE id = :id')->execute(['id' => $id]);
    }

    public function findById(string $id): ?SubrentalIssue
    {
        $stmt = $this->pdo->prepare('SELECT * FROM subrental_issues WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row ? $this->hydrate($row) : null;
    }

    public function findByRental(string $rentalId): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM subrental_issues WHERE rental_id = :rental_id ORDER BY issued_at, id');
        $stmt->execute(['rental_id' => $rentalId]);

        return array_map($this->hydrate(...), $stmt->fetchAll());
    }

    public function findByItems(array $subrentalItemIds): array
    {
        $subrentalItemIds = array_values(array_unique($subrentalItemIds));
        if ($subrentalItemIds === []) {
            return [];
        }
        $placeholders = implode(', ', array_fill(0, count($subrentalItemIds), '?'));
        $stmt = $this->pdo->prepare('SELECT * FROM subrental_issues WHERE subrental_item_id IN (' . $placeholders . ') ORDER BY issued_at, id');
        $stmt->execute($subrentalItemIds);

        return array_map($this->hydrate(...), $stmt->fetchAll());
    }

    public function findByRentalAndItem(string $rentalId, string $subrentalItemId): ?SubrentalIssue
    {
        $stmt = $this->pdo->prepare('SELECT * FROM subrental_issues WHERE rental_id = :rental_id AND subrental_item_id = :item_id');
        $stmt->execute(['rental_id' => $rentalId, 'item_id' => $subrentalItemId]);
        $row = $stmt->fetch();

        return $row ? $this->hydrate($row) : null;
    }

    /** @param array<string, mixed> $row */
    private function hydrate(array $row): SubrentalIssue
    {
        return new SubrentalIssue(
            id: (string) $row['id'],
            rentalId: (string) $row['rental_id'],
            subrentalItemId: (string) $row['subrental_item_id'],
            articleId: (string) $row['article_id'],
            quantityIssued: (int) $row['quantity_issued'],
            quantityReturned: (int) $row['quantity_returned'],
            issuedAt: new DateTimeImmutable((string) $row['issued_at']),
            updatedAt: new DateTimeImmutable((string) $row['updated_at']),
        );
    }
}
