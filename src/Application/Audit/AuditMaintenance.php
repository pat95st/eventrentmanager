<?php

declare(strict_types=1);

namespace App\Application\Audit;

use App\Domain\Audit\AuditCheckResult;
use App\Domain\User\Permission;
use App\Domain\User\UserRepositoryInterface;
use App\Infrastructure\Mail\MailerInterface;
use DateTimeImmutable;
use Throwable;

/**
 * Daily job of the audit log (bin/audit-log.php): seal rows taken over by a
 * migration, purge entries after the retention period, verify the hash
 * chain. A failed check is shown on the dashboard of everyone with the
 * permission "Änderungsprotokoll einsehen" and sent to them by e-mail when
 * mail delivery is configured.
 */
final class AuditMaintenance
{
    public function __construct(
        private readonly AuditPurger $purger,
        private readonly AuditChainVerifier $verifier,
        private readonly UserRepositoryInterface $users,
        private readonly ?MailerInterface $mailer = null,
    ) {
    }

    /** @return array{purged: int, check: AuditCheckResult, notified: list<string>, errors: list<string>} */
    public function run(DateTimeImmutable $now, bool $purge = true): array
    {
        $purged = $purge ? $this->purger->purge($now) : 0;
        $check = $this->verifier->verify(AuditCheckResult::TRIGGER_SCHEDULED, $now);
        $notified = [];
        $errors = [];
        if (!$check->ok) {
            [$notified, $errors] = $this->notify($check);
        }

        return ['purged' => $purged, 'check' => $check, 'notified' => $notified, 'errors' => $errors];
    }

    /** @return array{0: list<string>, 1: list<string>} notified addresses, errors */
    private function notify(AuditCheckResult $check): array
    {
        if ($this->mailer === null) {
            return [[], []];
        }
        $notified = [];
        $errors = [];
        $text = "Die tägliche Prüfung des Änderungsprotokolls ist fehlgeschlagen.\n\n"
            . $check->message . "\n\n"
            . 'Geprüft am ' . $check->checkedAt->format('d.m.Y H:i') . ', ' . $check->checkedEntries . " Einträge.\n\n"
            . "Das Protokoll wurde möglicherweise direkt in der Datenbank verändert. Bitte die Ursache klären und die Prüfung\n"
            . "unter Änderungsprotokoll › Hash-Kette prüfen wiederholen.\n";
        foreach ($this->users->findAllActive() as $user) {
            if (!$user->has(Permission::Aenderungsprotokoll) || trim($user->email) === '') {
                continue;
            }
            try {
                $this->mailer->send($user->email, 'Warnung: Änderungsprotokoll-Prüfung fehlgeschlagen', $text);
                $notified[] = $user->email;
            } catch (Throwable $e) {
                $errors[] = $user->email . ': ' . $e->getMessage();
            }
        }

        return [$notified, $errors];
    }
}
