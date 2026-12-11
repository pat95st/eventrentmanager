<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Pdo;

use App\Domain\CustomerPortal\CustomerPortalAccessRepositoryInterface;
use App\Domain\CustomerPortal\CustomerPortalSession;
use DateTimeImmutable;
use PDO;

final class MariadbCustomerPortalAccessRepository implements CustomerPortalAccessRepositoryInterface
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function isBlocked(string $customerId): bool
    {
        $stmt = $this->pdo->prepare('SELECT blocked FROM customer_portal_access WHERE customer_id = :id');
        $stmt->execute(['id' => $customerId]);

        return (bool) $stmt->fetchColumn();
    }

    public function setBlocked(string $customerId, bool $blocked): void
    {
        $this->pdo->prepare(
            'INSERT INTO customer_portal_access (customer_id, blocked) VALUES (:id, :blocked)
             ON DUPLICATE KEY UPDATE blocked = VALUES(blocked)'
        )->execute(['id' => $customerId, 'blocked' => $blocked ? 1 : 0]);
    }

    public function customerIdsByEmail(string $email): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id FROM customers WHERE LOWER(TRIM(email)) = :email1
             UNION
             SELECT customer_id FROM customer_contacts WHERE LOWER(TRIM(email)) = :email2'
        );
        $normalized = mb_strtolower(trim($email));
        $stmt->execute(['email1' => $normalized, 'email2' => $normalized]);

        return array_values(array_map('strval', $stmt->fetchAll(PDO::FETCH_COLUMN)));
    }

    public function addLoginToken(string $id, string $customerId, string $email, string $tokenHash, DateTimeImmutable $expiresAt): void
    {
        $this->pdo->prepare(
            'INSERT INTO customer_portal_login_tokens (id, customer_id, email, token_hash, expires_at)
             VALUES (:id, :customer, :email, :hash, :expires)'
        )->execute([
            'id' => $id,
            'customer' => $customerId,
            'email' => $email,
            'hash' => $tokenHash,
            'expires' => $expiresAt->format('Y-m-d H:i:s'),
        ]);
    }

    public function consumeLoginToken(string $tokenHash, DateTimeImmutable $now): ?array
    {
        $update = $this->pdo->prepare(
            'UPDATE customer_portal_login_tokens SET used_at = :now
             WHERE token_hash = :hash AND used_at IS NULL AND expires_at > :now2'
        );
        $update->execute(['now' => $now->format('Y-m-d H:i:s'), 'hash' => $tokenHash, 'now2' => $now->format('Y-m-d H:i:s')]);
        if ($update->rowCount() !== 1) {
            return null;
        }

        $stmt = $this->pdo->prepare('SELECT customer_id, email FROM customer_portal_login_tokens WHERE token_hash = :hash');
        $stmt->execute(['hash' => $tokenHash]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row === false ? null : ['customerId' => (string) $row['customer_id'], 'email' => (string) $row['email']];
    }

    public function loginTokenUsable(string $tokenHash, DateTimeImmutable $now): bool
    {
        $stmt = $this->pdo->prepare(
            'SELECT 1 FROM customer_portal_login_tokens WHERE token_hash = :hash AND used_at IS NULL AND expires_at > :now'
        );
        $stmt->execute(['hash' => $tokenHash, 'now' => $now->format('Y-m-d H:i:s')]);

        return $stmt->fetchColumn() !== false;
    }

    public function addSession(string $id, string $customerId, string $email, string $tokenHash, DateTimeImmutable $expiresAt, ?string $ipAddress, ?string $userAgent): void
    {
        $this->pdo->prepare(
            'INSERT INTO customer_portal_sessions (id, customer_id, email, token_hash, expires_at, last_seen_at, ip_address, user_agent)
             VALUES (:id, :customer, :email, :hash, :expires, NOW(), :ip, :ua)'
        )->execute([
            'id' => $id,
            'customer' => $customerId,
            'email' => $email,
            'hash' => $tokenHash,
            'expires' => $expiresAt->format('Y-m-d H:i:s'),
            'ip' => $ipAddress,
            'ua' => $userAgent !== null ? mb_substr($userAgent, 0, 500) : null,
        ]);
    }

    public function findSessionByHash(string $tokenHash): ?CustomerPortalSession
    {
        $stmt = $this->pdo->prepare('SELECT * FROM customer_portal_sessions WHERE token_hash = :hash');
        $stmt->execute(['hash' => $tokenHash]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row === false) {
            return null;
        }

        return new CustomerPortalSession(
            id: (string) $row['id'],
            customerId: (string) $row['customer_id'],
            email: (string) $row['email'],
            expiresAt: new DateTimeImmutable((string) $row['expires_at']),
            lastSeenAt: new DateTimeImmutable((string) $row['last_seen_at']),
        );
    }

    public function touchSession(string $id, DateTimeImmutable $now): void
    {
        $this->pdo->prepare('UPDATE customer_portal_sessions SET last_seen_at = :now WHERE id = :id')
            ->execute(['now' => $now->format('Y-m-d H:i:s'), 'id' => $id]);
    }

    public function deleteSessionByHash(string $tokenHash): void
    {
        $this->pdo->prepare('DELETE FROM customer_portal_sessions WHERE token_hash = :hash')->execute(['hash' => $tokenHash]);
    }

    public function deleteSessionsOfCustomer(string $customerId): void
    {
        $this->pdo->prepare('DELETE FROM customer_portal_sessions WHERE customer_id = :id')->execute(['id' => $customerId]);
    }

    public function purgeExpired(DateTimeImmutable $now): void
    {
        $at = $now->format('Y-m-d H:i:s');
        $this->pdo->prepare('DELETE FROM customer_portal_login_tokens WHERE expires_at < :now')->execute(['now' => $at]);
        $this->pdo->prepare('DELETE FROM customer_portal_sessions WHERE expires_at < :now')->execute(['now' => $at]);
    }
}
