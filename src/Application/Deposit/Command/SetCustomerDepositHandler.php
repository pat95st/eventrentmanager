<?php

declare(strict_types=1);

namespace App\Application\Deposit\Command;

use App\Application\Command\CommandHandlerInterface;
use App\Application\Command\CommandInterface;
use App\Domain\Deposit\CustomerDepositMode;
use App\Domain\Deposit\CustomerDepositRepositoryInterface;
use App\Domain\Deposit\CustomerDepositSetting;
use App\Domain\Exception\ValidationException;

final class SetCustomerDepositHandler implements CommandHandlerInterface
{
    use ParsesDepositInput;

    public function __construct(private readonly CustomerDepositRepositoryInterface $customerDeposits)
    {
    }

    public function handle(CommandInterface $command): mixed
    {
        assert($command instanceof SetCustomerDeposit);

        $errors = [];
        $mode = CustomerDepositMode::tryFrom($command->mode);
        if ($mode === null) {
            $errors['deposit_mode'] = 'Bitte eine Kautionsregel wählen.';
        }
        $amount = $this->parseAmount($command->amount, 'deposit_amount', $errors);
        if ($mode === CustomerDepositMode::Fixed && !isset($errors['deposit_amount']) && ($amount === null || (float) $amount <= 0)) {
            $errors['deposit_amount'] = 'Bitte einen festen Kautionsbetrag angeben.';
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }
        $this->customerDeposits->save($command->customerId, new CustomerDepositSetting($mode, $mode === CustomerDepositMode::Fixed ? $amount : null));

        return null;
    }
}
