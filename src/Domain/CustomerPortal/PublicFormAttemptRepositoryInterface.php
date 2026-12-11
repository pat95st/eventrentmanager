<?php

declare(strict_types=1);

namespace App\Domain\CustomerPortal;

use DateTimeImmutable;

/** Counters of the public portal forms (Migration 206, public_form_attempts). */
interface PublicFormAttemptRepositoryInterface
{
    /** @return array{counter: int, windowStart: DateTimeImmutable}|null */
    public function find(string $key): ?array;

    public function store(string $key, string $scope, int $counter, DateTimeImmutable $windowStart): void;

    /** Removes counters that were not touched since $before. */
    public function purge(DateTimeImmutable $before): void;
}
