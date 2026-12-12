<?php

declare(strict_types=1);

namespace App\Application\Damage;

use App\Domain\Article\ArticleAccessory;
use App\Domain\Article\ArticleAccessoryRepositoryInterface;
use App\Domain\Damage\Damage;
use App\Domain\Damage\DamageLiability;
use App\Domain\Damage\DamageRepositoryInterface;
use App\Domain\Damage\DamageSettingsRepositoryInterface;
use App\Domain\Damage\DamageStatus;
use App\Domain\Deposit\Money;
use App\Domain\Exception\ValidationException;
use App\Domain\Rental\RentalIssuedItem;
use App\Domain\Rma\Rma;
use App\Domain\Rma\RmaKind;
use App\Domain\Rma\RmaRepositoryInterface;
use App\Domain\Rma\RmaStatus;
use App\Shared\AmountInput;
use App\Shared\Uuid;
use DateTimeImmutable;

/**
 * Missing accessories at return (migration 209).
 *
 * The return checklist records per unit how many pieces of each accessory
 * line came back. Every line with missing pieces becomes a damage with the
 * replacement value (missing pieces x value per piece). A damage can be
 * provisional when the customer may still bring the pieces: it is open but
 * not billable, with a deadline for the late delivery. A late delivery
 * reduces the missing quantity; a complete one discards the damage, which
 * also lifts its block, and closes an RMA of the unit that was not sent yet.
 *
 * Used by ReturnRentalItemHandler, RecordAccessoryReturnHandler and
 * UndoReturnRentalItemHandler (handlers never call other handlers).
 */
final class AccessoryDamages
{
    public const LATE_DELIVERY_REASON = 'Zubehör nachgeliefert';

    public function __construct(
        private readonly ArticleAccessoryRepositoryInterface $accessories,
        private readonly DamageRepositoryInterface $damages,
        private readonly RmaRepositoryInterface $rmas,
        private readonly ?DamageSettingsRepositoryInterface $settings = null,
    ) {
    }

    /**
     * Validates the returned quantities before anything is saved.
     *
     * @param array<string, array{returned?: mixed, unit_value?: mixed}> $input accessory id => returned pieces and optional value per piece
     * @return list<array{accessory: ArticleAccessory, missing: int, unitValue: ?string}> lines with missing pieces
     * @throws ValidationException
     */
    public function prepare(RentalIssuedItem $issuedItem, array $input): array
    {
        if ($input === []) {
            return [];
        }

        $lines = [];
        $errors = [];
        foreach ($this->accessories->findByArticle($issuedItem->articleId) as $accessory) {
            if (!isset($input[$accessory->id])) {
                continue; // not recorded = complete
            }
            $row = $input[$accessory->id];
            $returnedRaw = trim((string) ($row['returned'] ?? ''));
            $returned = $returnedRaw === '' ? $accessory->quantity : filter_var($returnedRaw, FILTER_VALIDATE_INT);
            if ($returned === false || $returned < 0 || $returned > $accessory->quantity) {
                $errors['accessory_' . $accessory->id] = "Zubehör „{$accessory->description}“: bitte eine Anzahl zwischen 0 und {$accessory->quantity} angeben.";
                continue;
            }
            $missing = $accessory->quantity - $returned;
            if ($missing === 0) {
                continue;
            }

            $unitValue = $accessory->replacementValue;
            $override = trim((string) ($row['unit_value'] ?? ''));
            if ($override !== '') {
                try {
                    $unitValue = AmountInput::normalize($override, 9999999.99);
                } catch (\InvalidArgumentException) {
                    $errors['accessory_value_' . $accessory->id] = "Zubehör „{$accessory->description}“: bitte einen gültigen Ersatzwert angeben, z. B. 12,50.";
                    continue;
                }
            }
            $lines[] = ['accessory' => $accessory, 'missing' => $missing, 'unitValue' => $unitValue];
        }

        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        return $lines;
    }

