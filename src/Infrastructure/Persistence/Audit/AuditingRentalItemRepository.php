<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Audit;

use App\Application\Audit\AuditLogger;
use App\Application\Audit\AuditReferenceResolverInterface;
use App\Domain\Audit\AuditEntityType;
use App\Domain\Rental\RentalItem;
use App\Domain\Rental\RentalItemRepositoryInterface;
use PDO;

/**
 * Audit log decorator for the booked articles of an event (article and quantities), recorded on the event.
 * Reads are delegated unchanged.
 */
final class AuditingRentalItemRepository implements RentalItemRepositoryInterface
{
    private readonly AuditTable $table;

    public function __construct(
        private readonly RentalItemRepositoryInterface $inner,
        PDO $pdo,
        AuditLogger $audit,
    ) {
        $this->table = new AuditTable(
            $pdo,
            $audit,
            AuditEntityType::RENTAL,
            'rentals',
            ['article_id' => AuditReferenceResolverInterface::ARTICLE],
            labelColumns: ['event_name'],
            children: [
                'items' => ['table' => 'rental_items', 'fk' => 'rental_id', 'order' => 'created_at, id', 'key' => 'id', 'only' => ['article_id', 'quantity', 'tour_extra_quantity']],
            ],
        );
    }

    public function save(RentalItem $item): void
    {
        $this->table->saveChildren('items', $item->rentalId, fn () => $this->inner->save($item));
    }

    public function findById(string $id): ?RentalItem
    {
        return $this->inner->findById($id);
    }

    /**
     * @return RentalItem[]
     */
    public function findByRental(string $rentalId): array
    {
        return $this->inner->findByRental($rentalId);
    }

    public function findByRentalAndArticle(string $rentalId, string $articleId): ?RentalItem
    {
        return $this->inner->findByRentalAndArticle($rentalId, $articleId);
    }

    public function findByArticle(string $articleId): array
    {
        return $this->inner->findByArticle($articleId);
    }

    public function isUsedByArticle(string $articleId): bool
    {
        return $this->inner->isUsedByArticle($articleId);
    }

    public function delete(string $id): void
    {
        $this->table->saveChild('items', $id, fn () => $this->inner->delete($id));
    }
}
