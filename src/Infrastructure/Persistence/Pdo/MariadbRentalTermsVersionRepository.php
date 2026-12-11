<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Pdo;

use App\Domain\Settings\RentalTermsVersion;
use App\Domain\Settings\RentalTermsVersionRepositoryInterface;
use DateTimeImmutable;
use PDO;

final class MariadbRentalTermsVersionRepository implements RentalTermsVersionRepositoryInterface
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function add(RentalTermsVersion $version): void
    {
        $this->pdo->prepare(
            'INSERT INTO rental_terms_versions (id, version_number, terms_markdown, created_at)
             VALUES (:id, :version_number, :terms_markdown, :created_at)'
        )->execute([
            'id' => $version->id,
            'version_number' => $version->versionNumber,
            'terms_markdown' => $version->termsMarkdown,
            'created_at' => $version->createdAt->format('Y-m-d H:i:s'),
        ]);
    }

    public function findById(string $id): ?RentalTermsVersion
    {
        $stmt = $this->pdo->prepare('SELECT * FROM rental_terms_versions WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row ? $this->hydrate($row) : null;
    }

    public function latest(): ?RentalTermsVersion
    {
        $row = $this->pdo->query('SELECT * FROM rental_terms_versions ORDER BY version_number DESC LIMIT 1')->fetch();

        return $row ? $this->hydrate($row) : null;
    }

    public function all(): array
    {
        return array_map(
            $this->hydrate(...),
            $this->pdo->query('SELECT * FROM rental_terms_versions ORDER BY version_number DESC')->fetchAll(),
        );
    }

    /** @param array<string, mixed> $row */
    private function hydrate(array $row): RentalTermsVersion
    {
        return new RentalTermsVersion(
            id: $row['id'],
            versionNumber: (int) $row['version_number'],
            termsMarkdown: $row['terms_markdown'],
            createdAt: new DateTimeImmutable($row['created_at']),
        );
    }
}