    /**
     * Creates one damage per line with missing pieces.
     *
     * @param list<array{accessory: ArticleAccessory, missing: int, unitValue: ?string}> $lines from prepare()
     * @param string|null $rmaKind 'extern' | 'eigenreparatur' | null = no RMA; one RMA of the unit for all lines
     * @return list<string> ids of the created damages
     */
    public function report(
        RentalIssuedItem $issuedItem,
        array $lines,
        ?string $customerId,
        string $eventName,
        bool $provisional,
        bool $blockUnit,
        ?string $rmaKind,
        ?string $reportedByUserId,
        ?string $reportedByName,
        ?DateTimeImmutable $now = null,
    ): array {
        if ($lines === []) {
            return [];
        }
        $now ??= new DateTimeImmutable();

        $rmaId = null;
        if ($rmaKind !== null && $rmaKind !== '') {
            $summary = implode(', ', array_map(static fn (array $l) => $l['missing'] . '× ' . $l['accessory']->description, $lines));
            $rma = new Rma(
                id: Uuid::v4(),
                inventoryNumberId: $issuedItem->inventoryNumberId,
                kind: RmaKind::tryFrom($rmaKind) ?? RmaKind::Eigenreparatur,
                reason: "Zubehör fehlt nach Rückgabe aus Vermietung \"{$eventName}\": {$summary}.",
                serviceProvider: null,
                rmaReference: null,
                sentAt: null,
                returnedAt: null,
                notes: null,
                workedHours: null,
                createdAt: $now,
                updatedAt: $now,
            );
            $this->rmas->save($rma);
            $rmaId = $rma->id;
        }

        $deadline = $provisional ? $now->setTime(0, 0)->modify('+' . $this->returnDays() . ' days') : null;
        $ids = [];
        foreach ($lines as $line) {
            $accessory = $line['accessory'];
            $amount = self::amount($line['missing'], $line['unitValue']);
            $damage = new Damage(
                id: Uuid::v4(),
                rentalId: $issuedItem->rentalId,
                customerId: $customerId,
                articleId: $issuedItem->articleId,
                inventoryNumberId: $issuedItem->inventoryNumberId,
                issuedItemId: $issuedItem->id,
                title: Damage::accessoryTitle($line['missing'], $accessory->description),
                description: null,
                status: $provisional ? DamageStatus::Vorlaeufig : ($amount !== null ? DamageStatus::Bewertet : DamageStatus::Gemeldet),
                liability: DamageLiability::Kunde,
                isTotalLoss: false,
                estimatedAmount: $amount,
                finalAmount: null,
                blocksUnit: $blockUnit,
                rmaId: $rmaId,
                invoiceId: null,
                reportedByUserId: $reportedByUserId,
                reportedByName: $reportedByName,
                reportedAt: $now,
                discardReason: null,
                createdAt: $now,
                updatedAt: $now,
                accessoryId: $accessory->id,
                accessoryDescription: $accessory->description,
                accessoryQuantity: $line['missing'],
                accessoryUnitValue: $line['unitValue'],
                accessoryReturnDeadline: $deadline,
            );
            $this->damages->save($damage);
            $ids[] = $damage->id;
        }

        return $ids;
    }

    /**
     * Records a late delivery of $quantity pieces.
     *
     * @return list<string> notices for the user
     * @throws ValidationException
     */
    public function recordReturn(Damage $damage, int $quantity, ?string $byName, ?DateTimeImmutable $now = null): array
    {
        if (!$damage->acceptsAccessoryReturn()) {
            throw new ValidationException(['quantity' => 'Für diesen Schaden kann keine Nachlieferung mehr erfasst werden.']);
        }
        $missing = (int) $damage->accessoryQuantity;
        if ($quantity < 1 || $quantity > $missing) {
            throw new ValidationException(['quantity' => "Bitte eine Anzahl zwischen 1 und {$missing} angeben."]);
        }
        $now ??= new DateTimeImmutable();

        $remaining = $missing - $quantity;
        $note = $now->format('d.m.Y') . ': ' . $quantity . '× ' . $damage->accessoryDescription . ' nachgeliefert'
            . ($byName !== null && $byName !== '' ? ' (erfasst von ' . $byName . ')' : '') . '.';
        $damage->description = trim(($damage->description ?? '') . "\n" . $note);
        $damage->updatedAt = $now;

        $notices = [];
        if ($remaining > 0) {
            $damage->accessoryQuantity = $remaining;
            $damage->title = Damage::accessoryTitle($remaining, (string) $damage->accessoryDescription);
            if ($damage->accessoryUnitValue !== null) {
                $damage->estimatedAmount = self::amount($remaining, $damage->accessoryUnitValue);
            }
            if ($damage->finalAmount !== null) {
                $notices[] = 'Der tatsächliche Betrag des Schadens wurde nicht angepasst, bitte prüfen.';
            }
            $this->damages->save($damage);

            return $notices;
        }

        $damage->status = DamageStatus::Verworfen;
        $damage->discardReason = self::LATE_DELIVERY_REASON;
        $this->damages->save($damage);

        return $this->closeRmaIfResolved($damage, $now);
    }

