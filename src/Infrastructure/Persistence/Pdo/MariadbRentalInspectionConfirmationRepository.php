<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Pdo;

use App\Domain\Inspection\RentalInspectionConfirmation;
use App\Domain\Inspection\RentalInspectionConfirmationRepositoryInterface;
use DateTimeImmutable;
use PDO;

final class MariadbRentalInspectionConfirmationRepository implements RentalInspectionConfirmationRepositoryInterface
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function save(RentalInspectionConfirmation $confirmation): void
    {
        $this->pdo->prepare(
            'INSERT IGNORE INTO rental_inspection_confirmations (id, rental_id, inventory_number_id, inspection_type_id, issue, confirmed_by_user_id, confirmed_at)
             VALUES (:id, :rental_id, :inventory_number_id, :type_id, :issue, :user_id, :confirmed_at)'
        )->execute([
            'id' => $confirmation->id,
            'rental_id' => $confirmation->rentalId,
            'inventory_number_id' => $confirmation->inventoryNumberId,
            'type_id' => $confirmation->inspectionTypeId,
            'issue' => $confirmation->issue,
            'user_id' => $confirmation->confirmedByUserId,
            'confirmed_at' => $confirmation->confirmedAt->format('Y-m-d H:i:s'),
        ]);
    }

    public function findByRental(string $rentalId): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM rental_inspection_confirmations WHERE rental_id = :id');
        $stmt->execute(['id' => $rentalId]);

        return array_map(static fn (array $row) => new RentalInspectionConfirmation(
            $row['id'],
            $row['rental_id'],
            $row['inventory_number_id'],
            $row['inspection_type_id'],
            $row['issue'],
            $row['confirmed_by_user_id'],
            new DateTimeImmutable($row['confirmed_at']),
        ), $stmt->fetchAll(PDO::FETCH_ASSOC));
    }
}
