<?php

declare(strict_types=1);

namespace App\Domain\Damage;

use DateTimeImmutable;

/**
 * A damage of a unit or of an event (see migration 192). Amounts are kept as
 * strings with two decimals like other money values in this project.
 */
final class Damage
{
    public function __construct(
        public readonly string $id,
        public ?string $rentalId,
        public ?string $customerId,
        public ?string $articleId,
        public ?string $inventoryNumberId,
        public ?string $issuedItemId,
        public string $title,
        public ?string $description,
        public DamageStatus $status,
        public DamageLiability $liability,
        public bool $isTotalLoss,
        public ?string $estimatedAmount,
        public ?string $finalAmount,
        public bool $blocksUnit,
        public ?string $rmaId,
        public ?string $invoiceId,
        public ?string $reportedByUserId,
        public ?string $reportedByName,
        public readonly DateTimeImmutable $reportedAt,
        public ?string $discardReason,
        public readonly DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
        // Missing accessory at return (migration 209): accessory line (with the
        // description as snapshot), pieces still missing, replacement value per
        // piece and the deadline for a late delivery.
        public ?string $accessoryId = null,
        public ?string $accessoryDescription = null,
        public ?int $accessoryQuantity = null,
        public ?string $accessoryUnitValue = null,
        public ?DateTimeImmutable $accessoryReturnDeadline = null,
    ) {
    }

    /** Damage about missing accessory pieces of a returned unit. */
    public function isAccessoryDamage(): bool
    {
        return $this->accessoryDescription !== null && $this->accessoryQuantity !== null;
    }

    /** Title of an accessory damage, e.g. "Zubehör fehlt: 1× Netzkabel". */
    public static function accessoryTitle(int $quantity, string $description): string
    {
        return 'Zubehör fehlt: ' . $quantity . '× ' . $description;
    }

    /**
     * A late delivery can still be recorded: an open accessory damage that is
     * not billed yet.
     */
    public function acceptsAccessoryReturn(): bool
    {
        return $this->isAccessoryDamage()
            && in_array($this->status, [DamageStatus::Vorlaeufig, DamageStatus::Gemeldet, DamageStatus::Bewertet], true);
    }

    /**
     * Status a provisional damage moves to when it is confirmed: assessed if
     * an amount is known (e.g. from the replacement value), otherwise reported.
     */
    public function confirmationTarget(): DamageStatus
    {
        return $this->billableAmount() !== null ? DamageStatus::Bewertet : DamageStatus::Gemeldet;
    }

    /** Provisional damage whose deadline for the late delivery has passed. */
    public function isReturnOverdue(DateTimeImmutable $today): bool
    {
        return $this->status === DamageStatus::Vorlaeufig
            && $this->accessoryReturnDeadline !== null
            && $this->accessoryReturnDeadline->format('Y-m-d') < $today->format('Y-m-d');
    }

    /** Amount that is billed: the actual cost if known, otherwise the estimate. */
    public function billableAmount(): ?string
    {
        return $this->finalAmount ?? $this->estimatedAmount;
    }

    /**
     * Can be put on a damage invoice: assessed, liable customer, an amount
     * above zero, an event with a customer and not billed yet.
     */
    public function isBillable(): bool
    {
        return $this->status === DamageStatus::Bewertet
            && $this->liability === DamageLiability::Kunde
            && $this->rentalId !== null
            && $this->customerId !== null
            && $this->invoiceId === null
            && (float) ($this->billableAmount() ?? '0') > 0.0;
    }

    /**
     * Whether the damage still blocks its unit for rentals. The block ends
     * when it is released, when the damage is done or discarded, or when the
     * RMA created from it is closed ($rmaClosed).
     */
    public function blocksIssue(bool $rmaClosed): bool
    {
        if (!$this->blocksUnit || $this->inventoryNumberId === null) {
            return false;
        }
        if ($this->status === DamageStatus::Erledigt || $this->status === DamageStatus::Verworfen) {
            return false;
        }

        return !($this->rmaId !== null && $rmaClosed);
    }

    /** Internal damages have no event (and therefore no customer to bill). */
    public function isInternal(): bool
    {
        return $this->rentalId === null;
    }
}
