#!/usr/bin/env php
<?php

declare(strict_types=1);

// Cron script (recommended: daily, e.g. 7:00) for the optional weekly digest
// of inspections that need attention (migration 190). Settings under
// Einstellungen › Prüfungen › Wochenübersicht; the e-mail is only sent on the
// configured weekday and at most once per day. "--force" sends right away.
//   0 7 * * * php /pfad/zur/app/bin/send-inspection-digest.php

$router = require __DIR__ . '/../src/bootstrap.php';

if (!isset($inspectionDigestSender)) {
    fwrite(STDERR, "Fehler: \$inspectionDigestSender wurde nicht aus bootstrap.php übernommen.\n");
    exit(1);
}

echo "Materialverleih — Wochenübersicht Prüfungen\n";
echo 'Gestartet: ' . date('Y-m-d H:i:s') . "\n\n";

$result = $inspectionDigestSender->run(new DateTimeImmutable('today'), in_array('--force', $argv, true));

echo $result['reason'] . "\n";
echo 'Prüfungen mit Handlungsbedarf: ' . $result['entries'] . "\n";
foreach ($result['errors'] as $error) {
    echo '✗ ' . $error . "\n";
}
exit($result['errors'] !== [] ? 1 : 0);
