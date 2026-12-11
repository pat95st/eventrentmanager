<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Pdo;

use App\Domain\Subrental\Subrental;
use App\Domain\Subrental\SubrentalFilter;
use App\Domain\Subrental\SubrentalItem;
use App\Domain\Subrental\SubrentalPricingMode;
use App\Domain\Subrental\SubrentalRepositoryInterface;
use App\Domain\Subrental\SubrentalStatus;
use DateTimeImmutable;
use PDO;

/** Subrentals and their positions (migration 199). */
final class MariadbSubrentalRepository implements SubrentalRepositoryInterface
{
    private const COLUMNS = [
        'subrental_number', 'supplier_id', 'rental_id', 'status', 'rent_from', 'rent_until', 'return_due_at',
        'direct_billing', 'extra_costs', 'extra_costs_note', 'receipt_id', 'actual_cost', 'note', 'ordered_at',
        'returned_at', 'due_reminder_sent_at', 'overdue_reminder_sent_at', 'created_at', 'updated_at',
    ];

    public function __construct(private readonly PDO $pdo)
    {
    }

    public function save(Subrental $subrental): void
    {
        $values = [
            'subrental_number' => $subrental->subrentalNumber,
            'supplier_id' => $subrental->supplierId,
            'rental_id' => $subrental->rentalId,
            'status' => $subrental->status->value,
            'rent_from' => $subrental->rentFrom->format('Y-m-d'),
            'rent_until' => $subrental->rentUntil->format('Y-m-d'),
            'return_due_at' => $subrental->returnDueAt->format('Y-m-d H:i:s'),
            'direct_billing' => $subrental->directBilling ? 1 : 0,
            'extra_costs' => $subrental->extraCosts,
            'extra_costs_note' => $subrental->extraCostsNote,
            'receipt_id' => $subrental->receiptId,
            'actual_cost' => $subrental->actualCost,
            'note' => $subrental->note,
            'ordered_at' => $subrental->orderedAt?->format('Y-m-d H:i:s'),
            'returned_at' => $subrental->returnedAt?->format('Y-m-d H:i:s'),
            'due_reminder_sent_at' => $subrental->dueReminderSentAt?->format('Y-m-d H:i:s'),
            'overdue_reminder_sent_at' => $subrental->overdueReminderSentAt?->format('Y-m-d H:i:s'),
            'created_at' => $subrental->createdAt->format('Y-m-d H:i:s'),
            'updated_at' => $subrental->updatedAt->format('Y-m-d H:i:s'),
        ];

        $updates = [];
        foreach (self::COLUMNS as $column) {
            if ($column !== 'created_at' && $column !== 'subrental_number') {
                $updates[] = $column . ' = VALUES(' . $column . ')';
            }
        }

        $stmt = $this->pdo->prepare(
            'INSERT INTO subrentals (id, ' . implode(', ', self::COLUMNS) . ')
             VALUES (:id, :' . implode(', :', self::COLUMNS) . ')
             ON DUPLICATE KEY UPDATE ' . implode(', ', $updates)
        );
        $stmt->execute(['id' => $subrental->id] + $values);
    }

    public function findById(string $id): ?Subrental
    {
        $stmt = $this->pdo->prepare('SELECT * FROM subrentals WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row ? $this->hydrate($row) : null;
    }

    public function delete(string $id): void
    {
        $stmt = $this->pdo->prepare('DELETE FROM subrentals WHERE id = :id');
        $stmt->execute(['id' => $id]);
    }

    public function search(SubrentalFilter $filter, int $limit, int $offset): array
    {
        [$where, $params] = $this->buildWhere($filter);
        $order = $filter->returnDueBefore !== null ? 'sr.return_due_at ASC' : 'sr.rent_from DESC, sr.created_at DESC';
        $stmt = $this->pdo->prepare(
            'SELECT sr.* FROM subrentals sr LEFT JOIN suppliers s ON s.id = sr.supplier_id LEFT JOIN rentals r ON r.id = sr.rental_id'
            . $where . ' ORDER BY ' . $order . ' LIMIT :limit OFFSET :offset'
        );
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value);
        }
        $stmt->bindValue('limit', max(0, $limit), PDO::PARAM_INT);
        $stmt->bindValue('offset', max(0, $offset), PDO::PARAM_INT);
        $stmt->execute();

