<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Pdo;

use App\Domain\Damage\Damage;
use App\Domain\Damage\DamageFilter;
use App\Domain\Damage\DamageLiability;
use App\Domain\Damage\DamageRepositoryInterface;
use App\Domain\Damage\DamageStatus;
use DateTimeImmutable;
use PDO;

final class MariadbDamageRepository implements DamageRepositoryInterface
{
    private const COLUMNS = [
        'rental_id', 'customer_id', 'article_id', 'inventory_number_id', 'issued_item_id',
        'title', 'description', 'status', 'liability', 'is_total_loss', 'estimated_amount', 'final_amount',
        'blocks_unit', 'rma_id', 'invoice_id', 'reported_by_user_id', 'reported_by_name', 'reported_at',
        'discard_reason', 'updated_at',
        'accessory_id', 'accessory_description', 'accessory_quantity', 'accessory_unit_value', 'accessory_return_deadline',
    ];

    public function __construct(private readonly PDO $pdo)
    {
    }

    public function save(Damage $damage): void
    {
        $insertColumns = array_merge(['id', 'created_at'], self::COLUMNS);
        $updates = implode(', ', array_map(static fn (string $c) => "$c = VALUES($c)", self::COLUMNS));
        $stmt = $this->pdo->prepare(
            'INSERT INTO damages (' . implode(', ', $insertColumns) . ')
             VALUES (:' . implode(', :', $insertColumns) . ')
             ON DUPLICATE KEY UPDATE ' . $updates
        );
        $stmt->execute([
            'id' => $damage->id,
            'created_at' => $damage->createdAt->format('Y-m-d H:i:s'),
            'rental_id' => $damage->rentalId,
            'customer_id' => $damage->customerId,
            'article_id' => $damage->articleId,
            'inventory_number_id' => $damage->inventoryNumberId,
            'issued_item_id' => $damage->issuedItemId,
            'title' => $damage->title,
            'description' => $damage->description,
            'status' => $damage->status->value,
            'liability' => $damage->liability->value,
            'is_total_loss' => $damage->isTotalLoss ? 1 : 0,
            'estimated_amount' => $damage->estimatedAmount,
            'final_amount' => $damage->finalAmount,
            'blocks_unit' => $damage->blocksUnit ? 1 : 0,
            'rma_id' => $damage->rmaId,
            'invoice_id' => $damage->invoiceId,
            'reported_by_user_id' => $damage->reportedByUserId,
            'reported_by_name' => $damage->reportedByName,
            'reported_at' => $damage->reportedAt->format('Y-m-d H:i:s'),
            'discard_reason' => $damage->discardReason,
            'updated_at' => $damage->updatedAt->format('Y-m-d H:i:s'),
            'accessory_id' => $damage->accessoryId,
            'accessory_description' => $damage->accessoryDescription,
            'accessory_quantity' => $damage->accessoryQuantity,
            'accessory_unit_value' => $damage->accessoryUnitValue,
            'accessory_return_deadline' => $damage->accessoryReturnDeadline?->format('Y-m-d'),
        ]);
    }

