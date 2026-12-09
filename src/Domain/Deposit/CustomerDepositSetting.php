<?php

declare(strict_types=1);

namespace App\Domain\Deposit;

final class CustomerDepositSetting
{
    public function __construct(
        public readonly CustomerDepositMode $mode = CustomerDepositMode::Default,
        public readonly ?string $amount = null, // with mode "fixed"
    ) {
    }
}
