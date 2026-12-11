<?php

declare(strict_types=1);

namespace Tests\Support\Fakes;

use App\Domain\CustomerPortal\PublicFormAttemptRepositoryInterface;
use DateTimeImmutable;

/** In-memory test double for PublicFormAttemptRepositoryInterface. */
final class InMemoryPublicFormAttemptRepository implements PublicFormAttemptRepositoryInterface
{
    /** @var array<string, array{counter: int, windowStart: DateTimeImmutable}> */
    public array $rows = [];

    public function find(string $key): ?array
    {
        return $this->rows[$key] ?? null;
    }

    public function store(string $key, string $scope, int $counter, DateTimeImmutable $windowStart): void
    {
        $this->rows[$key] = ['counter' => $counter, 'windowStart' => $windowStart];
    }

    public function purge(DateTimeImmutable $before): void
    {
    }
}
