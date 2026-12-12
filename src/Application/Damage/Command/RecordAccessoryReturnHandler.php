<?php

declare(strict_types=1);

namespace App\Application\Damage\Command;

use App\Application\Command\CommandHandlerInterface;
use App\Application\Command\CommandInterface;
use App\Application\Damage\AccessoryDamages;
use App\Domain\Damage\DamageRepositoryInterface;
use App\Domain\Exception\NotFoundException;
use App\Domain\Exception\ValidationException;

/**
 * Late delivery of missing accessory pieces: part of them reduces the missing
 * quantity and the amount, all of them discard the damage (see AccessoryDamages).
 *
 * @return list<string> notices for the user
 */
final class RecordAccessoryReturnHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly DamageRepositoryInterface $damages,
        private readonly AccessoryDamages $accessoryDamages,
    ) {
    }

    public function handle(CommandInterface $command): array
    {
        assert($command instanceof RecordAccessoryReturn);

        $damage = $this->damages->findById($command->damageId)
            ?? throw new NotFoundException('Schaden wurde nicht gefunden.');
        $quantity = filter_var(trim($command->quantity), FILTER_VALIDATE_INT);
        if ($quantity === false) {
            throw new ValidationException(['quantity' => 'Bitte eine gültige Anzahl angeben.']);
        }

        return $this->accessoryDamages->recordReturn($damage, $quantity, $command->recordedByName);
    }
}