    /**
     * Undo of a return: removes the accessory damages of the unit that were
     * not processed further (provisional or reported, not billed), and their
     * RMA while it is still open and not used by another damage.
     */
    public function removeForUndoneReturn(string $issuedItemId): void
    {
        $rmaIds = [];
        foreach ($this->damages->findByIssuedItem($issuedItemId) as $damage) {
            if (!$damage->isAccessoryDamage() || $damage->invoiceId !== null
                || !in_array($damage->status, [DamageStatus::Vorlaeufig, DamageStatus::Gemeldet], true)) {
                continue;
            }
            if ($damage->rmaId !== null) {
                $rmaIds[$damage->rmaId] = $damage->inventoryNumberId;
            }
            $this->damages->delete($damage->id);
        }

        foreach ($rmaIds as $rmaId => $inventoryNumberId) {
            $rma = $this->rmas->findById($rmaId);
            if ($rma === null || $rma->status() !== RmaStatus::Offen) {
                continue;
            }
            if ($inventoryNumberId !== null && $this->rmaStillUsed($rmaId, $inventoryNumberId)) {
                continue;
            }
            $this->rmas->delete($rmaId);
        }
    }

    public static function amount(int $quantity, ?string $unitValue): ?string
    {
        $cents = Money::toCents($unitValue);

        return $cents === null ? null : Money::fromCents($cents * $quantity);
    }

    /** Default deadline for a late delivery as date, from the damage settings. */
    public function defaultDeadline(DateTimeImmutable $from): DateTimeImmutable
    {
        return $from->setTime(0, 0)->modify('+' . $this->returnDays() . ' days');
    }

    private function returnDays(): int
    {
        return max(0, $this->settings?->get()->accessoryReturnDays ?? 14);
    }

    /** @return list<string> */
    private function closeRmaIfResolved(Damage $damage, DateTimeImmutable $now): array
    {
        if ($damage->rmaId === null || $damage->inventoryNumberId === null) {
            return [];
        }
        $rma = $this->rmas->findById($damage->rmaId);
        if ($rma === null || $rma->status() === RmaStatus::Abgeschlossen) {
            return [];
        }
        if ($this->rmaStillUsed($rma->id, $damage->inventoryNumberId)) {
            return [];
        }
        if ($rma->status() === RmaStatus::Unterwegs) {
            return ['Der RMA-Vorgang zu diesem Exemplar ist bereits unterwegs und wurde nicht automatisch abgeschlossen, bitte prüfen.'];
        }

        $rma->returnedAt = $now;
        $rma->notes = trim(($rma->notes ?? '') . "\n" . 'Automatisch abgeschlossen: fehlendes Zubehör wurde nachgeliefert.');
        $rma->updatedAt = $now;
        $this->rmas->save($rma);

        return ['Der RMA-Vorgang zu diesem Exemplar wurde abgeschlossen.'];
    }

    /** Another open damage of the unit still refers to the RMA. */
    private function rmaStillUsed(string $rmaId, string $inventoryNumberId): bool
    {
        foreach ($this->damages->findByInventoryNumber($inventoryNumberId) as $other) {
            if ($other->rmaId === $rmaId && $other->status->isOpen()) {
                return true;
            }
        }

        return false;
    }
}
