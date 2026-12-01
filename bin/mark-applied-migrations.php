#!/usr/bin/env php
<?php

declare(strict_types=1);

use App\Infrastructure\Migrations\MigrationEffectAnalyzer;
use App\Infrastructure\Migrations\MigrationRunner;

// Records migrations that were applied by hand (e.g. via
// `mysql <db> < database/migrations/xxx.sql`) in schema_migrations, so that
// bin/migrate.php does not try to apply them a second time.
//
// For every migration not yet recorded, the script derives the expected
// schema effects from the SQL (tables, columns incl. data type, indexes,
// constraints that must exist or be gone) and compares them with
// information_schema of the connected database. Only migrations whose
// effects are all present are recorded.
//
// Effects that a later migration changes again (e.g. a column that a later
// file drops or retypes) are not checked for the earlier file.
//
// Usage:
//   php bin/mark-applied-migrations.php                 # dry run, report only
//   php bin/mark-applied-migrations.php --apply         # record verified migrations
//   php bin/mark-applied-migrations.php --apply --include-unverifiable
//                                                       # also record data-only migrations
//   php bin/mark-applied-migrations.php --verbose       # show every single check

$options = getopt('', ['apply', 'include-unverifiable', 'verbose', 'help']);
if (isset($options['help'])) {
    echo <<<TXT
        Aufruf: php bin/mark-applied-migrations.php [--apply] [--include-unverifiable] [--verbose]

          (ohne Option)           Nur prüfen und berichten, nichts schreiben.
          --apply                 Nachweislich eingespielte Migrationen in schema_migrations eintragen.
          --include-unverifiable  Zusätzlich Migrationen eintragen, die sich nicht am Schema prüfen
                                  lassen (reine Daten-Migrationen wie INSERT/UPDATE).
          --verbose               Jede einzelne Prüfung anzeigen.

        TXT;
    exit(0);
}
$apply = isset($options['apply']);
$includeUnverifiable = isset($options['include-unverifiable']);
$verbose = isset($options['verbose']);

/** @var \App\Infrastructure\Http\Router $router Unused — only $pdo from bootstrap.php is needed. */
$router = require __DIR__ . '/../src/bootstrap.php';

if (!isset($pdo)) {
    fwrite(STDERR, "Fehler: \$pdo wurde nicht aus bootstrap.php übernommen (unerwartete Änderung an bootstrap.php?).\n");
    exit(1);
}

$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$database = (string) $pdo->query('SELECT DATABASE()')->fetchColumn();
if ($database === '') {
    fwrite(STDERR, "Fehler: Die Verbindung ist mit keiner Datenbank verbunden.\n");
    exit(1);
}

$runner = new MigrationRunner($pdo, __DIR__ . '/../database/migrations');
$recorded = array_flip($runner->appliedMigrations()); // also creates schema_migrations if missing
$files = $runner->migrationFiles();

// --- Current schema from information_schema ----------------------------------

$schema = ['table' => [], 'column' => [], 'index' => [], 'constraint' => []];

$stmt = $pdo->prepare('SELECT LOWER(TABLE_NAME) FROM information_schema.TABLES WHERE TABLE_SCHEMA = ?');
$stmt->execute([$database]);
foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $table) {
    $schema['table']["{$table}.{$table}"] = true;
}

$stmt = $pdo->prepare('SELECT LOWER(TABLE_NAME), LOWER(COLUMN_NAME), COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ?');
$stmt->execute([$database]);
foreach ($stmt->fetchAll(PDO::FETCH_NUM) as [$table, $column, $type]) {
    $schema['column']["{$table}.{$column}"] = MigrationEffectAnalyzer::normalizeType((string) $type);
}

$stmt = $pdo->prepare('SELECT DISTINCT LOWER(TABLE_NAME), LOWER(INDEX_NAME) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = ?');
$stmt->execute([$database]);
foreach ($stmt->fetchAll(PDO::FETCH_NUM) as [$table, $index]) {
    $schema['index']["{$table}.{$index}"] = true;
}

$stmt = $pdo->prepare('SELECT LOWER(TABLE_NAME), LOWER(CONSTRAINT_NAME) FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA = ?');
$stmt->execute([$database]);
foreach ($stmt->fetchAll(PDO::FETCH_NUM) as [$table, $constraint]) {
    $schema['constraint']["{$table}.{$constraint}"] = true;
}

