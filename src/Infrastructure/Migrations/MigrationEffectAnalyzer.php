<?php

declare(strict_types=1);

namespace App\Infrastructure\Migrations;

/**
 * Derives the schema effects of a migration file (tables, columns, indexes,
 * constraints that must exist or be absent afterwards) from its SQL text.
 *
 * Used by bin/mark-applied-migrations.php to find out which migrations were
 * applied by hand without being recorded in schema_migrations. Only DDL is
 * analysed; data statements (INSERT, UPDATE, SET, ...) cannot be verified
 * against the schema and are merely counted.
 *
 * The result is the *net* effect of one file: if a file adds a column and
 * drops it again further down, only "column absent" remains.
 */
final class MigrationEffectAnalyzer
{
    /** Keywords that end the data type part of a column definition. */
    private const TYPE_TERMINATORS = [
        'NOT', 'NULL', 'DEFAULT', 'AUTO_INCREMENT', 'COMMENT', 'PRIMARY', 'UNIQUE', 'KEY',
        'AFTER', 'FIRST', 'CHARACTER', 'CHARSET', 'COLLATE', 'GENERATED', 'AS', 'ON',
        'REFERENCES', 'CHECK', 'INVISIBLE', 'VISIBLE', 'STORED', 'VIRTUAL', 'CONSTRAINT',
    ];

    /** Leading keywords inside CREATE TABLE (...) that do not start a column definition. */
    private const NON_COLUMN_KEYWORDS = [
        'CONSTRAINT', 'PRIMARY', 'UNIQUE', 'INDEX', 'KEY', 'FOREIGN', 'CHECK', 'FULLTEXT', 'SPATIAL',
    ];

    /**
     * @return array{
     *     expectations: array<string, array{kind: string, table: string, name: string, present: bool, type?: string, strict?: bool}>,
     *     dataStatements: int,
     *     unsupported: list<string>
     * }
     *     expectations: keyed by "kind:table.name"; kind is one of table, column, coltype, index, constraint.
     *     coltype entries are "strict" when changing the type is the point of the statement
     *     (MODIFY/CHANGE); for columns created by CREATE TABLE/ADD COLUMN a different type is
     *     only worth a warning, since the column's existence already proves the migration ran.
     *     unsupported: DDL fragments the analyzer did not understand (the caller should treat
     *     the migration as not fully verifiable).
     */
    public function analyze(string $sql): array
    {
        $result = ['expectations' => [], 'dataStatements' => 0, 'unsupported' => []];

        foreach ($this->splitStatements($this->stripComments($sql)) as $statement) {
            $this->analyzeStatement($statement, $result);
        }

        return $result;
    }

    /** @param array{expectations: array<string, array<string, mixed>>, dataStatements: int, unsupported: list<string>} $result */
    private function analyzeStatement(string $statement, array &$result): void
    {
        $normalized = (string) preg_replace('/\s+/', ' ', trim($statement));

        if (preg_match('/^USE\s/i', $normalized)) {
            return;
        }

        if (preg_match('/^CREATE\s+(?:TEMPORARY\s+)?TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?(`?)(\w+)\1\s*\((.*)\)[^)]*$/is', $statement, $m)) {
            $this->analyzeCreateTable(strtolower($m[2]), $m[3], $result);

            return;
        }

        if (preg_match('/^CREATE\s+(?:UNIQUE\s+|FULLTEXT\s+|SPATIAL\s+)?INDEX\s+(`?)(\w+)\1\s+ON\s+(`?)(\w+)\3/i', $normalized, $m)) {
            $this->expect($result, 'index', strtolower($m[4]), strtolower($m[2]), true);

            return;
        }

        if (preg_match('/^ALTER\s+TABLE\s+(`?)(\w+)\1\s+(.*)$/is', $normalized, $m)) {
            $table = strtolower($m[2]);
            foreach ($this->splitTopLevel($m[3], ',') as $clause) {
                $this->analyzeAlterClause($table, trim($clause), $result);
            }

            return;
        }

        if (preg_match('/^DROP\s+TABLE\s+(?:IF\s+EXISTS\s+)?(.*)$/i', $normalized, $m)) {
            foreach (explode(',', $m[1]) as $table) {
                $this->dropTable($result, strtolower(trim($table, " `")));
            }

            return;
        }

        if (preg_match('/^RENAME\s+TABLE\s+(.*)$/i', $normalized, $m)) {
            foreach (explode(',', $m[1]) as $pair) {
                if (preg_match('/^\s*`?(\w+)`?\s+TO\s+`?(\w+)`?\s*$/i', $pair, $p)) {
                    $this->dropTable($result, strtolower($p[1]));
                    $this->expect($result, 'table', strtolower($p[2]), strtolower($p[2]), true);
                } else {
                    $result['unsupported'][] = $normalized;
                }
            }

            return;
        }

        if (preg_match('/^(INSERT|REPLACE|UPDATE|DELETE|SET|SELECT)\b/i', $normalized)) {
            $result['dataStatements']++;

            return;
        }

        $result['unsupported'][] = $normalized;
    }

