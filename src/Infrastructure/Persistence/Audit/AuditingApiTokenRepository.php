<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Audit;

use App\Application\Audit\AuditLogger;
use App\Application\Audit\AuditReferenceResolverInterface;
use App\Domain\Api\ApiToken;
use App\Domain\Api\ApiTokenRepositoryInterface;
use App\Domain\Audit\AuditEntityType;
use DateTimeImmutable;
use PDO;

/**
 * Audit log decorator for API tokens (the token hash is never stored).
 * Reads are delegated unchanged.
 */
final class AuditingApiTokenRepository implements ApiTokenRepositoryInterface
{
    private readonly AuditTable $table;

    public function __construct(
        private readonly ApiTokenRepositoryInterface $inner,
        PDO $pdo,
        AuditLogger $audit,
    ) {
        $this->table = new AuditTable(
            $pdo,
            $audit,
            AuditEntityType::API_TOKEN,
            'api_tokens',
            ['user_id' => AuditReferenceResolverInterface::USER],
            ignore: ['created_at', 'last_used_at'],
            labelColumns: ['name'],
        );
    }

    /**
     * @return ApiToken[] alphabetisch nach Name sortiert
     */
    public function findAll(): array
    {
        return $this->inner->findAll();
    }

    public function findById(string $id): ?ApiToken
    {
        return $this->inner->findById($id);
    }

    public function findByTokenHash(string $tokenHash): ?ApiToken
    {
        return $this->inner->findByTokenHash($tokenHash);
    }

    public function save(ApiToken $token): void
    {
        $this->table->save($token->id, fn () => $this->inner->save($token));
    }

    public function delete(string $id): void
    {
        $this->table->delete($id, fn () => $this->inner->delete($id));
    }

    public function touchLastUsed(string $id, DateTimeImmutable $at): void
    {
        $this->inner->touchLastUsed($id, $at);
    }

    public function deleteByOAuthGrant(string $grantId): void
    {
        $this->table->saveAll(fn () => $this->inner->deleteByOAuthGrant($grantId), 'oauth_grant_id', $grantId);
    }
}
