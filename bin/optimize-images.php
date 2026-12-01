#!/usr/bin/env php
<?php

declare(strict_types=1);

// Optimizes all existing uploaded images with ImageMagick, using the
// compression level from Einstellungen › Bildoptimierung (migration 191).
// Same as the button "Bestehende Bilder jetzt optimieren", but without the
// time limit of a web request — useful for large image libraries.
// "--again" also compresses images that have already been optimized.
//   php /pfad/zur/app/bin/optimize-images.php

use App\Application\Image\Command\OptimizeStoredImages;
use App\Application\Image\Command\OptimizeStoredImagesResult;

$router = require __DIR__ . '/../src/bootstrap.php';

if (!isset($commandBus)) {
    fwrite(STDERR, "Fehler: \$commandBus wurde nicht aus bootstrap.php übernommen.\n");
    exit(1);
}

echo "Materialverleih — Bildoptimierung\n";
echo 'Gestartet: ' . date('Y-m-d H:i:s') . "\n\n";

try {
    $result = $commandBus->dispatch(new OptimizeStoredImages(
        offset: 0,
        includeAlreadyOptimized: in_array('--again', $argv, true),
        timeBudgetSeconds: null,
    ));
} catch (\App\Domain\Exception\ValidationException $e) {
    fwrite(STDERR, implode(' ', $e->errors()) . "\n");
    exit(1);
}
assert($result instanceof OptimizeStoredImagesResult);

echo 'Bilder geprüft: ' . $result->total . "\n";
echo 'Optimiert: ' . $result->optimized . "\n";
echo 'Übersprungen: ' . $result->skipped . "\n";
echo 'Fehlgeschlagen: ' . $result->failed . "\n";
echo 'Eingespart: ' . number_format($result->savedBytes / (1024 * 1024), 1, ',', '.') . " MB\n";
foreach ($result->errors as $error) {
    echo '✗ ' . $error . "\n";
}
exit($result->failed > 0 ? 1 : 0);
