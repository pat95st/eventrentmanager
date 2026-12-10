<?php

declare(strict_types=1);

namespace App\Application\Subrental\Command;

use App\Application\Command\CommandHandlerInterface;
use App\Application\Command\CommandInterface;
use App\Application\Subrental\SubrentalRules;
use App\Domain\Exception\ConflictException;
use App\Domain\Subrental\SubrentalRepositoryInterface;
use App\Domain\Subrental\SubrentalStatus;
use DateTimeImmutable;

/** Books everything still open as received and sets the status "received". */
final class MarkSubrentalReceivedHandler implements CommandHandlerInterface
{
    public function __construct(private readonly SubrentalRepositoryInterface $subrentals)
    {
    }

    public function handle(CommandInterface $command): mixed
    {
        assert($command instanceof MarkSubrentalReceived);
        $subrental = SubrentalRules::require($this->subrentals, $command->id);
        if ($subrental->status !== SubrentalStatus::Ordered) {
            throw new ConflictException('Nur eine bestellte Fremdanmietung kann als erhalten markiert werden.');
        }
        foreach ($this->subrentals->findItemsBySubrental($subrental->id) as $item) {
            if (!$item->isFullyReceived()) {
                $item->receivedQuantity = $item->quantity;
                $this->subrentals->saveItem($item);
            }
        }
        $subrental->status = SubrentalStatus::Received;
        $subrental->updatedAt = new DateTimeImmutable();
        $this->subrentals->save($subrental);

        return null;
    }
}
