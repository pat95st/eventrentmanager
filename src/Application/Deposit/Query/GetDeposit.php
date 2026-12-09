<?php

declare(strict_types=1);

namespace App\Application\Deposit\Query;

use App\Application\Query\QueryInterface;

final class GetDeposit implements QueryInterface
{
    public function __construct(public readonly string $rentalId)
    {
    }
}
