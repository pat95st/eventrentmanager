<?php

declare(strict_types=1);

namespace App\Application\Damage\Command;

use App\Application\Command\CommandHandlerInterface;
use App\Application\Command\CommandInterface;
use App\Domain\Damage\DamageRepositoryInterface;
use App\Domain\Exception\NotFoundException;
use App\Domain\Exception\ValidationException;
use App\Domain\Rma\Rma;
use App\Domain\Rma\RmaKind;
use App\Domain\Rma\RmaRepositoryInterface;
use App\Shared\Uuid;
use DateTimeImmutable;

final class CreateRmaForDamageHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly DamageRepositoryInterface $damages,
        private readonly RmaRepositoryInterface $rmas,
    ) {
    }

    public function handle(CommandInterface $command): string
    {
        assert($command instanceof CreateRmaForDamage);

        $damage = $this->damages->findById($command->damageId)
            ?? throw new NotFoundException('Schaden wurde nicht gefunden.');
        if ($damage->inventoryNumberId === null) {
            throw new ValidationException(['rma' => 'Für einen Schaden ohne Inventarnummer kann kein RMA-Vorgang angelegt werden.']);
        }
        if ($damage->rmaId !== null && $this->rmas->findById($damage->rmaId) !== null) {
            throw new ValidationException(['rma' => 'Für diesen Schaden gibt es bereits einen RMA-Vorgang.']);
        }

        $now = new DateTimeImmutable();
        $rma = new Rma(
            id: Uuid::v4(),
            inventoryNumberId: $damage->inventoryNumberId,
            kind: RmaKind::tryFrom($command->kind) ?? RmaKind::Extern,
            reason: mb_substr('Schaden: ' . $damage->title, 0, 255),
            serviceProvider: null,
            rmaReference: null,
            sentAt: null,
            returnedAt: null,
            notes: $damage->description,
            workedHours: null,
            createdAt: $now,
            updatedAt: $now,
        );
        $this->rmas->save($rma);

        $damage->rmaId = $rma->id;
        $damage->updatedAt = $now;
        $this->damages->save($damage);

        return $rma->id;
    }
}
