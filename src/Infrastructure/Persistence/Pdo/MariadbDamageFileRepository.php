<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Pdo;

use App\Domain\Damage\DamageFile;
use App\Domain\Damage\DamageFileRepositoryInterface;
use DateTimeImmutable;
use PDO;

final class MariadbDamageFileRepository implements DamageFileRepositoryInterface
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function add(DamageFile $file): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO damage_files (id, damage_id, original_filename, stored_filename, mime_type, size_bytes, uploaded_at)
             VALUES (:id, :damage_id, :original_filename, :stored_filename, :mime_type, :size_bytes, :uploaded_at)'
        );
        $stmt->execute([
            'id' => $file->id,
            'damage_id' => $file->damageId,
            'original_filename' => $file->originalFilename,
            'stored_filename' => $file->storedFilename,
            'mime_type' => $file->mimeType,
            'size_bytes' => $file->sizeBytes,
            'uploaded_at' => $file->uploadedAt->format('Y-m-d H:i:s'),
        ]);
    }

    public function findById(string $id): ?DamageFile
    {
        $stmt = $this->pdo->prepare('SELECT * FROM damage_files WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row ? $this->hydrate($row) : null;
    }

    public function findByDamage(string $damageId): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM damage_files WHERE damage_id = :damage_id ORDER BY uploaded_at ASC, id ASC');
        $stmt->execute(['damage_id' => $damageId]);

        return array_map($this->hydrate(...), $stmt->fetchAll());
    }

    public function delete(string $id): void
    {
        $stmt = $this->pdo->prepare('DELETE FROM damage_files WHERE id = :id');
        $stmt->execute(['id' => $id]);
    }

    /** @param array<string, mixed> $row */
    private function hydrate(array $row): DamageFile
    {
        return new DamageFile(
            id: (string) $row['id'],
            damageId: (string) $row['damage_id'],
            originalFilename: (string) $row['original_filename'],
            storedFilename: (string) $row['stored_filename'],
            mimeType: (string) $row['mime_type'],
            sizeBytes: (int) $row['size_bytes'],
            uploadedAt: new DateTimeImmutable((string) $row['uploaded_at']),
        );
    }
}
