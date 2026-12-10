<?php

declare(strict_types=1);

namespace App\Application\Subrental\Command;

use App\Application\Command\CommandInterface;

final class LinkSubrentalReceipt implements CommandInterface
{
    public function __construct(
        public readonly string $id,
        public readonly string $receiptId, // '' = remove the link
        public readonly string $actualCost, // net; '' = amount of the receipt
    ) {
    }
}
