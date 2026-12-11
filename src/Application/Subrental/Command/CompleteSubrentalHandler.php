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

/** Returned => completed (manually, e.g. once the supplier invoice is checked). */
final class CompleteSubrentalHandler implements CommandHandlerInterface
{
    public function __construct(private readonly SubrentalRepositoryInterface $subrentals)
    {
    }

    public function handle(CommandInterface $command): mixed
    {
        assert($command instanceof CompleteSubrental);
        $subrental = SubrentalRules::require($this->subrentals, $command->id);
        if ($subrental->status !== SubrentalStatus::Returned) {
            throw new ConflictException('Nur eine an den Lieferanten zurückgegebene Fremdanmietung kann abgeschlossen werden.');
        }
        $subrental->status = SubrentalStatus::Completed;
        $subrental->updatedAt = new DateTimeImmutable();
        $this->subrentals->save($subrental);

        return null;
    }
}
