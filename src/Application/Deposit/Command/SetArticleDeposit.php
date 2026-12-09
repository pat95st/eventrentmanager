<?php

declare(strict_types=1);

namespace App\Application\Deposit\Command;

use App\Application\Command\CommandInterface;

/** Deposit per unit of an article; empty = none. */
final class SetArticleDeposit implements CommandInterface
{
    public function __construct(public readonly string $articleId, public readonly ?string $amount)
    {
    }
}