        return array_map($this->hydrate(...), $stmt->fetchAll());
    }

    public function countSearch(SubrentalFilter $filter): int
    {
        [$where, $params] = $this->buildWhere($filter);
        $stmt = $this->pdo->prepare(
            'SELECT COUNT(*) FROM subrentals sr LEFT JOIN suppliers s ON s.id = sr.supplier_id LEFT JOIN rentals r ON r.id = sr.rental_id' . $where
        );
        $stmt->execute($params);

        return (int) $stmt->fetchColumn();
    }

    public function findByRental(string $rentalId): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM subrentals WHERE rental_id = :rental_id ORDER BY rent_from, created_at');
        $stmt->execute(['rental_id' => $rentalId]);

        return array_map($this->hydrate(...), $stmt->fetchAll());
    }

    public function findBySupplier(string $supplierId): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM subrentals WHERE supplier_id = :supplier_id ORDER BY rent_from DESC, created_at DESC');
        $stmt->execute(['supplier_id' => $supplierId]);

        return array_map($this->hydrate(...), $stmt->fetchAll());
    }

    public function findActiveOverlapping(DateTimeImmutable $from, DateTimeImmutable $until): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT * FROM subrentals
             WHERE status IN ('ordered', 'received', 'returned', 'completed')
               AND rent_from <= :until AND rent_until >= :from
             ORDER BY rent_from, created_at"
        );
        $stmt->execute(['from' => $from->format('Y-m-d'), 'until' => $until->format('Y-m-d')]);

        return array_map($this->hydrate(...), $stmt->fetchAll());
    }

    public function findAwaitingReturnDueBefore(DateTimeImmutable $before): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT * FROM subrentals WHERE status IN ('ordered', 'received') AND return_due_at < :before ORDER BY return_due_at"
        );
        $stmt->execute(['before' => $before->format('Y-m-d H:i:s')]);

        return array_map($this->hydrate(...), $stmt->fetchAll());
    }

    public function findItemsBySubrental(string $subrentalId): array
    {
        return $this->findItemsBySubrentals([$subrentalId])[$subrentalId] ?? [];
    }

    public function findItemsBySubrentals(array $subrentalIds): array
    {
        $subrentalIds = array_values(array_unique($subrentalIds));
        if ($subrentalIds === []) {
            return [];
        }
        $placeholders = implode(', ', array_fill(0, count($subrentalIds), '?'));
        $stmt = $this->pdo->prepare('SELECT * FROM subrental_items WHERE subrental_id IN (' . $placeholders . ') ORDER BY sort_order, id');
        $stmt->execute($subrentalIds);

        $result = [];
        foreach ($stmt->fetchAll() as $row) {
            $item = $this->hydrateItem($row);
            $result[$item->subrentalId][] = $item;
        }

        return $result;
    }

    public function findLatestPositionsForArticles(array $articleIds, int $limitPerArticle): array
    {
        $result = [];
        $stmt = $this->pdo->prepare(
            "SELECT sr.*, si.id AS item_id, si.subrental_id, si.sort_order, si.article_id, si.description, si.quantity,
                    si.pricing_mode, si.unit_price, si.received_quantity, si.returned_quantity, si.supplier_serials
             FROM subrental_items si
             JOIN subrentals sr ON sr.id = si.subrental_id
             WHERE si.article_id = :article_id AND sr.status <> 'cancelled'
             ORDER BY sr.rent_from DESC, sr.created_at DESC
             LIMIT :limit"
        );
        foreach (array_values(array_unique($articleIds)) as $articleId) {
            $stmt->bindValue('article_id', $articleId);
            $stmt->bindValue('limit', max(1, $limitPerArticle), PDO::PARAM_INT);
            $stmt->execute();
            foreach ($stmt->fetchAll() as $row) {
                $result[$articleId][] = [$this->hydrate($row), $this->hydrateItem(['id' => $row['item_id']] + $row)];
            }
        }

        return $result;
    }

    public function findItemById(string $id): ?SubrentalItem
    {
        $stmt = $this->pdo->prepare('SELECT * FROM subrental_items WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row ? $this->hydrateItem($row) : null;
    }

    public function isArticleUsed(string $articleId): bool
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM subrental_items WHERE article_id = :article_id LIMIT 1');
        $stmt->execute(['article_id' => $articleId]);

        return $stmt->fetchColumn() !== false;
    }

    public function saveItem(SubrentalItem $item): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO subrental_items (id, subrental_id, sort_order, article_id, description, quantity, pricing_mode, unit_price,
                received_quantity, returned_quantity, supplier_serials)
             VALUES (:id, :subrental_id, :sort_order, :article_id, :description, :quantity, :pricing_mode, :unit_price,
                :received_quantity, :returned_quantity, :supplier_serials)
             ON DUPLICATE KEY UPDATE sort_order = VALUES(sort_order), article_id = VALUES(article_id), description = VALUES(description),
                quantity = VALUES(quantity), pricing_mode = VALUES(pricing_mode), unit_price = VALUES(unit_price),
                received_quantity = VALUES(received_quantity), returned_quantity = VALUES(returned_quantity),
                supplier_serials = VALUES(supplier_serials)'
        );
        $stmt->execute($this->itemParams($item));
    }

    public function replaceItems(string $subrentalId, array $items): void
    {
        $ownTransaction = !$this->pdo->inTransaction();
        if ($ownTransaction) {
            $this->pdo->beginTransaction();
        }

        try {
            $existingIds = array_map(static fn (SubrentalItem $item) => $item->id, $items);
            // Keep rows that are passed again (issues reference them), delete the others.
            $delete = $this->pdo->prepare('SELECT id FROM subrental_items WHERE subrental_id = :subrental_id');
            $delete->execute(['subrental_id' => $subrentalId]);
            foreach ($delete->fetchAll(PDO::FETCH_COLUMN) as $id) {
                if (!in_array($id, $existingIds, true)) {
                    $this->pdo->prepare('DELETE FROM subrental_items WHERE id = :id')->execute(['id' => $id]);
                }
            }
            foreach ($items as $item) {
                $this->saveItem($item);
            }

            if ($ownTransaction) {
                $this->pdo->commit();
            }
        } catch (\Throwable $e) {
            if ($ownTransaction && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            throw $e;
        }
    }

    /** @return array{0: string, 1: array<string, mixed>} */
    private function buildWhere(SubrentalFilter $filter): array
    {
        $conditions = [];
        $params = [];

        if ($filter->search !== null && trim($filter->search) !== '') {
            $conditions[] = '(sr.subrental_number LIKE :search OR s.name LIKE :search2 OR r.event_name LIKE :search3 OR sr.note LIKE :search4
                OR EXISTS (SELECT 1 FROM subrental_items si LEFT JOIN articles a ON a.id = si.article_id
                           WHERE si.subrental_id = sr.id AND (a.name LIKE :search5 OR si.description LIKE :search6)))';
            $like = '%' . trim($filter->search) . '%';
            foreach (['search', 'search2', 'search3', 'search4', 'search5', 'search6'] as $key) {
                $params[$key] = $like;
            }
        }
        if ($filter->status !== null) {
            $conditions[] = 'sr.status = :status';
            $params['status'] = $filter->status->value;
        }
        if ($filter->supplierId !== null) {
            $conditions[] = 'sr.supplier_id = :supplier_id';
            $params['supplier_id'] = $filter->supplierId;
        }
        if ($filter->from !== null) {
            $conditions[] = 'sr.rent_until >= :from';
            $params['from'] = $filter->from->format('Y-m-d');
        }
        if ($filter->until !== null) {
            $conditions[] = 'sr.rent_from <= :until';
            $params['until'] = $filter->until->format('Y-m-d');
        }
        if ($filter->returnDueBefore !== null) {
            $conditions[] = "sr.status IN ('ordered', 'received') AND sr.return_due_at < :due_before";
            $params['due_before'] = $filter->returnDueBefore->format('Y-m-d H:i:s');
        }

        return [$conditions === [] ? '' : ' WHERE ' . implode(' AND ', $conditions), $params];
    }

    /** @return array<string, mixed> */
    private function itemParams(SubrentalItem $item): array
    {
        return [
            'id' => $item->id,
            'subrental_id' => $item->subrentalId,
            'sort_order' => $item->sortOrder,
            'article_id' => $item->articleId,
            'description' => $item->description,
            'quantity' => $item->quantity,
            'pricing_mode' => $item->pricingMode->value,
            'unit_price' => $item->unitPrice,
            'received_quantity' => $item->receivedQuantity,
            'returned_quantity' => $item->returnedQuantity,
            'supplier_serials' => $item->supplierSerials,
        ];
    }

    /** @param array<string, mixed> $row */
    private function hydrate(array $row): Subrental
    {
        return new Subrental(
            id: (string) $row['id'],
            subrentalNumber: (string) $row['subrental_number'],
            supplierId: (string) $row['supplier_id'],
            rentalId: $row['rental_id'] !== null ? (string) $row['rental_id'] : null,
            status: SubrentalStatus::tryFrom((string) $row['status']) ?? SubrentalStatus::Draft,
            rentFrom: new DateTimeImmutable((string) $row['rent_from']),
            rentUntil: new DateTimeImmutable((string) $row['rent_until']),
            returnDueAt: new DateTimeImmutable((string) $row['return_due_at']),
            directBilling: (bool) $row['direct_billing'],
            extraCosts: (string) $row['extra_costs'],
            extraCostsNote: $row['extra_costs_note'] !== null ? (string) $row['extra_costs_note'] : null,
            receiptId: $row['receipt_id'] !== null ? (string) $row['receipt_id'] : null,
            actualCost: $row['actual_cost'] !== null ? (string) $row['actual_cost'] : null,
            note: $row['note'] !== null ? (string) $row['note'] : null,
            orderedAt: $row['ordered_at'] !== null ? new DateTimeImmutable((string) $row['ordered_at']) : null,
            returnedAt: $row['returned_at'] !== null ? new DateTimeImmutable((string) $row['returned_at']) : null,
            createdAt: new DateTimeImmutable((string) $row['created_at']),
            updatedAt: new DateTimeImmutable((string) $row['updated_at']),
            dueReminderSentAt: $row['due_reminder_sent_at'] !== null ? new DateTimeImmutable((string) $row['due_reminder_sent_at']) : null,
            overdueReminderSentAt: $row['overdue_reminder_sent_at'] !== null ? new DateTimeImmutable((string) $row['overdue_reminder_sent_at']) : null,
        );
    }

    /** @param array<string, mixed> $row */
    private function hydrateItem(array $row): SubrentalItem
    {
        return new SubrentalItem(
            id: (string) $row['id'],
            subrentalId: (string) $row['subrental_id'],
            sortOrder: (int) $row['sort_order'],
            articleId: $row['article_id'] !== null ? (string) $row['article_id'] : null,
            description: $row['description'] !== null ? (string) $row['description'] : null,
            quantity: (int) $row['quantity'],
            pricingMode: SubrentalPricingMode::tryFrom((string) $row['pricing_mode']) ?? SubrentalPricingMode::Flat,
            unitPrice: (string) $row['unit_price'],
            receivedQuantity: (int) $row['received_quantity'],
            returnedQuantity: (int) $row['returned_quantity'],
            supplierSerials: $row['supplier_serials'] !== null ? (string) $row['supplier_serials'] : null,
        );
    }
}
