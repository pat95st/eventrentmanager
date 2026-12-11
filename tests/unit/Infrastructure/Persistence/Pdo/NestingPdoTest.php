<?php

declare(strict_types=1);

namespace Tests\Unit\Infrastructure\Persistence\Pdo;

use App\Infrastructure\Persistence\Pdo\NestingPdo;
use Codeception\Test\Unit;
use PDO;

final class NestingPdoTest extends Unit
{
    public function testInnerRollbackOnlyUndoesTheSavepoint(): void
    {
        $pdo = $this->pdo();

        $pdo->beginTransaction();
        $pdo->exec("INSERT INTO t VALUES ('outer')");
        $pdo->beginTransaction();
        $pdo->exec("INSERT INTO t VALUES ('inner')");
        $pdo->rollBack();
        self::assertTrue($pdo->inTransaction());
        $pdo->commit();

        self::assertSame(['outer'], $this->values($pdo));
        self::assertFalse($pdo->inTransaction());
    }

    public function testOuterRollbackUndoesCommittedInnerWork(): void
    {
        $pdo = $this->pdo();

        $pdo->beginTransaction();
        $pdo->beginTransaction();
        $pdo->exec("INSERT INTO t VALUES ('inner')");
        $pdo->commit();
        $pdo->rollBack();

        self::assertSame([], $this->values($pdo));
    }

    public function testBehavesLikePlainPdoWithoutNesting(): void
    {
        $pdo = $this->pdo();

        $pdo->beginTransaction();
        $pdo->exec("INSERT INTO t VALUES ('a')");
        $pdo->commit();
        $pdo->beginTransaction();
        $pdo->exec("INSERT INTO t VALUES ('b')");
        $pdo->rollBack();

        self::assertSame(['a'], $this->values($pdo));
    }

    private function pdo(): NestingPdo
    {
        $pdo = new NestingPdo('sqlite::memory:');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->exec('CREATE TABLE t (v TEXT)');

        return $pdo;
    }

    /** @return list<string> */
    private function values(PDO $pdo): array
    {
        return array_map('strval', $pdo->query('SELECT v FROM t ORDER BY v')->fetchAll(PDO::FETCH_COLUMN));
    }
}
