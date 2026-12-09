<?php

declare(strict_types=1);

namespace App\Application\Damage\Command;

use App\Application\Command\CommandInterface;

/** Deletes a damage reported by mistake (not once it is on a damage invoice). */
final class DeleteDamage implements CommandInterface
{
    public function __construct(public readonly string $damageId)
    {
    }
}
