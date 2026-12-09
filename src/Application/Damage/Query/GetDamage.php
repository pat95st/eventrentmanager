<?php

declare(strict_types=1);

namespace App\Application\Damage\Query;

use App\Application\Query\QueryInterface;

final class GetDamage implements QueryInterface
{
    public function __construct(public readonly string $damageId)
    {
    }
}
