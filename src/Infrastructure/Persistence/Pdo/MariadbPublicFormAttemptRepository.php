<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Pdo;

use App\Domain\CustomerPortal\PublicFormAttemptRepositoryInterface;
use DateTimeImmutable;
use PDO;

final class MariadbPublicFormAttemptRepository implements PublicFormAttemptRepositoryInterface
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function find(string $key): ?array
    {
        $stmt = $this->pdo->prepare('SELECT counter, window_start FROM public_form_attempts WHERE attempt_key = :k');
        $stmt->execute(['k' => $key]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row === false) {
            return null;
        }

        return ['counter' => (int) $row['counter'], 'windowStart' => new DateTimeImmutable((string) $row['window_start'])];
    }

    public function store(string $key, string $scope, int $counter, DateTimeImmutable $windowStart): void
    {
        $this->pdo->prepare(
            'INSERT INTO public_form_attempts (attempt_key, scope, counter, window_start) VALUES (:k, :scope, :counter, :start)
             ON DUPLICATE KEY UPDATE counter = VALUES(counter), window_start = VALUES(window_start)'
        )->execute(['k' => $key, 'scope' => $scope, 'counter' => $counter, 'start' => $windowStart->format('Y-m-d H:i:s')]);
    }

    public function purge(DateTimeImmutable $before): void
    {
        $this->pdo->prepare('DELETE FROM public_form_attempts WHERE updated_at < :before')
            ->execute(['before' => $before->format('Y-m-d H:i:s')]);
    }
}
