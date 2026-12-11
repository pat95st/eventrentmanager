<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Pdo;

use PDO;

/**
 * PDO connection that allows nested transactions through savepoints.
 *
 * Many repositories open their own transaction (e.g. replaceItems()). A use
 * case that has to combine several of them atomically (see
 * AcceptOfferOnlineHandler) opens an outer transaction; inner
 * beginTransaction() calls then create a savepoint instead of failing with
 * "There is already an active transaction". Without an outer transaction the
 * behaviour is exactly that of a plain PDO.
 */
class NestingPdo extends PDO
{
    private int $depth = 0;

    public function beginTransaction(): bool
    {
        if ($this->depth === 0) {
            $result = parent::beginTransaction();
            if ($result) {
                $this->depth = 1;
            }

            return $result;
        }

        $this->exec('SAVEPOINT ' . $this->savepointName($this->depth));
        $this->depth++;

        return true;
    }

    public function commit(): bool
    {
        if ($this->depth <= 1) {
            $this->depth = 0;

            return parent::commit();
        }

        $this->depth--;
        $this->exec('RELEASE SAVEPOINT ' . $this->savepointName($this->depth));

        return true;
    }

    public function rollBack(): bool
    {
        if ($this->depth <= 1) {
            $this->depth = 0;

            return parent::rollBack();
        }

        $this->depth--;
        $this->exec('ROLLBACK TO SAVEPOINT ' . $this->savepointName($this->depth));

        return true;
    }

    private function savepointName(int $level): string
    {
        return 'nested_' . $level;
    }
}
