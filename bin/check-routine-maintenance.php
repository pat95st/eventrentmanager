#!/usr/bin/env php
<?php

declare(strict_types=1);

// Cron script (recommended: daily, e.g. 6:30) for routine maintenance
// (migration 208): checks every rule of every unit — above all the time based
// ones, hours and rentals are already checked at each return — and creates an
// RMA for every due maintenance. Afterwards the optional daily digest is sent
// (Einstellungen › Routine-Wartungen › Wartungs-Übersicht), at most once per
// day; "--force" sends it again, "--no-mail" only checks.
//   30 6 * * * php /pfad/zur/app/bin/check-routine-maintenance.php

$router = require __DIR__ . '/../src/bootstrap.php';

if (!isset($routineMaintenanceDigestSender)) {
    fwrite(STDERR, "Fehler: \$routineMaintenanceDigestSender wurde nicht aus bootstrap.php übernommen.\n");
    exit(1);
}

echo "Materialverleih — Routine-Wartungen\n";
echo 'Gestartet: ' . date('Y-m-d H:i:s') . "\n\n";

$result = $routineMaintenanceDigestSender->run(
    new DateTimeImmutable('today'),
    in_array('--force', $argv, true),
    !in_array('--no-mail', $argv, true),
);

echo 'Geprüfte Exemplare: ' . $result['units'] . "\n";
echo 'Angelegte RMA-Vorgänge: ' . $result['created'] . "\n";
echo $result['reason'] . "\n";
foreach ($result['errors'] as $error) {
    echo '✗ ' . $error . "\n";
}
exit($result['errors'] !== [] ? 1 : 0);