    public function findById(string $id): ?Damage
    {
        $stmt = $this->pdo->prepare('SELECT * FROM damages WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row ? $this->hydrate($row) : null;
    }

    public function findByRental(string $rentalId): array
    {
        return $this->findBy('rental_id', $rentalId);
    }

    public function findByInventoryNumber(string $inventoryNumberId): array
    {
        return $this->findBy('inventory_number_id', $inventoryNumberId);
    }

    public function findByIssuedItem(string $issuedItemId): array
    {
        return $this->findBy('issued_item_id', $issuedItemId);
    }

    public function findByInvoice(string $invoiceId): array
    {
        return $this->findBy('invoice_id', $invoiceId);
    }

    public function search(DamageFilter $filter, int $limit, int $offset): array
    {
        [$where, $params] = $this->where($filter);
        $stmt = $this->pdo->prepare(
            'SELECT d.* FROM damages d ' . $where . ' ORDER BY d.reported_at DESC, d.id DESC LIMIT '
            . max(1, $limit) . ' OFFSET ' . max(0, $offset)
        );
        $stmt->execute($params);

        return array_map($this->hydrate(...), $stmt->fetchAll());
    }

    public function countSearch(DamageFilter $filter): int
    {
        [$where, $params] = $this->where($filter);
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM damages d ' . $where);
        $stmt->execute($params);

        return (int) $stmt->fetchColumn();
    }

    public function countByStatus(): array
    {
        $counts = [];
        foreach ($this->pdo->query('SELECT status, COUNT(*) AS cnt FROM damages GROUP BY status')->fetchAll() as $row) {
            $counts[(string) $row['status']] = (int) $row['cnt'];
        }

        return $counts;
    }

    public function delete(string $id): void
    {
        $stmt = $this->pdo->prepare('DELETE FROM damages WHERE id = :id');
        $stmt->execute(['id' => $id]);
    }

    /** @return Damage[] */
    private function findBy(string $column, string $value): array
    {
        $stmt = $this->pdo->prepare("SELECT * FROM damages WHERE $column = :value ORDER BY reported_at DESC, id DESC");
        $stmt->execute(['value' => $value]);

        return array_map($this->hydrate(...), $stmt->fetchAll());
    }

    /** @return array{0: string, 1: array<string, string>} */
    private function where(DamageFilter $filter): array
    {
        $conditions = [];
        $params = [];
        if ($filter->status !== null) {
            $conditions[] = 'd.status = :status';
            $params['status'] = $filter->status->value;
        } elseif ($filter->openOnly) {
            $conditions[] = "d.status IN ('vorlaeufig', 'gemeldet', 'bewertet', 'abgerechnet')";
        }
        foreach (['liability' => $filter->liability?->value, 'customer_id' => $filter->customerId, 'article_id' => $filter->articleId, 'rental_id' => $filter->rentalId, 'inventory_number_id' => $filter->inventoryNumberId] as $column => $value) {
            if ($value !== null && $value !== '') {
                $conditions[] = "d.$column = :$column";
                $params[$column] = $value;
            }
        }
        if ($filter->returnOverdueOn !== null) {
            $conditions[] = "d.status = 'vorlaeufig' AND d.accessory_return_deadline IS NOT NULL AND d.accessory_return_deadline < :overdue_on";
            $params['overdue_on'] = $filter->returnOverdueOn->format('Y-m-d');
        }
        $term = trim((string) $filter->searchTerm);
        if ($term !== '') {
            $conditions[] = '(d.title LIKE :term1 OR d.description LIKE :term2
                OR EXISTS (SELECT 1 FROM inventory_numbers n WHERE n.id = d.inventory_number_id AND n.number LIKE :term3)
                OR EXISTS (SELECT 1 FROM rentals r WHERE r.id = d.rental_id AND r.event_name LIKE :term4)
                OR EXISTS (SELECT 1 FROM customers c WHERE c.id = d.customer_id AND (c.company_name LIKE :term5 OR c.last_name LIKE :term6 OR c.first_name LIKE :term7)))';
            $like = '%' . addcslashes($term, '%_\\') . '%';
            for ($i = 1; $i <= 7; $i++) {
                $params['term' . $i] = $like;
            }
        }

        return [$conditions !== [] ? 'WHERE ' . implode(' AND ', $conditions) : '', $params];
    }

    /** @param array<string, mixed> $row */
    private function hydrate(array $row): Damage
    {
        return new Damage(
            id: (string) $row['id'],
            rentalId: $row['rental_id'] !== null ? (string) $row['rental_id'] : null,
            customerId: $row['customer_id'] !== null ? (string) $row['customer_id'] : null,
            articleId: $row['article_id'] !== null ? (string) $row['article_id'] : null,
            inventoryNumberId: $row['inventory_number_id'] !== null ? (string) $row['inventory_number_id'] : null,
            issuedItemId: $row['issued_item_id'] !== null ? (string) $row['issued_item_id'] : null,
            title: (string) $row['title'],
            description: $row['description'] !== null ? (string) $row['description'] : null,
            status: DamageStatus::tryFrom((string) $row['status']) ?? DamageStatus::Gemeldet,
            liability: DamageLiability::tryFrom((string) $row['liability']) ?? DamageLiability::Kunde,
            isTotalLoss: (bool) $row['is_total_loss'],
            estimatedAmount: $row['estimated_amount'] !== null ? (string) $row['estimated_amount'] : null,
            finalAmount: $row['final_amount'] !== null ? (string) $row['final_amount'] : null,
            blocksUnit: (bool) $row['blocks_unit'],
            rmaId: $row['rma_id'] !== null ? (string) $row['rma_id'] : null,
            invoiceId: $row['invoice_id'] !== null ? (string) $row['invoice_id'] : null,
            reportedByUserId: $row['reported_by_user_id'] !== null ? (string) $row['reported_by_user_id'] : null,
            reportedByName: $row['reported_by_name'] !== null ? (string) $row['reported_by_name'] : null,
            reportedAt: new DateTimeImmutable((string) $row['reported_at']),
            discardReason: $row['discard_reason'] !== null ? (string) $row['discard_reason'] : null,
            createdAt: new DateTimeImmutable((string) $row['created_at']),
            updatedAt: new DateTimeImmutable((string) $row['updated_at']),
            accessoryId: $row['accessory_id'] !== null ? (string) $row['accessory_id'] : null,
            accessoryDescription: $row['accessory_description'] !== null ? (string) $row['accessory_description'] : null,
            accessoryQuantity: $row['accessory_quantity'] !== null ? (int) $row['accessory_quantity'] : null,
            accessoryUnitValue: $row['accessory_unit_value'] !== null ? (string) $row['accessory_unit_value'] : null,
            accessoryReturnDeadline: $row['accessory_return_deadline'] !== null ? new DateTimeImmutable((string) $row['accessory_return_deadline']) : null,
        );
    }
}
