<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Pdo;

use App\Domain\Inspection\InspectionRelease;
use App\Domain\Inspection\InspectionReleaseRepositoryInterface;
use App\Domain\Inspection\InspectionReleaseScope;
use DateTimeImmutable;
use PDO;

final class MariadbInspectionReleaseRepository implements InspectionReleaseRepositoryInterface
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function save(InspectionRelease $release): void
    {
        $this->pdo->prepare(
            'INSERT INTO inspection_releases (id, inventory_number_id, inspection_type_id, scope, rental_id, valid_until, reason, released_by_user_id, released_at)
             VALUES (:id, :inventory_number_id, :type_id, :scope, :rental_id, :valid_until, :reason, :user_id, :released_at)'
        )->execute([
            'id' => $release->id,
            'inventory_number_id' => $release->inventoryNumberId,
            'type_id' => $release->inspectionTypeId,
            'scope' => $release->scope->value,
            'rental_id' => $release->rentalId,
            'valid_until' => $release->validUntil?->format('Y-m-d'),
            'reason' => $release->reason,
            'user_id' => $release->releasedByUserId,
            'released_at' => $release->releasedAt->format('Y-m-d H:i:s'),
        ]);
    }

    public function forUnits(array $inventoryNumberIds): array
    {
        if ($inventoryNumberIds === []) {
            return [];
        }
        $result = [];
        foreach (array_chunk(array_values(array_unique($inventoryNumberIds)), 500) as $chunk) {
            $stmt = $this->pdo->prepare('SELECT * FROM inspection_releases WHERE inventory_number_id IN (' . implode(',', array_fill(0, count($chunk), '?')) . ') ORDER BY released_at DESC');
            $stmt->execute($chunk);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $result[$row['inventory_number_id']][] = self::hydrate($row);
            }
        }

        return $result;
    }

    public function findByInventoryNumber(string $inventoryNumberId): array
    {
        return $this->forUnits([$inventoryNumberId])[$inventoryNumberId] ?? [];
    }

    /** @param array<string, mixed> $row */
    private static function hydrate(array $row): InspectionRelease
    {
        return new InspectionRelease(
            id: $row['id'],
            inventoryNumberId: $row['inventory_number_id'],
            inspectionTypeId: $row['inspection_type_id'],
            scope: InspectionReleaseScope::tryFrom((string) $row['scope']) ?? InspectionReleaseScope::Rental,
            rentalId: $row['rental_id'],
            validUntil: $row['valid_until'] !== null ? new DateTimeImmutable($row['valid_until']) : null,
            reason: $row['reason'],
            releasedByUserId: $row['released_by_user_id'],
            releasedAt: new DateTimeImmutable($row['released_at']),
        );
    }
}
