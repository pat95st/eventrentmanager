<?php

declare(strict_types=1);

namespace App\Application\Deposit\Command;

use App\Application\Command\CommandHandlerInterface;
use App\Application\Command\CommandInterface;
use App\Application\Deposit\DepositService;
use App\Domain\Deposit\DepositRepositoryInterface;
use App\Domain\Exception\NotFoundException;
use App\Domain\Exception\ValidationException;
use App\Domain\Rental\RentalRepositoryInterface;
use DateTimeImmutable;

final class SetDepositAmountHandler implements CommandHandlerInterface
{
    use ParsesDepositInput;

    public function __construct(
        private readonly RentalRepositoryInterface $rentals,
        private readonly DepositRepositoryInterface $deposits,
        private readonly DepositService $service,
    ) {
    }

    public function handle(CommandInterface $command): mixed
    {
        assert($command instanceof SetDepositAmount);

        $rental = $this->rentals->findById($command->rentalId)
            ?? throw new NotFoundException('Veranstaltung wurde nicht gefunden.');
        $errors = [];
        $amount = $this->parseAmount($command->amount, 'amount', $errors);
        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        $deposit = $this->service->depositFor($rental);
        $deposit->amountOverride = $amount;
        $deposit->overrideReason = $amount !== null ? mb_substr((string) $this->nullIfBlank($command->reason), 0, 500) ?: null : null;
        $deposit->updatedAt = new DateTimeImmutable();
        $this->deposits->save($deposit);

        return null;
    }
}
