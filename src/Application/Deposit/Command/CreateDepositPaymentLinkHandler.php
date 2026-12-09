<?php

declare(strict_types=1);

namespace App\Application\Deposit\Command;

use App\Application\Command\CommandHandlerInterface;
use App\Application\Command\CommandInterface;
use App\Application\Deposit\DepositService;
use App\Domain\Deposit\DepositRepositoryInterface;
use App\Domain\Exception\NotFoundException;
use App\Domain\Exception\ValidationException;
use App\Domain\OnlinePayment\OnlinePaymentSettingsRepositoryInterface;
use App\Domain\Rental\RentalRepositoryInterface;
use DateTimeImmutable;

final class CreateDepositPaymentLinkHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly RentalRepositoryInterface $rentals,
        private readonly DepositService $service,
        private readonly DepositRepositoryInterface $deposits,
        private readonly OnlinePaymentSettingsRepositoryInterface $onlineSettings,
    ) {
    }

    public function handle(CommandInterface $command): string
    {
        assert($command instanceof CreateDepositPaymentLink);

        $rental = $this->rentals->findById($command->rentalId)
            ?? throw new NotFoundException('Veranstaltung wurde nicht gefunden.');
        if (!$this->onlineSettings->get()->isAnyProviderUsable()) {
            throw new ValidationException(['payment_link' => 'Es ist kein Online-Zahlungsanbieter eingerichtet (Einstellungen > Online-Zahlung).']);
        }
        if ($this->service->overview($rental)->outstandingCents() <= 0) {
            throw new ValidationException(['payment_link' => 'Es ist keine Kaution offen.']);
        }

        $deposit = $this->service->depositFor($rental);
        if ($deposit->paymentToken === null || $command->renew) {
            $deposit->paymentToken = bin2hex(random_bytes(32));
            $deposit->updatedAt = new DateTimeImmutable();
            $this->deposits->save($deposit);
        }

        return $deposit->paymentToken;
    }
}