    /** @param array{expectations: array<string, array<string, mixed>>, dataStatements: int, unsupported: list<string>} $result */
    private function analyzeCreateTable(string $table, string $body, array &$result): void
    {
        $this->expect($result, 'table', $table, $table, true);

        foreach ($this->splitTopLevel($body, ',') as $definition) {
            $definition = trim((string) preg_replace('/\s+/', ' ', $definition));
            if ($definition === '') {
                continue;
            }

            $firstWord = strtoupper((string) strtok($definition, ' ('));
            if (in_array($firstWord, self::NON_COLUMN_KEYWORDS, true)) {
                $this->analyzeIndexOrConstraint($table, $definition, $result);

                continue;
            }

            $column = $this->parseColumnDefinition($definition);
            if ($column === null) {
                $result['unsupported'][] = "CREATE TABLE {$table}: {$definition}";

                continue;
            }
            $this->expect($result, 'column', $table, $column['name'], true);
            $this->expect($result, 'coltype', $table, $column['name'], true, $column['type']);
        }
    }

    /**
     * Named indexes/constraints inside CREATE TABLE or after ALTER TABLE ... ADD.
     * Unnamed ones (and PRIMARY KEY) are skipped: their generated names are not predictable.
     *
     * @param array{expectations: array<string, array<string, mixed>>, dataStatements: int, unsupported: list<string>} $result
     */
    private function analyzeIndexOrConstraint(string $table, string $definition, array &$result): void
    {
        if (preg_match('/^CONSTRAINT\s+`?(\w+)`?\s/i', $definition, $m)) {
            $this->expect($result, 'constraint', $table, strtolower($m[1]), true);

            return;
        }

        if (
            preg_match('/^(?:UNIQUE\s+(?:INDEX\s+|KEY\s+)?|(?:FULLTEXT|SPATIAL)\s+(?:INDEX\s+|KEY\s+)?|INDEX\s+|KEY\s+)`?(\w+)`?\s*\(/i', $definition, $m)
            && !in_array(strtoupper($m[1]), ['INDEX', 'KEY'], true)
        ) {
            $this->expect($result, 'index', $table, strtolower($m[1]), true);
        }
    }

