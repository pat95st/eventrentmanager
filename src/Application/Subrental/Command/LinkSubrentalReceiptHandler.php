<?php

declare(strict_types=1);

namespace App\Application\Subrental\Command;

use App\Application\Command\CommandHandlerInterface;
use App\Application\Command\CommandInterface;
use App\Application\Subrental\SubrentalRules;
use App\Domain\Exception\ConflictException;
use App\Domain\Exception\ValidationException;
use App\Domain\Receipt\ReceiptRepositoryInterface;
use App\Domain\Subrental\SubrentalRepositoryInterface;
use App\Domain\Subrental\SubrentalStatus;
use App\Shared\Money;
use DateTimeImmutable;

/**
 * Links the supplier invoice (receipt) and stores the net actual cost that
 * replaces the planned costs in the calculation of the event. Not possible
 * with direct billing (the organizer receives the invoice).
 */
final class LinkSubrentalReceiptHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly SubrentalRepositoryInterface $subrentals,
        private readonly ReceiptRepositoryInterface $receipts,
    ) {
    }

    public function handle(CommandInterface $command): mixed
    {
        assert($command instanceof LinkSubrentalReceipt);
        $subrental = SubrentalRules::require($this->subrentals, $command->id);
        if ($subrental->directBilling) {
            throw new ConflictException('Bei Direktabrechnung an den Veranstalter kann kein Beleg verknüpft werden.');
        }
        if ($subrental->status === SubrentalStatus::Cancelled) {
            throw new ConflictException('Eine stornierte Fremdanmietung kann keinen Beleg erhalten.');
        }

        $receiptId = trim($command->receiptId);
        if ($receiptId === '') {
            $subrental->receiptId = null;
            $subrental->actualCost = null;
        } else {
            $receipt = $this->receipts->findById($receiptId);
            if ($receipt === null) {
                throw new ValidationException(['receiptId' => 'Der gewählte Beleg wurde nicht gefunden.']);
            }
            if ($receipt->supplierId !== $subrental->supplierId) {
                throw new ValidationException(['receiptId' => 'Der Beleg gehört zu einem anderen Lieferanten.']);
            }
            $actualCost = Money::normalize($command->actualCost);
            if ($actualCost === false) {
                throw new ValidationException(['actualCost' => 'Bitte gültige Ist-Kosten (netto) angeben, z. B. 249,90.']);
            }
            $subrental->receiptId = $receipt->id;
            $subrental->actualCost = $actualCost ?? number_format((float) $receipt->amount, 2, '.', '');
        }
        $subrental->updatedAt = new DateTimeImmutable();
        $this->subrentals->save($subrental);

        return null;
    }
}
