<?php

declare(strict_types=1);

namespace App\Domain\Audit;

/** Way a change reached the application (migration 195). */
enum AuditChannel: string
{
    case Web = 'web';
    case Api = 'api';
    case Mcp = 'mcp';
    case Federation = 'federation';
    case System = 'system';

    public function label(): string
    {
        return match ($this) {
            self::Web => 'Web',
            self::Api => 'REST-API',
            self::Mcp => 'MCP',
            self::Federation => 'Partner-Instanz',
            self::System => 'System',
        };
    }

    public static function labelFor(string $value): string
    {
        return self::tryFrom($value)?->label() ?? $value;
    }
}
