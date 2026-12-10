<?php

declare(strict_types=1);

namespace App\Domain\Audit;

/**
 * Entity types in audit_log.entity_type (migration 195) with their German
 * label and the detail page of a record. Unknown types (e.g. from a newer
 * version) are shown with their technical name.
 */
final class AuditEntityType
{
    public const INVOICE = 'invoice';
    public const INVOICE_CORRECTION = 'invoice_correction';
    public const LOGBOOK_ENTRY = 'logbook_entry';
    public const USER = 'user';
    public const AUDIT_LOG = 'audit_log';
    public const BACKUP = 'backup';

    private const LABELS = [
        self::INVOICE => 'Rechnung',
        self::INVOICE_CORRECTION => 'Rechnungskorrektur',
        self::LOGBOOK_ENTRY => 'Fahrt (Fahrtenbuch)',
        self::USER => 'Benutzer',
        self::AUDIT_LOG => 'Änderungsprotokoll',
        self::BACKUP => 'Datensicherung',
    ];

    private const URLS = [
        self::INVOICE => '/rechnungen/%s',
        self::INVOICE_CORRECTION => '/rechnungskorrekturen/%s',
        self::LOGBOOK_ENTRY => '/fahrtenbuch/%s/bearbeiten',
        self::USER => '/benutzer/%s/bearbeiten',
    ];

    public static function label(string $type): string
    {
        return self::LABELS[$type] ?? $type;
    }

    /** @return array<string, string> type => label */
    public static function options(): array
    {
        return self::LABELS;
    }

    public static function url(string $type, ?string $id): ?string
    {
        if ($id === null || !isset(self::URLS[$type])) {
            return null;
        }

        return sprintf(self::URLS[$type], rawurlencode($id));
    }
}
