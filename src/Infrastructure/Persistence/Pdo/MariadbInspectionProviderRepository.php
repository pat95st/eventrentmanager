<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Pdo;

use App\Domain\Inspection\InspectionProvider;
use App\Domain\Inspection\InspectionProviderRepositoryInterface;
use PDO;

final class MariadbInspectionProviderRepository implements InspectionProviderRepositoryInterface
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function save(InspectionProvider $provider): void
    {
        $this->pdo->prepare(
            'INSERT INTO inspection_providers (id, name, contact_person, street, postal_code, city, phone, email, notes, is_active)
             VALUES (:id, :name, :contact_person, :street, :postal_code, :city, :phone, :email, :notes, :is_active)
             ON DUPLICATE KEY UPDATE name = VALUES(name), contact_person = VALUES(contact_person), street = VALUES(street),
                postal_code = VALUES(postal_code), city = VALUES(city), phone = VALUES(phone), email = VALUES(email),
                notes = VALUES(notes), is_active = VALUES(is_active)'
        )->execute([
            'id' => $provider->id,
            'name' => $provider->name,
            'contact_person' => $provider->contactPerson,
            'street' => $provider->street,
            'postal_code' => $provider->postalCode,
            'city' => $provider->city,
            'phone' => $provider->phone,
            'email' => $provider->email,
            'notes' => $provider->notes,
            'is_active' => (int) $provider->isActive,
        ]);
        $this->pdo->prepare('DELETE FROM inspection_provider_types WHERE provider_id = :id')->execute(['id' => $provider->id]);
        $insert = $this->pdo->prepare('INSERT INTO inspection_provider_types (provider_id, inspection_type_id) VALUES (:provider, :type)');
        foreach (array_unique($provider->inspectionTypeIds) as $typeId) {
            $insert->execute(['provider' => $provider->id, 'type' => $typeId]);
        }
    }

    public function findById(string $id): ?InspectionProvider
    {
        foreach ($this->findAll() as $provider) {
            if ($provider->id === $id) {
                return $provider;
            }
        }

        return null;
    }

    public function findAll(bool $onlyActive = false): array
    {
        $types = [];
        foreach ($this->pdo->query('SELECT provider_id, inspection_type_id FROM inspection_provider_types')->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $types[$row['provider_id']][] = $row['inspection_type_id'];
        }
        $rows = $this->pdo->query('SELECT * FROM inspection_providers' . ($onlyActive ? ' WHERE is_active = 1' : '') . ' ORDER BY name')->fetchAll(PDO::FETCH_ASSOC);

        return array_map(static fn (array $row) => new InspectionProvider(
            id: $row['id'],
            name: $row['name'],
            contactPerson: $row['contact_person'],
            street: $row['street'],
            postalCode: $row['postal_code'],
            city: $row['city'],
            phone: $row['phone'],
            email: $row['email'],
            notes: $row['notes'],
            isActive: (bool) $row['is_active'],
            inspectionTypeIds: $types[$row['id']] ?? [],
        ), $rows);
    }

    public function isUsed(string $id): bool
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM inspections WHERE provider_id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);

        return $stmt->fetchColumn() !== false;
    }

    public function delete(string $id): void
    {
        $this->pdo->prepare('DELETE FROM inspection_providers WHERE id = :id')->execute(['id' => $id]);
    }
}
