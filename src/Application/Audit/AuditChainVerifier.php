<?php

declare(strict_types=1);

namespace App\Application\Audit;

use App\Domain\Audit\AuditCheckResult;
use App\Domain\Audit\AuditHash;
use App\Domain\Audit\AuditLogRepositoryInterface;
use App\Shared\Uuid;
use DateTimeImmutable;

/**
 * Verifies the hash chain of the audit log (decision F22). Detects changed
 * payloads or metadata, removed or inserted rows (prev_hash does not match),
 * a removed beginning (first row does not continue the genesis hash or the
 * newest purge anchor) and a truncated end (head does not match the newest
 * row). Redacted rows are linked through their stored payload_hash; only
 * their payload itself cannot be checked any more.
 */
final class AuditChainVerifier
{
    public function __construct(private readonly AuditLogRepositoryInterface $log)
    {
    }

    public function verify(string $triggerSource, ?DateTimeImmutable $now = null): AuditCheckResult
    {
        $this->log->sealPending();

        $anchor = $this->log->latestPurgeAnchor();
        $expectedPrev = is_string($anchor['last_purged_hash'] ?? null) ? $anchor['last_purged_hash'] : AuditHash::GENESIS;
        $checked = 0;
        $problem = null;
        $brokenSeq = null;

        $this->log->eachRaw(function (array $row) use (&$expectedPrev, &$checked, &$problem, &$brokenSeq): void {
            if ($problem !== null) {
                return;
            }
            $seq = (int) $row['seq'];
            $checked++;
            if ($row['hash'] === null) {
                [$problem, $brokenSeq] = ["Eintrag #{$seq} ist nicht versiegelt (kein Hash).", $seq];

                return;
            }
            if ((string) $row['prev_hash'] !== $expectedPrev) {
                $problem = $checked === 1
                    ? "Der Anfang der Kette fehlt: Eintrag #{$seq} schließt nicht an den Startwert bzw. die letzte Bereinigung an (Einträge gelöscht?)."
                    : "Vor Eintrag #{$seq} fehlt ein Eintrag oder der vorherige wurde verändert.";
                $brokenSeq = $seq;

                return;
            }
            $payloadHash = (string) $row['payload_hash'];
            if ($row['redacted_at'] === null && AuditHash::payload((string) $row['changes'], $row['refs'], $row['context']) !== $payloadHash) {
                [$problem, $brokenSeq] = ["Der Inhalt (Änderungen) von Eintrag #{$seq} wurde nachträglich verändert.", $seq];

                return;
            }
            if (AuditHash::row($expectedPrev, $row, $payloadHash) !== (string) $row['hash']) {
                [$problem, $brokenSeq] = ["Die Angaben (Zeit, Benutzer, Objekt oder Aktion) von Eintrag #{$seq} wurden nachträglich verändert.", $seq];

                return;
            }
            $expectedPrev = (string) $row['hash'];
        });

        if ($problem === null && $this->log->head()['lastHash'] !== $expectedPrev) {
            $problem = 'Die neuesten Einträge fehlen: das Ende der Kette stimmt nicht mit dem zuletzt geschriebenen Eintrag überein.';
        }

        $result = new AuditCheckResult(
            Uuid::v4(),
            $now ?? new DateTimeImmutable(),
            $problem === null,
            $checked,
            $brokenSeq,
            $problem ?? "Hash-Kette vollständig und unverändert ({$checked} Einträge geprüft).",
            $triggerSource,
        );
        $this->log->saveCheck($result);

        return $result;
    }
}