// CHECK constraints are listed in TABLE_CONSTRAINTS on MySQL 8.0.16+ and
// current MariaDB; older MariaDB versions only have CHECK_CONSTRAINTS.
try {
    $stmt = $pdo->prepare('SELECT LOWER(TABLE_NAME), LOWER(CONSTRAINT_NAME) FROM information_schema.CHECK_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = ?');
    $stmt->execute([$database]);
    foreach ($stmt->fetchAll(PDO::FETCH_NUM) as [$table, $constraint]) {
        $schema['constraint']["{$table}.{$constraint}"] = true;
    }
} catch (PDOException) {
    // MySQL has no TABLE_NAME column there (and no table at all before 8.0.16) — TABLE_CONSTRAINTS suffices.
}

/**
 * @param array{kind: string, table: string, name: string, present: bool, type?: string} $expectation
 * @param array<string, array<string, mixed>> $schema
 * @return array{bool, string, bool} [passed, description, mismatch tolerated as a warning]
 */
$check = static function (array $expectation, array $schema): array {
    $kind = $expectation['kind'];
    $key = "{$expectation['table']}.{$expectation['name']}";
    $labels = ['table' => 'Tabelle', 'column' => 'Spalte', 'coltype' => 'Spaltentyp', 'index' => 'Index', 'constraint' => 'Constraint'];
    $label = $kind === 'table' ? "Tabelle {$expectation['table']}" : "{$labels[$kind]} {$key}";

    if ($kind === 'coltype') {
        if (!$expectation['present']) {
            return [true, "{$label} entfällt", false];
        }
        $actual = $schema['column'][$key] ?? null;
        $expected = $expectation['type'] ?? '';
        if ($actual === null) {
            return [false, "{$label}: Spalte fehlt (erwartet {$expected})", false];
        }
        // MariaDB stores JSON as LONGTEXT.
        $matches = $actual === $expected || ($expected === 'json' && $actual === 'longtext');

        if ($matches) {
            return [true, "{$label} = {$expected}", false];
        }
        $description = "{$label}: erwartet {$expected}, vorhanden {$actual}";

        // Only for MODIFY/CHANGE is the type the point of the statement; for a
        // newly added column its mere existence proves that the migration ran.
        return ($expectation['strict'] ?? false) ? [false, $description, false] : [true, $description, true];
    }

    // A foreign key also creates an index of the same name, and UNIQUE keys are
    // listed as constraints — accept either source for indexes and constraints.
    $source = $kind === 'table' || $kind === 'column' ? $schema[$kind] : $schema['index'] + $schema['constraint'];
    $exists = isset($source[$key]);

    if ($expectation['present']) {
        return [$exists, $exists ? "{$label} vorhanden" : "{$label} fehlt", false];
    }

    return [!$exists, $exists ? "{$label} sollte entfernt sein, ist aber noch vorhanden" : "{$label} entfernt", false];
};

// --- Analyse all migrations ----------------------------------------------------

$analyzer = new MigrationEffectAnalyzer();
$analyses = [];
foreach ($files as $file) {
    $analyses[basename($file)] = $analyzer->analyze((string) file_get_contents($file));
}

// Keys touched by any later migration, built from the end backwards.
$names = array_keys($analyses);
$touchedLater = [];
$touchedSoFar = ['keys' => [], 'tables' => []];
for ($i = count($names) - 1; $i >= 0; $i--) {
    $touchedLater[$names[$i]] = $touchedSoFar;
    foreach ($analyses[$names[$i]]['expectations'] as $key => $expectation) {
        $touchedSoFar['keys'][$key] = true;
        if ($expectation['kind'] === 'table') {
            $touchedSoFar['tables'][$expectation['table']] = true;
        }
    }
}

$results = [];
foreach ($analyses as $name => $analysis) {
    if (isset($recorded[$name])) {
        $results[$name] = ['status' => 'recorded'];

        continue;
    }

    $passed = [];
    $failed = [];
    $warnings = [];
    $superseded = 0;
    $missingTables = []; // table => number of further failed checks folded into "table missing"
    foreach ($analysis['expectations'] as $key => $expectation) {
        $later = $touchedLater[$name];
        if (isset($later['keys'][$key]) || isset($later['tables'][$expectation['table']])) {
            $superseded++;

            continue;
        }
        if (isset($missingTables[$expectation['table']]) && $expectation['kind'] !== 'table') {
            $missingTables[$expectation['table']]++;
            $failed[] = null;

            continue;
        }
        [$ok, $description, $warning] = $check($expectation, $schema);
        if (!$ok && $expectation['kind'] === 'table' && $expectation['present']) {
            $missingTables[$expectation['table']] = 0;
        }
        if ($warning) {
            $warnings[] = $description;
        }
        if ($ok) {
            $passed[] = $description;
        } else {
            $failed[] = $description;
        }
    }

    $status = match (true) {
        $passed === [] && $failed === [] => 'unverifiable',
        $failed === [] => 'verified',
        $passed === [] => 'missing',
        default => 'partial',
    };

    $results[$name] = [
        'status' => $status,
        'passed' => $passed,
        'failed' => $failed,
        'missingTables' => $missingTables,
        'warnings' => $warnings,
        'superseded' => $superseded,
        'dataStatements' => $analysis['dataStatements'],
        'unsupported' => $analysis['unsupported'],
    ];
}

