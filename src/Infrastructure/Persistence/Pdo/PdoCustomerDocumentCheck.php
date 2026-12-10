<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Pdo;

use App\Domain\Customer\CustomerDocumentCheckInterface;
use PDO;

final class PdoCustomerDocumentCheck implements CustomerDocumentCheckInterface
{
    private const TABLES = ['invoices', 'sales', 'offers', 'order_confirmations'];

    public function __construct(private readonly PDO $pdo)
    {
    }

    public function hasDocuments(string $customerId): bool
    {
        foreach (self::TABLES as $table) {
            $stmt = $this->pdo->prepare(sprintf('SELECT 1 FROM %s WHERE customer_id = :id LIMIT 1', $table));
            $stmt->execute(['id' => $customerId]);
            if ($stmt->fetchColumn() !== false) {
                return true;
            }
        }

        return false;
    }
}
