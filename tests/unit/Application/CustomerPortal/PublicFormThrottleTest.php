<?php

declare(strict_types=1);

namespace Tests\Unit\Application\CustomerPortal;

use App\Application\CustomerPortal\PublicFormThrottle;
use Codeception\Test\Unit;
use DateTimeImmutable;
use Tests\Support\Fakes\InMemoryPublicFormAttemptRepository;

final class PublicFormThrottleTest extends Unit
{
    public function testLimitsPerWindowAndSubject(): void
    {
        $repository = new InMemoryPublicFormAttemptRepository();
        $throttle = new PublicFormThrottle($repository);
        $now = new DateTimeImmutable('2026-12-01 10:00');

        for ($i = 0; $i < 3; $i++) {
            self::assertTrue($throttle->allow('login', 'Erika@Example.org', 3, 15, $now->modify("+{$i} minutes")));
        }
        self::assertFalse($throttle->allow('login', 'erika@example.org ', 3, 15, $now->modify('+5 minutes')), 'Subjects are compared case-insensitively.');
        self::assertTrue($throttle->allow('login', 'other@example.org', 3, 15, $now->modify('+5 minutes')));
        self::assertTrue($throttle->allow('inquiry', 'erika@example.org', 3, 15, $now->modify('+5 minutes')), 'Scopes are counted separately.');
        self::assertTrue($throttle->allow('login', 'erika@example.org', 3, 15, $now->modify('+16 minutes')), 'A new window starts after the period.');
    }

    public function testStoresOnlyHashedKeys(): void
    {
        $repository = new InMemoryPublicFormAttemptRepository();
        (new PublicFormThrottle($repository))->allow('login', '203.0.113.7', 3, 15);

        foreach (array_keys($repository->rows) as $key) {
            self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $key);
            self::assertStringNotContainsString('203.0.113.7', $key);
        }
    }
}
