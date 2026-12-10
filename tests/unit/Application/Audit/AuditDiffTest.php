<?php

declare(strict_types=1);

namespace Tests\Unit\Application\Audit;

use App\Application\Audit\AuditDiff;
use Codeception\Test\Unit;

final class AuditDiffTest extends Unit
{
    public function testReportsOnlyChangedFields(): void
    {
        $changes = AuditDiff::fields(
            ['name' => 'A', 'price' => '12.50', 'qty' => 3, 'zip' => '01234', 'updated_at' => '1'],
            ['name' => 'B', 'price' => '12.5', 'qty' => '3', 'zip' => '1234', 'updated_at' => '2'],
            ['updated_at'],
        );

        self::assertSame(['name' => ['A', 'B'], 'zip' => ['01234', '1234']], $changes);
    }

    public function testCreationAndDeletionListEveryField(): void
    {
        self::assertSame(['a' => [null, 1]], AuditDiff::fields(null, ['a' => 1]));
        self::assertSame(['a' => [1, null]], AuditDiff::fields(['a' => 1], null));
        self::assertSame([], AuditDiff::fields(['a' => null], null));
    }

    public function testRowsAreComparedByPosition(): void
    {
        $changes = AuditDiff::rows(
            'items',
            [['article_id' => 'x', 'quantity' => 1], ['article_id' => 'y', 'quantity' => 2]],
            [['article_id' => 'x', 'quantity' => 5], ['article_id' => 'y', 'quantity' => 2], ['article_id' => 'z', 'quantity' => 1]],
        );

        self::assertSame([
            'items[1].quantity' => [1, 5],
            'items[3]' => [null, ['article_id' => 'z', 'quantity' => 1]],
        ], $changes);
    }
}
