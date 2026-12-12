<?php

declare(strict_types=1);

namespace App\Application\Damage\Command;

use App\Application\Command\CommandHandlerInterface;
use App\Application\Command\CommandInterface;
use App\Domain\Damage\Damage;
use App\Domain\Damage\DamageLiability;
use App\Domain\Damage\DamageRepositoryInterface;
use App\Domain\Damage\DamageStatus;
use App\Domain\Exception\NotFoundException;
use App\Domain\Exception\ValidationException;
use App\Domain\Invoice\InvoiceRepositoryInterface;
use App\Domain\Invoice\InvoiceStatus;
use DateTimeImmutable;

/**
 * Allowed steps:
 *  - gemeldet → bewertet: a liable customer needs an amount;
 *  - bewertet → gemeldet (assess again);
 *  - abgerechnet only via CreateDamageInvoice; back to bewertet only when
 *    the damage invoice was cancelled or deleted (the link is removed);
 *  - bewertet/abgerechnet → erledigt; erledigt → back to the previous step;
 *  - gemeldet/bewertet → verworfen with a reason; verworfen → gemeldet.
 *  - Missing accessories (migration 209): vorläufig → gemeldet/bewertet
 *    (confirm) or verworfen; an accessory damage that is not billed can be
 *    made provisional again (gemeldet/bewertet → vorläufig).
 */
final class ChangeDamageStatusHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly DamageRepositoryInterface $damages,
        private readonly InvoiceRepositoryInterface $invoices,
        private readonly ?\App\Domain\Damage\DamageSettingsRepositoryInterface $settings = null,
    ) {
    }

    public function handle(CommandInterface $command): mixed
    {
        assert($command instanceof ChangeDamageStatus);

        $damage = $this->damages->findById($command->damageId)
            ?? throw new NotFoundException('Schaden wurde nicht gefunden.');
        $target = DamageStatus::tryFrom($command->status)
            ?? throw new ValidationException(['status' => 'Unbekannter Status.']);

        if ($target === $damage->status) {
            return null;
        }

        $error = $this->check($damage, $target, $command->reason);
        if ($error !== null) {
            throw new ValidationException(['status' => $error]);
        }

        if ($target === DamageStatus::Verworfen) {
            $damage->discardReason = mb_substr(trim((string) $command->reason), 0, 500);
        } elseif ($damage->status === DamageStatus::Verworfen) {
            $damage->discardReason = null;
        }
        if ($damage->status === DamageStatus::Abgerechnet && $target === DamageStatus::Bewertet) {
            $damage->invoiceId = null;
        }
        if ($target === DamageStatus::Vorlaeufig && $damage->accessoryReturnDeadline === null) {
            $days = max(0, $this->settings?->get()->accessoryReturnDays ?? 14);
            $damage->accessoryReturnDeadline = (new DateTimeImmutable('today'))->modify('+' . $days . ' days');
        }

        $damage->status = $target;
        $damage->updatedAt = new DateTimeImmutable();
        $this->damages->save($damage);

        return null;
    }

    private function check(Damage $damage, DamageStatus $target, ?string $reason): ?string
    {
        $from = $damage->status;

        return match ($target) {
            DamageStatus::Bewertet => match (true) {
                $from === DamageStatus::Gemeldet || $from === DamageStatus::Vorlaeufig => $damage->liability === DamageLiability::Kunde && $damage->billableAmount() === null
                    ? 'Bitte zuerst einen geschätzten oder tatsächlichen Betrag eintragen.'
                    : null,
                $from === DamageStatus::Abgerechnet => $this->invoiceIsGone($damage)
                    ? null
                    : 'Die Schadensabrechnung ist noch gültig. Erst nach ihrer Stornierung kann der Schaden neu bewertet werden.',
                $from === DamageStatus::Erledigt => $damage->invoiceId === null ? null : 'Der Schaden ist abgerechnet und kann nur auf „Abgerechnet“ zurückgesetzt werden.',
                default => 'Dieser Statuswechsel ist nicht möglich.',
            },
            DamageStatus::Vorlaeufig => $damage->isAccessoryDamage() && $damage->invoiceId === null
                && in_array($from, [DamageStatus::Gemeldet, DamageStatus::Bewertet], true)
                ? null
                : 'Nur nicht abgerechnete Schäden für fehlendes Zubehör können vorläufig sein.',
            DamageStatus::Gemeldet => in_array($from, [DamageStatus::Vorlaeufig, DamageStatus::Bewertet, DamageStatus::Verworfen], true)
                ? null
                : 'Dieser Statuswechsel ist nicht möglich.',
            DamageStatus::Abgerechnet => $from === DamageStatus::Erledigt && $damage->invoiceId !== null
                ? null
                : 'Abgerechnet wird ein Schaden über „Schadensabrechnung erstellen“ an der Veranstaltung.',
            DamageStatus::Erledigt => in_array($from, [DamageStatus::Bewertet, DamageStatus::Abgerechnet], true)
                ? null
                : 'Erst bewertete oder abgerechnete Schäden können erledigt werden.',
            DamageStatus::Verworfen => match (true) {
                !in_array($from, [DamageStatus::Vorlaeufig, DamageStatus::Gemeldet, DamageStatus::Bewertet], true) => 'Abgerechnete oder erledigte Schäden können nicht verworfen werden.',
                trim((string) $reason) === '' => 'Bitte einen Grund angeben, warum der Schaden verworfen wird.',
                default => null,
            },
        };
    }

    private function invoiceIsGone(Damage $damage): bool
    {
        if ($damage->invoiceId === null) {
            return true;
        }
        $invoice = $this->invoices->findById($damage->invoiceId);

        return $invoice === null || $invoice->status === InvoiceStatus::Cancelled;
    }
}
