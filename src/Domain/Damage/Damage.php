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
    ) {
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