    /** @param array{expectations: array<string, array<string, mixed>>, dataStatements: int, unsupported: list<string>} $result */
    private function analyzeAlterClause(string $table, string $clause, array &$result): void
    {
        if ($clause === '') {
            return;
        }

        // MariaDB: ADD COLUMN IF NOT EXISTS, DROP INDEX IF EXISTS, ... — same net effect.
        $clause = (string) preg_replace('/^(ADD|DROP|MODIFY|CHANGE)\s+(COLUMN|INDEX|KEY|CONSTRAINT|FOREIGN\s+KEY|UNIQUE(?:\s+(?:INDEX|KEY))?)?\s*IF\s+(?:NOT\s+)?EXISTS\s+/i', '$1 $2 ', $clause);
        $clause = (string) preg_replace('/\s+/', ' ', trim($clause));

        // ADD CONSTRAINT / ADD [UNIQUE] INDEX|KEY / ADD FOREIGN KEY / ADD PRIMARY KEY
        if (preg_match('/^ADD\s+((?:CONSTRAINT|PRIMARY|UNIQUE|INDEX|KEY|FOREIGN|FULLTEXT|SPATIAL|CHECK)\b.*)$/i', $clause, $m)) {
            $this->analyzeIndexOrConstraint($table, $m[1], $result);

            return;
        }

        if (preg_match('/^ADD\s+(?:COLUMN\s+)?(.*)$/i', $clause, $m)) {
            if (str_starts_with($m[1], '(')) {
                $result['unsupported'][] = "ALTER TABLE {$table} {$clause}";

                return;
            }
            $column = $this->parseColumnDefinition($m[1]);
            if ($column === null) {
                $result['unsupported'][] = "ALTER TABLE {$table} {$clause}";

                return;
            }
            $this->expect($result, 'column', $table, $column['name'], true);
            $this->expect($result, 'coltype', $table, $column['name'], true, $column['type']);

            return;
        }

        if (preg_match('/^MODIFY\s+(?:COLUMN\s+)?(.*)$/i', $clause, $m)) {
            $column = $this->parseColumnDefinition($m[1]);
            if ($column === null) {
                $result['unsupported'][] = "ALTER TABLE {$table} {$clause}";

                return;
            }
            $this->expect($result, 'column', $table, $column['name'], true);
            $this->expect($result, 'coltype', $table, $column['name'], true, $column['type'], true);

            return;
        }

        if (preg_match('/^CHANGE\s+(?:COLUMN\s+)?`?(\w+)`?\s+(.*)$/i', $clause, $m)) {
            $column = $this->parseColumnDefinition($m[2]);
            if ($column === null) {
                $result['unsupported'][] = "ALTER TABLE {$table} {$clause}";

                return;
            }
            $old = strtolower($m[1]);
            if ($old !== $column['name']) {
                $this->expect($result, 'column', $table, $old, false);
                $this->expect($result, 'coltype', $table, $old, false);
            }
            $this->expect($result, 'column', $table, $column['name'], true);
            $this->expect($result, 'coltype', $table, $column['name'], true, $column['type'], true);

            return;
        }

        if (preg_match('/^RENAME\s+COLUMN\s+`?(\w+)`?\s+TO\s+`?(\w+)`?$/i', $clause, $m)) {
            $old = strtolower($m[1]);
            $new = strtolower($m[2]);
            $type = $result['expectations']["coltype:{$table}.{$old}"]['type'] ?? null;
            $this->expect($result, 'column', $table, $old, false);
            $this->expect($result, 'coltype', $table, $old, false);
            $this->expect($result, 'column', $table, $new, true);
            if ($type !== null) {
                $this->expect($result, 'coltype', $table, $new, true, $type);
            }

            return;
        }

        if (preg_match('/^DROP\s+(?:INDEX|KEY)\s+`?(\w+)`?$/i', $clause, $m)) {
            $this->expect($result, 'index', $table, strtolower($m[1]), false);

            return;
        }

        if (preg_match('/^DROP\s+(?:FOREIGN\s+KEY|CONSTRAINT|CHECK)\s+`?(\w+)`?$/i', $clause, $m)) {
            $this->expect($result, 'constraint', $table, strtolower($m[1]), false);

            return;
        }

        if (
            preg_match('/^DROP\s+(?:COLUMN\s+)?`?(\w+)`?$/i', $clause, $m)
            && !in_array(strtoupper($m[1]), ['PRIMARY', 'INDEX', 'KEY', 'FOREIGN', 'CONSTRAINT', 'CHECK'], true)
        ) {
            $this->expect($result, 'column', $table, strtolower($m[1]), false);
            $this->expect($result, 'coltype', $table, strtolower($m[1]), false);

            return;
        }

        if (preg_match('/^RENAME\s+(?:TO\s+|AS\s+)?`?(\w+)`?$/i', $clause, $m)) {
            $this->dropTable($result, $table);
            $this->expect($result, 'table', strtolower($m[1]), strtolower($m[1]), true);

            return;
        }

        // Table options and other clauses without a checkable effect.
        if (preg_match('/^(ENGINE|DEFAULT\s+CHARSET|CHARACTER\s+SET|CONVERT\s+TO|COLLATE|COMMENT|AUTO_INCREMENT|ALTER\s+(?:COLUMN\s+)?`?\w+`?\s+(?:SET|DROP)\s+DEFAULT|ALGORITHM|LOCK|DROP\s+PRIMARY\s+KEY)\b/i', $clause)) {
            return;
        }

        $result['unsupported'][] = "ALTER TABLE {$table} {$clause}";
    }

