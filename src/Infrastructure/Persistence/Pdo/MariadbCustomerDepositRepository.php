<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Pdo;

use App\Domain\Deposit\CustomerDepositMode;
use App\Domain\Deposit\CustomerDepositRepositoryInterface;
use App\Domain\Deposit\CustomerDepositSetting;
use PDO;

final class MariadbCustomerDepositRepository implements CustomerDepositRepositoryInterface
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function forCustomer(string $customerId): CustomerDepositSetting
    {
        $stmt = $this->pdo->prepare('SELECT deposit_mode, deposit_amount FROM customers WHERE id = :id');
        $stmt->execute(['id' => $customerId]);
        $row = $stmt->fetch();
        if ($row === false) {
            return new CustomerDepositSetting();
        }

        return new CustomerDepositSetting(
            CustomerDepositMode::tryFrom((string) $row['deposit_mode']) ?? CustomerDepositMode::Default,
            $row['deposit_amount'] !== null ? (string) $row['deposit_amount'] : null,
        );
    }

    public function save(string $customerId, CustomerDepositSetting $setting): void
    {
        $this->pdo->prepare('UPDATE customers SET deposit_mode = :mode, deposit_amount = :amount WHERE id = :id')
            ->execute(['mode' => $setting->mode->value, 'amount' => $setting->amount, 'id' => $customerId]);
    }
}
