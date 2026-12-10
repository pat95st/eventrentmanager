#!/usr/bin/env php
<?php

declare(strict_types=1);

// Cron script (recommended: hourly) for the return deadlines of subrentals
// (migration 198): one reminder when the deadline to the supplier is within
// the lead time (Einstellungen › Fremdanmietungen) and one when it has
// passed, by e-mail and web push to all users with the permission
// "Fremdanmietungen". Example:
//   20 * * * * php /pfad/zur/app/bin/send-subrental-reminders.php

$router = require __DIR__ . '/../src/bootstrap.php';

if (!isset($subrentalReminderSender)) {
    fwrite(STDERR, "Fehler: \$subrentalReminderSender wurde nicht aus bootstrap.php übernommen.\n");
    exit(1);
}

echo "Materialverleih — Erinnerungen an Rückgaben von Fremdanmietungen\n";
echo 'Gestartet: ' . date('Y-m-d H:i:s') . "\n\n";

$result = $subrentalReminderSender->run(new DateTimeImmutable());

echo 'Erinnerungen verschickt: ' . $result['sent'] . "\n";
foreach ($result['errors'] as $error) {
    echo '✗ ' . $error . "\n";
}
exit($result['errors'] !== [] ? 1 : 0);
