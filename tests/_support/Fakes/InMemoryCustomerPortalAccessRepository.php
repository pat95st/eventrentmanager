<?php

declare(strict_types=1);

namespace Tests\Support\Fakes;

use App\Domain\CustomerPortal\CustomerPortalAccessRepositoryInterface;
use App\Domain\CustomerPortal\CustomerPortalSession;
use DateTimeImmutable;

/** In-memory test double for CustomerPortalAccessRepositoryInterface. */
final class InMemoryCustomerPortalAccessRepository implements CustomerPortalAccessRepositoryInterface
{
    /** @var array<string, bool> */
    public array $blocked = [];
    /** @var array<string, list<string>> lower-case address => customer ids */
    public array $addresses = [];
    /** @var array<string, array{customerId: string, email: string, expiresAt: DateTimeImmutable, used: bool}> */
    public array $loginTokens = [];
    /** @var array<string, CustomerPortalSession> token hash => session */
    public array $sessions = [];
    /** @var list<string> */
    public array $touched = [];

    public function isBlocked(string $customerId): bool
    {
        return $this->blocked[$customerId] ?? false;
    }

    public function setBlocked(string $customerId, bool $blocked): void
    {
        $this->blocked[$customerId] = $blocked;
    }

    public function customerIdsByEmail(string $email): array
    {
        return $this->addresses[mb_strtolower(trim($email))] ?? [];
    }

    public function addLoginToken(string $id, string $customerId, string $email, string $tokenHash, DateTimeImmutable $expiresAt): void
    {
        $this->loginTokens[$tokenHash] = ['customerId' => $customerId, 'email' => $email, 'expiresAt' => $expiresAt, 'used' => false];
    }

    public function consumeLoginToken(string $tokenHash, DateTimeImmutable $now): ?array
    {
        if (!$this->loginTokenUsable($tokenHash, $now)) {
            return null;
        }
        $this->loginTokens[$tokenHash]['used'] = true;

        return ['customerId' => $this->loginTokens[$tokenHash]['customerId'], 'email' => $this->loginTokens[$tokenHash]['email']];
    }

    public function loginTokenUsable(string $tokenHash, DateTimeImmutable $now): bool
    {
        $token = $this->loginTokens[$tokenHash] ?? null;

        return $token !== null && !$token['used'] && $token['expiresAt'] > $now;
    }

    public function addSession(string $id, string $customerId, string $email, string $tokenHash, DateTimeImmutable $expiresAt, ?string $ipAddress, ?string $userAgent): void
    {
        $this->sessions[$tokenHash] = new CustomerPortalSession($id, $customerId, $email, $expiresAt, new DateTimeImmutable('2000-01-01'));
    }

    public function findSessionByHash(string $tokenHash): ?CustomerPortalSession
    {
        return $this->sessions[$tokenHash] ?? null;
    }

    public function touchSession(string $id, DateTimeImmutable $now): void
    {
        $this->touched[] = $id;
    }

    public function deleteSessionByHash(string $tokenHash): void
    {
        unset($this->sessions[$tokenHash]);
    }

    public function deleteSessionsOfCustomer(string $customerId): void
    {
        $this->sessions = array_filter($this->sessions, static fn (CustomerPortalSession $s): bool => $s->customerId !== $customerId);
    }

    public function purgeExpired(DateTimeImmutable $now): void
    {
    }
}