// --- Report --------------------------------------------------------------------

$labels = [
    'recorded' => 'bereits eingetragen',
    'verified' => 'EINGESPIELT',
    'missing' => 'FEHLT',
    'partial' => 'TEILWEISE',
    'unverifiable' => 'nicht prüfbar',
];

echo "Datenbank: {$database}\n\n";

$lastVerified = null;
foreach ($results as $name => $result) {
    if ($result['status'] === 'verified' || $result['status'] === 'recorded') {
        $lastVerified = $name;
    }
}

$counts = array_fill_keys(array_keys($labels), 0);
foreach ($results as $name => $result) {
    $counts[$result['status']]++;
    // Keep the report short: fully verified migrations without remarks only with --verbose.
    if ($result['status'] === 'recorded' || ($result['status'] === 'verified' && $result['warnings'] === [] && $result['unsupported'] === [] && !$verbose)) {
        continue;
    }

    $details = [];
    if ($result['status'] !== 'unverifiable') {
        $details[] = count($result['passed']) . ' von ' . (count($result['passed']) + count($result['failed'])) . ' Prüfungen ok';
    }
    if ($result['superseded'] > 0) {
        $details[] = "{$result['superseded']} durch spätere Migrationen überholt";
    }
    if ($result['dataStatements'] > 0) {
        $details[] = "{$result['dataStatements']} Daten-Anweisung(en) nicht prüfbar";
    }
    printf("  %-20s %s%s\n", "[{$labels[$result['status']]}]", $name, $details !== [] ? '  (' . implode(', ', $details) . ')' : '');

    foreach ($result['failed'] as $description) {
        if ($description === null) {
            continue;
        }
        if (preg_match('/^Tabelle (\w+) fehlt$/', $description, $m) && ($result['missingTables'][$m[1]] ?? 0) > 0) {
            $description .= " (und damit {$result['missingTables'][$m[1]]} weitere Prüfungen)";
        }
        echo "        ✗ {$description}\n";
    }
    foreach ($result['warnings'] as $description) {
        echo "        ! Abweichung: {$description}\n";
    }
    if ($verbose) {
        foreach ($result['passed'] as $description) {
            echo "        ✓ {$description}\n";
        }
    }
    foreach ($result['unsupported'] as $fragment) {
        echo '        ? nicht ausgewertet: ' . mb_strimwidth($fragment, 0, 120, '…') . "\n";
    }
    if ($result['status'] === 'unverifiable' && $lastVerified !== null && strcmp($name, $lastVerified) < 0) {
        echo "        Hinweis: eine spätere Migration ({$lastVerified}) ist eingespielt — vermutlich wurde diese mit eingespielt.\n";
    }
}

echo "\nZusammenfassung:\n";
foreach ($labels as $status => $label) {
    printf("  %-20s %d\n", $label, $counts[$status]);
}

$toRecord = array_keys(array_filter(
    $results,
    static fn (array $r): bool => $r['status'] === 'verified' || ($includeUnverifiable && $r['status'] === 'unverifiable')
));

if ($toRecord === []) {
    echo "\nNichts einzutragen.\n";
    exit(0);
}

if (!$apply) {
    echo "\nTrockenlauf: " . count($toRecord) . " Migration(en) würden in schema_migrations eingetragen.\n";
    echo "Zum Eintragen erneut mit --apply aufrufen";
    echo $includeUnverifiable ? ".\n" : " (nicht prüfbare Migrationen zusätzlich mit --include-unverifiable).\n";
    exit(0);
}

$insert = $pdo->prepare('INSERT INTO schema_migrations (migration, applied_at) VALUES (:migration, :applied_at)');
$now = (new DateTimeImmutable())->format('Y-m-d H:i:s');
$pdo->beginTransaction();
try {
    foreach ($toRecord as $name) {
        $insert->execute(['migration' => $name, 'applied_at' => $now]);
    }
    $pdo->commit();
} catch (PDOException $e) {
    $pdo->rollBack();
    fwrite(STDERR, "\nFehler beim Eintragen, nichts wurde geändert: {$e->getMessage()}\n");
    exit(1);
}

echo "\n" . count($toRecord) . " Migration(en) in schema_migrations eingetragen.\n";
if ($counts['missing'] > 0 || $counts['partial'] > 0) {
    echo "Fehlende bzw. teilweise eingespielte Migrationen bitte prüfen; danach mit php bin/migrate.php nachziehen.\n";
}
