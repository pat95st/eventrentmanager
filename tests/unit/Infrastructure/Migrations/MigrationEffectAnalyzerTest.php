<?php

declare(strict_types=1);

namespace Tests\Unit\Infrastructure\Migrations;

use App\Infrastructure\Migrations\MigrationEffectAnalyzer;
use Codeception\Test\Unit;

final class MigrationEffectAnalyzerTest extends Unit
{
    private const ROOT = __DIR__ . '/../../../..';

    /** @return array<string, bool> key => expected presence */
    private function presence(string $sql): array
    {
        return array_map(
            static fn (array $e): bool => $e['present'],
            (new MigrationEffectAnalyzer())->analyze($sql)['expectations']
        );
    }

    public function testCreateTableYieldsTableColumnsIndexesAndConstraints(): void
    {
        $result = (new MigrationEffectAnalyzer())->analyze(<<<'SQL'
            -- comment; with semicolon
            CREATE TABLE IF NOT EXISTS `things` (
                id    CHAR(36)      NOT NULL PRIMARY KEY,
                kind  ENUM('a', 'b,c') NOT NULL DEFAULT 'a',
                price DECIMAL(10, 2) NULL,
                qty   INT(11) UNSIGNED NOT NULL,
                owner CHAR(36) NULL,
                CONSTRAINT fk_things_owner FOREIGN KEY (owner) REFERENCES users (id),
                UNIQUE KEY uq_things_kind (kind),
                INDEX idx_things_qty (qty),
                PRIMARY KEY (id)
            ) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4;
            SQL);

        $e = $result['expectations'];
        self::assertTrue($e['table:things.things']['present']);
        self::assertSame('char(36)', $e['coltype:things.id']['type']);
        self::assertSame("enum('a','b,c')", $e['coltype:things.kind']['type']);
        self::assertSame('decimal(10,2)', $e['coltype:things.price']['type']);
        self::assertSame('int unsigned', $e['coltype:things.qty']['type']);
        self::assertFalse($e['coltype:things.qty']['strict']);
        self::assertArrayHasKey('constraint:things.fk_things_owner', $e);
        self::assertArrayHasKey('index:things.uq_things_kind', $e);
        self::assertArrayHasKey('index:things.idx_things_qty', $e);
        self::assertSame([], $result['unsupported']);
    }

    public function testAlterTableNetEffectWithinOneFile(): void
    {
        $presence = $this->presence(<<<'SQL'
            ALTER TABLE offers
                ADD COLUMN intro_html MEDIUMTEXT NULL AFTER intro_markdown,
                ADD COLUMN IF NOT EXISTS note VARCHAR(10) NULL,
                ADD INDEX idx_offers_note (note);
            UPDATE offers SET intro_html = intro_markdown;
            ALTER TABLE offers DROP COLUMN intro_markdown, DROP INDEX idx_offers_old, DROP FOREIGN KEY fk_offers_old;
            ALTER TABLE offers ADD COLUMN temp INT NULL;
            ALTER TABLE offers DROP COLUMN temp;
            SQL);

        self::assertTrue($presence['column:offers.intro_html']);
        self::assertTrue($presence['column:offers.note']);
        self::assertTrue($presence['index:offers.idx_offers_note']);
        self::assertFalse($presence['column:offers.intro_markdown']);
        self::assertFalse($presence['index:offers.idx_offers_old']);
        self::assertFalse($presence['constraint:offers.fk_offers_old']);
        self::assertFalse($presence['column:offers.temp']);
    }

    public function testModifyAndChangeAreStrictTypeChecks(): void
    {
        $e = (new MigrationEffectAnalyzer())->analyze(<<<'SQL'
            ALTER TABLE a MODIFY document_type ENUM('invoice', 'offer') NOT NULL;
            ALTER TABLE a CHANGE COLUMN old_name new_name VARCHAR(20) NULL;
            SQL)['expectations'];

        self::assertTrue($e['coltype:a.document_type']['strict']);
        self::assertSame("enum('invoice','offer')", $e['coltype:a.document_type']['type']);
        self::assertTrue($e['coltype:a.new_name']['strict']);
        self::assertFalse($e['column:a.old_name']['present']);
    }

    public function testDropTableDiscardsEarlierExpectationsOfThatTable(): void
    {
        $presence = $this->presence(<<<'SQL'
            CREATE TABLE tmp (id INT NOT NULL);
            DROP TABLE IF EXISTS tmp;
            SQL);

        self::assertSame(['table:tmp.tmp' => false], $presence);
    }

    public function testDataStatementsAreCountedNotChecked(): void
    {
        $result = (new MigrationEffectAnalyzer())->analyze(
            "INSERT IGNORE INTO pricing_settings (id) VALUES (1);\nUPDATE x SET y = 'a;b';\nSET @n = 0;"
        );

        self::assertSame([], $result['expectations']);
        self::assertSame(3, $result['dataStatements']);
    }

    public function testNormalizeTypeMatchesInformationSchemaNotation(): void
    {
        self::assertSame('int unsigned', MigrationEffectAnalyzer::normalizeType('int(10) unsigned'));
        self::assertSame('int unsigned', MigrationEffectAnalyzer::normalizeType('INT UNSIGNED'));
        self::assertSame('tinyint', MigrationEffectAnalyzer::normalizeType('tinyint(1)'));
        self::assertSame('tinyint', MigrationEffectAnalyzer::normalizeType('BOOLEAN'));
        self::assertSame('decimal(10,2)', MigrationEffectAnalyzer::normalizeType('DECIMAL(10, 2)'));
        self::assertSame("enum('A','b')", MigrationEffectAnalyzer::normalizeType("ENUM('A', 'b')"));
    }

    public function testEveryRepositoryMigrationIsFullyUnderstood(): void
    {
        $analyzer = new MigrationEffectAnalyzer();
        $unsupported = [];
        foreach (glob(self::ROOT . '/database/migrations/*.sql') ?: [] as $file) {
            foreach ($analyzer->analyze((string) file_get_contents($file))['unsupported'] as $fragment) {
                $unsupported[] = basename($file) . ': ' . $fragment;
            }
        }

        self::assertSame(
            [],
            $unsupported,
            'MigrationEffectAnalyzer versteht diese Anweisungen nicht; bin/mark-applied-migrations.php kann sie nicht prüfen.'
        );
    }
}
