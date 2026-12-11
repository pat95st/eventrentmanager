<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Pdo;

use App\Domain\Costing\UserCostRate;
use App\Domain\Costing\UserCostRateRepositoryInterface;
use PDO;

/** Table user_cost_rates (migration 203). */
final class MariadbUserCostRateRepository implements UserCostRateRepositoryInterface
{
    /** @var array<string, ?UserCostRate> */
    private array $cache = [];

    public function __construct(private readonly PDO $pdo)
    {
    }

    public function find(string $userId): ?UserCostRate
    {
        if (array_key_exists($userId, $this->cache)) {
            return $this->cache[$userId];
        }
        $statement = $this->pdo->prepare('SELECT user_id, hourly_rate, daily_rate FROM user_cost_rates WHERE user_id = :user_id');
        $statement->execute(['user_id' => $userId]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return $this->cache[$userId] = $row ? new UserCostRate(
            (string) $row['user_id'],
            $row['hourly_rate'] !== null ? (string) $row['hourly_rate'] : null,
            $row['daily_rate'] !== null ? (string) $row['daily_rate'] : null,
        ) : null;
    }

    public function save(UserCostRate $rate): void
    {
        unset($this->cache[$rate->userId]);
        if ($rate->isEmpty()) {
            $this->pdo->prepare('DELETE FROM user_cost_rates WHERE user_id = :user_id')->execute(['user_id' => $rate->userId]);

            return;
        }
        $this->pdo->prepare(
            'INSERT INTO user_cost_rates (user_id, hourly_rate, daily_rate) VALUES (:user_id, :hourly, :daily)
             ON DUPLICATE KEY UPDATE hourly_rate = VALUES(hourly_rate), daily_rate = VALUES(daily_rate)'
        )->execute(['user_id' => $rate->userId, 'hourly' => $rate->hourlyRate, 'daily' => $rate->dailyRate]);
    }
}
