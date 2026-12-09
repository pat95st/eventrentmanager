<?php

declare(strict_types=1);

namespace App\Application\Damage\Command;

use App\Application\Command\CommandHandlerInterface;
use App\Application\Command\CommandInterface;
use App\Domain\Damage\DamageLiability;
use App\Domain\Damage\DamageRepositoryInterface;
use App\Domain\Exception\NotFoundException;
use App\Domain\Exception\ValidationException;
use DateTimeImmutable;

/**
 * Once a damage is on a damage invoice, liability and amounts are fixed (the
 * invoice is the record); title, description and the block stay editable.
 */
final class UpdateDamageHandler implements CommandHandlerInterface
{
    use ParsesDamageInput;

    public function __construct(private readonly DamageRepositoryInterface $damages)
    {
    }

    public function handle(CommandInterface $command): mixed
    {
        assert($command instanceof UpdateDamage);

        $damage = $this->damages->findById($command->damageId)
            ?? throw new NotFoundException('Schaden wurde nicht gefunden.');

        $errors = [];
        $title = trim($command->title);
        if ($title === '') {
            $errors['title'] = 'Bitte kurz beschreiben, was beschädigt ist.';
        } elseif (mb_strlen($title) > 255) {
            $errors['title'] = 'Die Kurzbeschreibung darf höchstens 255 Zeichen lang sein.';
        }

        $liability = DamageLiability::tryFrom($command->liability);
        if ($liability === null) {
            $errors['liability'] = 'Bitte angeben, wer für den Schaden haftet.';
        } elseif ($damage->isInternal() && $liability !== DamageLiability::Intern) {
            $errors['liability'] = 'Ein Schaden ohne Veranstaltung kann keinem Kunden zugeordnet werden.';
        }

        $estimated = $this->parseAmount($command->estimatedAmount, 'estimated_amount', $errors);
        $final = $this->parseAmount($command->finalAmount, 'final_amount', $errors);

        if ($damage->invoiceId !== null && $errors === []) {
            if ($liability !== $damage->liability || $estimated !== $damage->estimatedAmount || $final !== $damage->finalAmount || $command->isTotalLoss !== $damage->isTotalLoss) {
                $errors['final_amount'] = 'Der Schaden ist bereits abgerechnet. Haftung und Beträge lassen sich nicht mehr ändern.';
            }
        }

        if ($errors !== []) {
            throw new ValidationException($errors);
        }
        assert($liability !== null);

        $damage->title = $title;
        $damage->description = $this->nullIfBlank($command->description);
        $damage->liability = $liability;
        $damage->isTotalLoss = $command->isTotalLoss;
        $damage->estimatedAmount = $estimated;
        $damage->finalAmount = $final;
        $damage->blocksUnit = $damage->inventoryNumberId !== null && $command->blocksUnit;
        $damage->updatedAt = new DateTimeImmutable();
        $this->damages->save($damage);

        return null;
    }
}
