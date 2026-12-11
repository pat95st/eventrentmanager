<?php

declare(strict_types=1);

namespace App\Domain\Audit;

/**
 * Actions stored in audit_log.action (migration 195). Plain strings instead
 * of an enum so that entries written by a newer version (or taken over from
 * the logbook) can always be read and shown.
 */
final class AuditAction
{
    public const CREATED = 'created';
    public const UPDATED = 'updated';
    public const DELETED = 'deleted';
    public const RESTORED = 'restored';
    // Document number assigned (e.g. invoice draft -> sent): the record is now final (GoBD "Festschreibung").
    public const FINALIZED = 'finalized';
    public const PAID = 'paid';
    public const CANCELLED = 'cancelled';
    public const ISSUED = 'issued';
    public const SETTLED = 'settled';
    public const EMAILED = 'emailed';
    public const MESSAGED = 'messaged';
    public const IMPERSONATION_STARTED = 'impersonation_started';
    public const IMPERSONATION_ENDED = 'impersonation_ended';
    public const EXPORTED = 'exported';
    public const BACKUP_RESTORED = 'backup_restored';
    // Anchor written before entries older than the retention period are deleted.
    public const PURGED = 'purged';
    public const REDACTED = 'redacted';
    // Inventory counts and retirements (migration 201).
    public const CLOSED = 'closed';
    public const ABORTED = 'aborted';
    public const RETIRED = 'retired';
    public const UNRETIRED = 'unretired';

    /** Actions that are highlighted in the history (legally relevant milestones). */
    public const HIGHLIGHTED = [self::FINALIZED, self::ISSUED, self::CANCELLED, self::DELETED, self::PURGED, self::BACKUP_RESTORED];

    public static function label(string $action): string
    {
        return match ($action) {
            self::CREATED => 'angelegt',
            self::UPDATED => 'geändert',
            self::DELETED => 'gelöscht',
            self::RESTORED => 'wiederhergestellt',
            self::FINALIZED => 'festgeschrieben (Nummer vergeben)',
            self::PAID => 'als bezahlt markiert',
            self::CANCELLED => 'storniert',
            self::ISSUED => 'ausgestellt (Nummer vergeben)',
            self::SETTLED => 'als erledigt markiert',
            self::EMAILED => 'per E-Mail versendet',
            self::MESSAGED => 'per Messenger benachrichtigt',
            self::IMPERSONATION_STARTED => 'Anmeldung als Benutzer begonnen',
            self::IMPERSONATION_ENDED => 'Anmeldung als Benutzer beendet',
            self::EXPORTED => 'exportiert',
            self::BACKUP_RESTORED => 'Sicherung eingespielt',
            self::PURGED => 'alte Einträge bereinigt',
            self::REDACTED => 'personenbezogene Werte geschwärzt',
            self::CLOSED => 'abgeschlossen',
            self::ABORTED => 'abgebrochen',
            self::RETIRED => 'ausgemustert',
            self::UNRETIRED => 'Ausmusterung aufgehoben',
            default => $action,
        };
    }

    /** @return array<string, string> action => label, for filter drop-downs */
    public static function options(): array
    {
        $options = [];
        foreach ([self::CREATED, self::UPDATED, self::DELETED, self::RESTORED, self::FINALIZED, self::PAID, self::CANCELLED, self::ISSUED, self::SETTLED, self::EMAILED, self::MESSAGED, self::IMPERSONATION_STARTED, self::IMPERSONATION_ENDED, self::EXPORTED, self::BACKUP_RESTORED, self::PURGED, self::REDACTED, self::CLOSED, self::ABORTED, self::RETIRED, self::UNRETIRED] as $action) {
            $options[$action] = self::label($action);
        }

        return $options;
    }

    public static function isHighlighted(string $action): bool
    {
        return in_array($action, self::HIGHLIGHTED, true);
    }
}
