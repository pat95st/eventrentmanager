<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Audit;

use App\Application\Audit\AuditLogger;
use App\Domain\Audit\AuditEntityType;
use App\Domain\User\User;
use App\Domain\User\UserRepositoryInterface;
use PDO;

/**
 * Audit log decorator for users, including their permissions (secrets are never stored).
 * Reads are delegated unchanged.
 */
final class AuditingUserRepository implements UserRepositoryInterface
{
    private readonly AuditTable $table;

    public function __construct(
        private readonly UserRepositoryInterface $inner,
        PDO $pdo,
        AuditLogger $audit,
    ) {
        $this->table = new AuditTable(
            $pdo,
            $audit,
            AuditEntityType::USER,
            'users',
            ignore: ['created_at', 'updated_at', 'default_page_size', 'locale', 'dashboard_widgets', 'dashboard_layout', 'onboarding_tour_completed_at'],
            labelColumns: ['email'],
        );
    }

    public function save(User $user): void
    {
        $this->table->save($user->id, fn () => $this->inner->save($user));
    }

    public function findById(string $id): ?User
    {
        return $this->inner->findById($id);
    }

    public function findByEmail(string $email): ?User
    {
        return $this->inner->findByEmail($email);
    }

    public function existsByEmail(string $email, ?string $excludingId = null): bool
    {
        return $this->inner->existsByEmail($email, $excludingId);
    }

    /**
     * @return User[] sortiert nach E-Mail-Adresse, höchstens $limit Zeilen ab $offset
     */
    public function findAll(int $limit, int $offset): array
    {
        return $this->inner->findAll($limit, $offset);
    }

    /**
     * @return User[]
     */
    public function findAllActive(): array
    {
        return $this->inner->findAllActive();
    }

    public function countAll(): int
    {
        return $this->inner->countAll();
    }

    public function delete(string $id): void
    {
        $this->table->delete($id, fn () => $this->inner->delete($id));
    }

    public function countActiveAdministrators(?string $excludingId = null): int
    {
        return $this->inner->countActiveAdministrators($excludingId);
    }
}
