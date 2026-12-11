<?php

declare(strict_types=1);

namespace App\Application\Subrental\Query;

use App\Application\Query\QueryInterface;

/** Subrentals awaiting return whose deadline lies within the reminder lead time or has passed. */
final class ListSubrentalReturnsDue implements QueryInterface
{
}
