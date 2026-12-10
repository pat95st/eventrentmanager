<?php

declare(strict_types=1);

namespace App\Application\Audit;

/**
 * Explicit actor of a change, overriding AuditContext - e.g. an external
 * driver who records a trip through the public QR page (no user account).
 */
final class AuditActor
{
    public function __construct(
        public readonly ?string $userId,
        public readonly ?string $name,
    ) {
    }
}
