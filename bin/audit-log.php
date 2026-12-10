#!/usr/bin/env php
<?php

declare(strict_types=1);

// Cron script (recommended: daily, e.g. 3:15) for the audit log
// (Änderungsprotokoll, migration 195):
//   1. seals entries taken over by a migration (hash chain),
//   2. deletes entries older than 10 years (after writing an anchor entry),
//   3. verifies the hash chain; a failure is shown on the dashboard and
//      e-mailed to everyone with the permission "Änderungsprotokoll einsehen".
//
//   45 3 * * * /usr/bin/php /pfad/zum/projekt/bin/audit-log.php >> /pfad/zum/projekt/storage/logs/audit-log.log 2>&1
//
// Options: --no-purge (only verify), --verify (alias of --no-purge).
// Exit code 1 if the check failed.

$router = require __DIR__ . '/../src/bootstrap.php';

if (!isset($auditMaintenance)) {
    fwrite(STDERR, "Fehler: \$auditMaintenance wurde nicht aus bootstrap.php übernommen.\n");
    exit(1);
}

\App\Application\Audit\AuditContext::forSystem('bin/audit-log.php');

echo "Materialverleih — Änderungsprotokoll\n";
echo 'Gestartet: ' . date('Y-m-d H:i:s') . "\n\n";

$purge = !in_array('--no-purge', $argv, true) && !in_array('--verify', $argv, true);
$result = $auditMaintenance->run(new DateTimeImmutable(), $purge);

if ($purge) {
    echo 'Bereinigt (älter als ' . \App\Application\Audit\AuditPurger::RETENTION_YEARS . ' Jahre): ' . $result['purged'] . " Einträge\n";
}
echo ($result['check']->ok ? '✓ ' : '✗ ') . $result['check']->message . "\n";
foreach ($result['notified'] as $address) {
    echo 'Benachrichtigt: ' . $address . "\n";
}
foreach ($result['errors'] as $error) {
    echo '✗ ' . $error . "\n";
}
exit($result['check']->ok ? 0 : 1);
