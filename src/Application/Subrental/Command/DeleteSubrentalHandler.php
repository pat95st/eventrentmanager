<?php

declare(strict_types=1);

namespace App\Application\Subrental\Command;

use App\Application\Command\CommandHandlerInterface;
use App\Application\Command\CommandInterface;
use App\Application\Subrental\SubrentalRules;
use App\Domain\Exception\ConflictException;
use App\Domain\Subrental\SubrentalRepositoryInterface;
use App\Domain\Subrental\SubrentalStatus;

/** Deletes a draft; ordered subrentals are cancelled instead (history). */
final class DeleteSubrentalHandler implements CommandHandlerInterface
{
    public function __construct(private readonly SubrentalRepositoryInterface $subrentals)
    {
    }

    public function handle(CommandInterface $command): mixed
    {
        assert($command instanceof DeleteSubrental);
        $subrental = SubrentalRules::require($this->subrentals, $command->id);
        if ($subrental->status !== SubrentalStatus::Draft) {
            throw new ConflictException('Nur Entwürfe können gelöscht werden. Bestellte Fremdanmietungen bitte stornieren.');
        }
        $this->subrentals->delete($subrental->id);

        return null;
    }
}
