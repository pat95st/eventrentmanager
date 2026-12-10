<?php

declare(strict_types=1);

namespace Tests\Unit\Application\Audit;

use App\Application\Audit\AuditSanitizer;
use Codeception\Test\Unit;

final class AuditSanitizerTest extends Unit
{
    public function testSecretsAreNeverStored(): void
    {
        $changes = AuditSanitizer::changes([
            'password_hash' => ['old', 'new'],
            'smtp_password' => [null, 'geheim'],
            'name' => ['A', 'B'],
        ]);

        self::assertSame(['***', '***'], $changes['password_hash']);
        self::assertSame([null, '***'], $changes['smtp_password']);
        self::assertSame(['A', 'B'], $changes['name']);
    }

    public function testIbansAreMasked(): void
    {
        self::assertSame('DE** **** **** **** **30 00', AuditSanitizer::maskIban('de89 3704 0044 0532 0130 00'));
        $changes = AuditSanitizer::changes(['iban' => [null, 'DE89370400440532013000']]);
        self::assertNull($changes['iban'][0]);
        self::assertStringNotContainsString('3704', (string) $changes['iban'][1]);
        self::assertStringEndsWith('30 00', (string) $changes['iban'][1]);
    }

    public function testNestedRowsAreSanitized(): void
    {
        $changes = AuditSanitizer::changes(['accounts[1]' => [null, ['iban' => 'DE89370400440532013000', 'api_key' => 'k', 'label' => 'Haus']]]);

        self::assertSame('***', $changes['accounts[1]'][1]['api_key']);
        self::assertSame('Haus', $changes['accounts[1]'][1]['label']);
        self::assertStringStartsWith('DE**', $changes['accounts[1]'][1]['iban']);
    }
}
