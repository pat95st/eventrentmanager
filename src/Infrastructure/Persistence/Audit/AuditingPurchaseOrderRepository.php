<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Audit;

use App\Application\Audit\AuditLogger;
use App\Application\Audit\AuditReferenceResolverInterface;
use App\Domain\Audit\AuditAction;
use App\Domain\Audit\AuditEntityType;
use App\Domain\Purchase\PurchaseOrder;
use App\Domain\Purchase\PurchaseOrderItem;
use App\Domain\Purchase\PurchaseOrderRepositoryInterface;
use App\Domain\Purchase\PurchaseOrderStatus;
use PDO;

/**
 * Audit log decorator for purchase orders and their positions.
 * Reads are delegated unchanged.
 */
final class AuditingPurchaseOrderRepository implements PurchaseOrderRepositoryInterface
{
    private readonly AuditTable $table;

    public function __construct(
        private readonly PurchaseOrderRepositoryInterface $inner,
        PDO $pdo,
        AuditLogger $audit,
    ) {
        $this->table = new AuditTable(
            $pdo,
            $audit,
            AuditEntityType::PURCHASE_ORDER,
            'purchase_orders',
            ['supplier_id' => AuditReferenceResolverInterface::SUPPLIER, 'article_id' => AuditReferenceResolverInterface::ARTICLE],
            children: [
                'items' => ['table' => 'purchase_order_items', 'fk' => 'purchase_order_id', 'order' => 'id', 'key' => 'id'],
            ],
            transitions: [
                ['status', 'ordered', AuditAction::ISSUED],
                ['status', 'cancelled', AuditAction::CANCELLED],
            ],
        );
    }

    public function save(PurchaseOrder $order): void
    {
        $this->table->save($order->id, fn () => $this->inner->save($order));
    }

    public function findById(string $id): ?PurchaseOrder
    {
        return $this->inner->findById($id);
    }

    /**
     * @return PurchaseOrder[] sortiert nach Erstellungsdatum absteigend (neueste zuerst), höchstens $limit Zeilen ab $offset
     */
    public function search(?string $searchTerm, ?PurchaseOrderStatus $status, int $limit, int $offset): array
    {
        return $this->inner->search($searchTerm, $status, $limit, $offset);
    }

    public function countSearch(?string $searchTerm, ?PurchaseOrderStatus $status): int
    {
        return $this->inner->countSearch($searchTerm, $status);
    }

    public function delete(string $id): void
    {
        $this->table->delete($id, fn () => $this->inner->delete($id));
    }

    /**
     * @return PurchaseOrderItem[]
     */
    public function findItemsByOrder(string $purchaseOrderId): array
    {
        return $this->inner->findItemsByOrder($purchaseOrderId);
    }

    public function findItemById(string $id): ?PurchaseOrderItem
    {
        return $this->inner->findItemById($id);
    }

    public function saveItem(PurchaseOrderItem $item): void
    {
        $this->table->saveChildren('items', $item->purchaseOrderId, fn () => $this->inner->saveItem($item));
    }

    /**
     * @param PurchaseOrderItem[] $items
     */
    public function replaceItems(string $purchaseOrderId, array $items): void
    {
        $this->table->saveChildren('items', $purchaseOrderId, fn () => $this->inner->replaceItems($purchaseOrderId, $items));
    }
}
