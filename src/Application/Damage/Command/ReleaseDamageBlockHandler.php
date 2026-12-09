<?php

declare(strict_types=1);

namespace App\Application\Damage\Command;

use App\Application\Command\CommandHandlerInterface;
use App\Application\Command\CommandInterface;
use App\Domain\Damage\DamageRepositoryInterface;
use App\Domain\Exception\NotFoundException;
use DateTimeImmutable;

final class ReleaseDamageBlockHandler implements CommandHandlerInterface
{
    public function __construct(private readonly DamageRepositoryInterface $damages)
    {
    }

    public function handle(CommandInterface $command): mixed
    {
        assert($command instanceof ReleaseDamageBlock);

        $damage = $this->damages->findById($command->damageId)
            ?? throw new NotFoundException('Schaden wurde nicht gefunden.');
        $damage->blocksUnit = false;
        $damage->updatedAt = new DateTimeImmutable();
        $this->damages->save($damage);

        return null;
    }
}