    /** @return array{name: string, type: string}|null */
    private function parseColumnDefinition(string $definition): ?array
    {
        if (!preg_match('/^`?(\w+)`?\s+(.+)$/s', trim($definition), $m)) {
            return null;
        }

        $tokens = $this->tokenize($m[2]);
        $typeTokens = [];
        foreach ($tokens as $token) {
            if (in_array(strtoupper($token), self::TYPE_TERMINATORS, true)) {
                break;
            }
            $typeTokens[] = $token;
        }

        if ($typeTokens === []) {
            return null;
        }

        return ['name' => strtolower($m[1]), 'type' => self::normalizeType(implode(' ', $typeTokens))];
    }

    /**
     * Brings a declared type and information_schema.COLUMNS.COLUMN_TYPE into a comparable form:
     * lower case, no integer display widths, aliases resolved, no blanks inside parentheses.
     */
    public static function normalizeType(string $type): string
    {
        $type = trim($type);

        // Lower-case everything outside of quoted ENUM/SET values.
        $parts = preg_split("/('(?:[^'\\\\]|\\\\.|'')*')/", $type, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$type];
        foreach ($parts as $i => $part) {
            if ($i % 2 === 0) {
                $part = strtolower($part);
                $part = (string) preg_replace('/\s*\(\s*/', '(', $part);
                $part = (string) preg_replace('/\s*,\s*/', ',', $part);
                $part = (string) preg_replace('/\s*\)/', ')', $part);
                $part = (string) preg_replace('/\s+/', ' ', $part);
            }
            $parts[$i] = $part;
        }
        $type = implode('', $parts);

        $type = (string) preg_replace('/^(boolean|bool)\b/', 'tinyint', $type);
        $type = (string) preg_replace('/^integer\b/', 'int', $type);
        $type = (string) preg_replace('/^dec\b|^numeric\b|^fixed\b/', 'decimal', $type);
        $type = (string) preg_replace('/^(tinyint|smallint|mediumint|int|bigint)\(\d+\)/', '$1', $type);
        $type = (string) preg_replace('/^decimal(?!\()/', 'decimal(10,0)', $type);
        $type = (string) preg_replace('/^decimal\((\d+)\)/', 'decimal($1,0)', $type);
        $type = (string) preg_replace('/ zerofill$/', '', $type);

        return trim($type);
    }

    /**
     * @param array{expectations: array<string, array<string, mixed>>, dataStatements: int, unsupported: list<string>} $result
     */
    private function expect(array &$result, string $kind, string $table, string $name, bool $present, ?string $type = null, bool $strict = false): void
    {
        $key = "{$kind}:{$table}.{$name}";
        // Re-insert so the order reflects the last change.
        unset($result['expectations'][$key]);
        $entry = ['kind' => $kind, 'table' => $table, 'name' => $name, 'present' => $present];
        if ($type !== null) {
            $entry['type'] = $type;
            $entry['strict'] = $strict;
        }
        $result['expectations'][$key] = $entry;
    }

