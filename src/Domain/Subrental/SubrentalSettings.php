<?php

declare(strict_types=1);

namespace App\Domain\Subrental;

/** Settings of the subrental module: lead time (days) of the return reminder and whether reminders go out as push. */
final class SubrentalSettings
{
    public function __construct(
        public int $reminderDaysBefore = 2,
        public bool $pushEnabled = true,
    ) {
    }
}
