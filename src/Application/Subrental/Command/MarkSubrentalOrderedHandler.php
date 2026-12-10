<?php

declare(strict_types=1);

namespace App\Application\Subrental\Command;

use App\Application\Command\CommandHandlerInterface;
use App\Application\Command\CommandInterface;
use App\Application\Subrental\SubrentalRules;
use App\Domain\Exception\ConflictException;
use App\Domain\Exception\ValidationException;
use App\Domain\Subrental\SubrentalRepositoryInterface;
use App\Domain\Subrental\SubrentalStatus;
use DateTimeImmutable;

/** Draft => ordered: from now on the article positions count towards the availability. */
final class MarkSubrentalOrderedHandler implements CommandHandlerInterface
{
    public function __construct(private readonly SubrentalRepositoryInterface $subrentals)
    {
    }

    public function handle(CommandInterface $command): mixed
    {
        assert($command instanceof MarkSubrentalOrdered);
        $subrental = SubrentalRules::require($this->subrentals, $command->id);
        if ($subrental->status !== SubrentalStatus::Draft) {
            throw new ConflictException('Nur ein Entwurf kann als bestellt markiert werden.');
        }
        if ($this->subrentals->findItemsBySubrental($subrental->id) === []) {
            throw new ValidationException(['items' => 'Bitte zuerst mindestens eine Position erfassen.']);
        }
        $now = new DateTimeImmutable();
        $subrental->status = SubrentalStatus::Ordered;
        $subrental->orderedAt = $now;
        $subrental->updatedAt = $now;
        $this->subrentals->save($subrental);

        return null;
    }
}
