<?php

declare(strict_types=1);

namespace App\Application\Deposit\Query;

use App\Application\Query\QueryInterface;

/**
 * Events with a deposit: every event of the last 90 / next 180 days that
 * requires one plus every event that still holds a deposit.
 */
final class ListDeposits implements QueryInterface
{
    public function __construct(public readonly ?string $status = null) // DepositStatus value
    {
    }
}
