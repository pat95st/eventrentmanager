<?php

declare(strict_types=1);

namespace App\Domain\CustomerPortal;

use DateTimeImmutable;

/**
 * Sign-in data of the customer portal (Migration 206): per-customer block,
 * one-time sign-in links and sessions. Tokens are only stored as SHA-256
 * hashes.
 */
interface CustomerPortalAccessRepositoryInterface
{
    public function isBlocked(string $customerId): bool;

    public function setBlocked(string $customerId, bool $blocked): void;

    /**
     * Customers whose own address or one of whose contacts' addresses is
     * $email (case-insensitive).
     *
     * @return list<string> customer ids
     */
    public function customerIdsByEmail(string $email): array;

    public function addLoginToken(string $id, string $customerId, string $email, string $tokenHash, DateTimeImmutable $expiresAt): void;

    /**
     * Marks an unused, unexpired sign-in link as used (atomically) and
     * returns its customer and address; null if it cannot be used.
     *
     * @return array{customerId: string, email: string}|null
     */
    public function consumeLoginToken(string $tokenHash, DateTimeImmutable $now): ?array;

    /** Whether an unused, unexpired sign-in link with this hash exists. */
    public function loginTokenUsable(string $tokenHash, DateTimeImmutable $now): bool;

    public function addSession(string $id, string $customerId, string $email, string $tokenHash, DateTimeImmutable $expiresAt, ?string $ipAddress, ?string $userAgent): void;

    public function findSessionByHash(string $tokenHash): ?CustomerPortalSession;

    public function touchSession(string $id, DateTimeImmutable $now): void;

    public function deleteSessionByHash(string $tokenHash): void;

    /** Ends all sessions of a customer (e.g. when the access is blocked). */
    public function deleteSessionsOfCustomer(string $customerId): void;

    /** Removes expired sign-in links and sessions. */
    public function purgeExpired(DateTimeImmutable $now): void;
}
