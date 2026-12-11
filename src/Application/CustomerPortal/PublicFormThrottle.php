<?php

declare(strict_types=1);

namespace App\Application\CustomerPortal;

use App\Domain\CustomerPortal\PublicFormAttemptRepositoryInterface;
use DateTimeImmutable;

/**
 * Fixed-window limit for the public portal forms (Migration 206): sign-in
 * requests per client and per address, inquiries per client. Keys are
 * hashed, so neither addresses nor IPs are stored in plain text.
 */
final class PublicFormThrottle
{
    public function __construct(private readonly PublicFormAttemptRepositoryInterface $repository)
    {
    }

    /** Counts one attempt; false = limit of the window reached (nothing counted). */
    public function allow(string $scope, string $subject, int $limit, int $windowMinutes, ?DateTimeImmutable $now = null): bool
    {
        $now ??= new DateTimeImmutable();
        $key = hash('sha256', $scope . '|' . mb_strtolower(trim($subject)));
        $row = $this->repository->find($key);

        if ($row === null || $row['windowStart'] <= $now->modify('-' . $windowMinutes . ' minutes')) {
            $this->repository->store($key, $scope, 1, $now);
            if (random_int(1, 50) === 1) {
                $this->repository->purge($now->modify('-2 days'));
            }

            return true;
        }
        if ($row['counter'] >= $limit) {
            return false;
        }
        $this->repository->store($key, $scope, $row['counter'] + 1, $row['windowStart']);

        return true;
    }
}
