<?php

declare(strict_types=1);

namespace App\Application\Subrental\Command;

use App\Application\Command\CommandHandlerInterface;
use App\Application\Command\CommandInterface;
use App\Application\Subrental\SubrentalRules;
use App\Domain\Exception\ConflictException;
use App\Domain\Subrental\SubrentalIssueRepositoryInterface;
use App\Domain\Subrental\SubrentalItem;
use App\Domain\Subrental\SubrentalRepositoryInterface;
use App\Domain\Subrental\SubrentalStatus;
use DateTimeImmutable;

/** Cancels a draft or an ordered subrental as long as nothing arrived or was handed out. */
final class CancelSubrentalHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly SubrentalRepositoryInterface $subrentals,
        private readonly SubrentalIssueRepositoryInterface $issues,
    ) {
    }

    public function handle(CommandInterface $command): mixed
    {
        assert($command instanceof CancelSubrental);
        $subrental = SubrentalRules::require($this->subrentals, $command->id);
        if ($subrental->status !== SubrentalStatus::Draft && $subrental->status !== SubrentalStatus::Ordered) {
            throw new ConflictException('Nur Entwürfe und bestellte Fremdanmietungen können storniert werden.');
        }
        $items = $this->subrentals->findItemsBySubrental($subrental->id);
        foreach ($items as $item) {
            if ($item->receivedQuantity > 0) {
                throw new ConflictException('Es wurde bereits Material erhalten – bitte stattdessen die Rückgabe an den Lieferanten erfassen.');
            }
        }
        if ($this->issues->findByItems(array_map(static fn (SubrentalItem $i) => $i->id, $items)) !== []) {
            throw new ConflictException('Fremdes Material dieser Anmietung wurde bereits an eine Veranstaltung ausgegeben.');
        }
        $subrental->status = SubrentalStatus::Cancelled;
        $subrental->updatedAt = new DateTimeImmutable();
        $this->subrentals->save($subrental);

        return null;
    }
}
