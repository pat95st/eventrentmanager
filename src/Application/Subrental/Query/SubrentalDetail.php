<?php

declare(strict_types=1);

namespace App\Application\Subrental\Query;

use App\Domain\Receipt\Receipt;

/** Detail page of a subrental. */
final class SubrentalDetail
{
    /** @param Receipt[] $receiptOptions receipts of the supplier that can be linked */
    public function __construct(
        public readonly SubrentalListEntry $entry,
        public readonly ?Receipt $receipt,
        public readonly array $receiptOptions,
        public readonly bool $itemsEditable,
    ) {
    }
}
