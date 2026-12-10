<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Audit;

use App\Application\Audit\AuditLogger;
use App\Application\Audit\AuditReferenceResolverInterface;
use App\Domain\Audit\AuditEntityType;
use App\Domain\Rental\Rental;
use App\Domain\Rental\RentalRepositoryInterface;
use DateTimeImmutable;
use PDO;

/**
 * Audit log decorator for events (rentals): only the price-relevant fields are recorded.
 * Reads are delegated unchanged.
 */
final class AuditingRentalRepository implements RentalRepositoryInterface
{
    private readonly AuditTable $table;

    public function __construct(
        private readonly RentalRepositoryInterface $inner,
        PDO $pdo,
        AuditLogger $audit,
    ) {
        $this->table = new AuditTable(
            $pdo,
            $audit,
            AuditEntityType::RENTAL,
            'rentals',
            ['customer_id' => AuditReferenceResolverInterface::CUSTOMER, 'venue_id' => AuditReferenceResolverInterface::VENUE],
            only: ['customer_id', 'venue_id', 'start_date', 'end_date', 'deployment_days', 'travel_costs_enabled', 'travel_costs_mode'],
            labelColumns: ['event_name'],
        );
    }

    public function save(Rental $rental): void
    {
        $this->table->save($rental->id, fn () => $this->inner->save($rental));
    }

    public function findById(string $id): ?Rental
    {
        return $this->inner->findById($id);
    }

    /**
     * @return Rental[] sortiert nach Startdatum absteigend (neueste zuerst), höchstens $limit Zeilen ab $offset
     */
    public function search(?string $searchTerm, ?string $customerId, int $limit, int $offset): array
    {
        return $this->inner->search($searchTerm, $customerId, $limit, $offset);
    }

    public function countSearch(?string $searchTerm, ?string $customerId): int
    {
        return $this->inner->countSearch($searchTerm, $customerId);
    }

    /**
     * @return Rental[]
     */
    public function findOverlapping(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        return $this->inner->findOverlapping($from, $to);
    }

    /**
     * @return Rental[] sortiert nach Startdatum absteigend (neueste zuerst)
     */
    public function findByVenue(string $venueId): array
    {
        return $this->inner->findByVenue($venueId);
    }

    /**
     * @return Rental[] sorted by start date ascending
     */
    public function findBySeries(string $seriesId): array
    {
        return $this->inner->findBySeries($seriesId);
    }

    /**
     * @return Rental[] sorted by start date descending
     */
    public function findTours(): array
    {
        return $this->inner->findTours();
    }

    public function delete(string $id): void
    {
        $this->table->delete($id, fn () => $this->inner->delete($id));
    }

    /**
     * @param string[] $categoryIds
     * @return Rental[] sortiert nach Startdatum aufsteigend
     */
    public function searchForCalendar(array $categoryIds, ?string $manufacturerId, ?string $warehouseId, ?string $venueId, ?DateTimeImmutable $rangeStart, ?DateTimeImmutable $rangeEnd): array
    {
        return $this->inner->searchForCalendar($categoryIds, $manufacturerId, $warehouseId, $venueId, $rangeStart, $rangeEnd);
    }

    /**
     * @return Rental[]
     */
    public function findPickupsDueForReminder(DateTimeImmutable $now, int $leadHours): array
    {
        return $this->inner->findPickupsDueForReminder($now, $leadHours);
    }

    /**
     * @return Rental[]
     */
    public function findReturnsDueForReminder(DateTimeImmutable $now, int $leadHours): array
    {
        return $this->inner->findReturnsDueForReminder($now, $leadHours);
    }

    /**
     * @return Rental[]
     */
    public function findChecklistsDueForReminder(DateTimeImmutable $now, int $leadHours): array
    {
        return $this->inner->findChecklistsDueForReminder($now, $leadHours);
    }
}
