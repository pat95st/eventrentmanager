<?php

declare(strict_types=1);

namespace App\Infrastructure\Http;

use App\Application\Audit\Query\AuditGroup;
use Closure;

/**
 * Lets the "Verlauf" partial (resources/views/partials/audit_history.php)
 * load the audit history of a record itself, so detail and edit pages only
 * need to include the partial. bootstrap.php registers the loader
 * (GetAuditHistory via the query bus); without one the history is empty.
 */
final class AuditHistoryLoader
{
    /** @var (Closure(string, string): list<AuditGroup>)|null */
    private static ?Closure $loader = null;

    /** @param Closure(string, string): list<AuditGroup> $loader */
    public static function use(Closure $loader): void
    {
        self::$loader = $loader;
    }

    /** @return list<AuditGroup> */
    public static function load(string $entityType, string $entityId): array
    {
        return self::$loader !== null ? (self::$loader)($entityType, $entityId) : [];
    }
}