    /** @param array{expectations: array<string, array<string, mixed>>, dataStatements: int, unsupported: list<string>} $result */
    private function dropTable(array &$result, string $table): void
    {
        foreach ($result['expectations'] as $key => $entry) {
            if ($entry['table'] === $table) {
                unset($result['expectations'][$key]);
            }
        }
        $this->expect($result, 'table', $table, $table, false);
    }

    private function stripComments(string $sql): string
    {
        $out = '';
        $len = strlen($sql);
        $quote = null;

        for ($i = 0; $i < $len; $i++) {
            $c = $sql[$i];

            if ($quote !== null) {
                $out .= $c;
                if ($c === '\\' && $i + 1 < $len) {
                    $out .= $sql[++$i];
                } elseif ($c === $quote) {
                    $quote = null;
                }

                continue;
            }

            if ($c === "'" || $c === '"' || $c === '`') {
                $quote = $c;
                $out .= $c;

                continue;
            }

            if (($c === '-' && substr($sql, $i, 3) === '-- ') || ($c === '-' && substr($sql, $i, 3) === "--\n") || $c === '#') {
                $end = strpos($sql, "\n", $i);
                $i = $end === false ? $len : $end - 1;

                continue;
            }

            if ($c === '/' && ($sql[$i + 1] ?? '') === '*') {
                $end = strpos($sql, '*/', $i + 2);
                $i = $end === false ? $len : $end + 1;
                $out .= ' ';

                continue;
            }

            $out .= $c;
        }

        return $out;
    }

    /** @return list<string> */
    private function splitStatements(string $sql): array
    {
        return array_values(array_filter(
            array_map('trim', $this->splitTopLevel($sql, ';')),
            static fn (string $s): bool => $s !== ''
        ));
    }

    /**
     * Splits on $separator outside of quotes and parentheses.
     *
     * @return list<string>
     */
    private function splitTopLevel(string $text, string $separator): array
    {
        $parts = [];
        $current = '';
        $depth = 0;
        $quote = null;
        $len = strlen($text);

        for ($i = 0; $i < $len; $i++) {
            $c = $text[$i];

            if ($quote !== null) {
                $current .= $c;
                if ($c === '\\' && $i + 1 < $len) {
                    $current .= $text[++$i];
                } elseif ($c === $quote) {
                    $quote = null;
                }

                continue;
            }

            if ($c === "'" || $c === '"' || $c === '`') {
                $quote = $c;
            } elseif ($c === '(') {
                $depth++;
            } elseif ($c === ')') {
                $depth--;
            } elseif ($c === $separator && $depth === 0) {
                $parts[] = $current;
                $current = '';

                continue;
            }

            $current .= $c;
        }
        $parts[] = $current;

        return $parts;
    }

    /**
     * Splits a column definition into words; a parenthesised group (including
     * quoted strings in it) stays attached to the preceding word, e.g.
     * "ENUM('a', 'b')" or "DECIMAL(10, 2)".
     *
     * @return list<string>
     */
    private function tokenize(string $text): array
    {
        $tokens = [];
        $current = '';
        $depth = 0;
        $quote = null;
        $len = strlen($text);

        for ($i = 0; $i < $len; $i++) {
            $c = $text[$i];

            if ($quote !== null) {
                $current .= $c;
                if ($c === '\\' && $i + 1 < $len) {
                    $current .= $text[++$i];
                } elseif ($c === $quote) {
                    $quote = null;
                }

                continue;
            }

            if ($c === "'" || $c === '"') {
                $quote = $c;
            } elseif ($c === '(') {
                $depth++;
            } elseif ($c === ')') {
                $depth--;
            } elseif (ctype_space($c) && $depth === 0) {
                // Keep "INT (11)" together with its parenthesis.
                $next = ltrim(substr($text, $i));
                if ($current !== '' && !str_starts_with($next, '(')) {
                    $tokens[] = $current;
                    $current = '';
                }

                continue;
            }

            $current .= $c;
        }

        if ($current !== '') {
            $tokens[] = $current;
        }

        return $tokens;
    }
}
