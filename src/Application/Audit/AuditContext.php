<?php

declare(strict_types=1);

namespace App\Application\Audit;

use App\Domain\Api\ApiToken;
use App\Domain\Audit\AuditChannel;
use App\Domain\User\User;
use App\Shared\Uuid;

/**
 * Static, request-bound "who and how" of the audit log (analogous to
 * CurrentUser/ImpersonationContext). Set by the entry points: AuthGuard (web
 * session, incl. the real administrator while impersonating), ApiKernel
 * (REST API token), McpServer (MCP token), FederationApiController (partner
 * instance). Without any of them (cron scripts, payment webhooks) changes
 * are recorded as "System", with the script name on the command line.
 *
 * Every request or job gets one correlation id that groups all of its rows
 * (e.g. "CSV import: 340 articles changed").
 */
final class AuditContext
{
    private static ?AuditChannel $channel = null;
    private static ?string $channelDetail = null;
    private static ?string $userId = null;
    private static ?string $userName = null;
    private static ?string $impersonatorUserId = null;
    private static ?string $impersonatorName = null;
    private static ?string $correlationId = null;
    /** @var array<string, mixed> */
    private static array $details = [];

    public static function forWebUser(User $user, ?User $impersonator = null): void
    {
        self::$channel = AuditChannel::Web;
        self::$channelDetail = null;
        self::$userId = $user->id;
        self::$userName = $user->displayName();
        self::$impersonatorUserId = $impersonator?->id;
        self::$impersonatorName = $impersonator?->displayName();
    }

    /** REST API or MCP request; OAuth tokens (MCP) act for their owner. */
    public static function forApiToken(ApiToken $token, AuditChannel $channel, ?string $ownerName = null): void
    {
        self::$channel = $channel;
        self::$channelDetail = 'Token "' . $token->name . '"';
        self::$userId = $token->userId;
        self::$userName = $token->userId !== null ? $ownerName : null;
        self::$impersonatorUserId = null;
        self::$impersonatorName = null;
    }

    public static function forFederation(?string $partnerName = null): void
    {
        self::$channel = AuditChannel::Federation;
        self::$channelDetail = $partnerName;
        self::$userId = null;
        self::$userName = null;
        self::$impersonatorUserId = null;
        self::$impersonatorName = null;
    }

    public static function forSystem(?string $detail = null): void
    {
        self::$channel = AuditChannel::System;
        self::$channelDetail = $detail;
        self::$userId = null;
        self::$userName = null;
        self::$impersonatorUserId = null;
        self::$impersonatorName = null;
    }

    /** Resets everything incl. the correlation id (tests, long-running processes). */
    public static function reset(): void
    {
        self::$channel = null;
        self::$channelDetail = null;
        self::$userId = null;
        self::$userName = null;
        self::$impersonatorUserId = null;
        self::$impersonatorName = null;
        self::$correlationId = null;
        self::$details = [];
    }

    /**
     * Runs $operation with extra details that are added to the context of
     * every entry it writes, e.g. the bank transaction that paid an invoice.
     *
     * @template T
     * @param array<string, mixed> $details
     * @param callable(): T $operation
     * @return T
     */
    public static function withDetails(array $details, callable $operation): mixed
    {
        $previous = self::$details;
        self::$details = $details + $previous;
        try {
            return $operation();
        } finally {
            self::$details = $previous;
        }
    }

    /** @return array<string, mixed> */
    public static function details(): array
    {
        return self::$details;
    }

    /** Starts a new group of rows, e.g. for each item of a batch job. */
    public static function newCorrelation(): string
    {
        return self::$correlationId = Uuid::v4();
    }

    public static function correlationId(): string
    {
        return self::$correlationId ??= Uuid::v4();
    }

    public static function channel(): AuditChannel
    {
        return self::$channel ?? AuditChannel::System;
    }

    public static function channelDetail(): ?string
    {
        if (self::$channel === null && PHP_SAPI === 'cli') {
            return basename((string) ($_SERVER['argv'][0] ?? 'cli'));
        }

        return self::$channelDetail;
    }

    public static function userId(): ?string
    {
        return self::$userId;
    }

    public static function userName(): ?string
    {
        return self::$userName;
    }

    public static function impersonatorUserId(): ?string
    {
        return self::$impersonatorUserId;
    }

    public static function impersonatorName(): ?string
    {
        return self::$impersonatorName;
    }
}
