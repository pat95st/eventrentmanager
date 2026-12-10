<?php

declare(strict_types=1);

namespace App\Domain\Subrental;

use DateTimeImmutable;

/**
 * Subrental ("Fremdanmietung", migration 199): an order at a supplier for
 * material we rent from a third party (not a partner instance) for a
 * period. Positions live in SubrentalItem.
 *
 * $rentalId optionally links ONE event: its calculation shows the costs.
 * Without a link the subrental only adds to the availability. $directBilling
 * = the supplier invoices the organizer of the linked event directly; the
 * costs then do not reduce the margin and no receipt can be linked.
 * $actualCost is the net amount taken from the linked supplier invoice
 * (receipt) and replaces the planned costs in the calculation.
 */
final class Subrental
{
    public function __construct(
        public readonly string $id,
        public readonly string $subrentalNumber,
        public string $supplierId,
        public ?string $rentalId,
        public SubrentalStatus $status,
        public DateTimeImmutable $rentFrom,
        public DateTimeImmutable $rentUntil,
        public DateTimeImmutable $returnDueAt,
        public bool $directBilling,
        public string $extraCosts,
        public ?string $extraCostsNote,
        public ?string $receiptId,
        public ?string $actualCost,
        public ?string $note,
        public ?DateTimeImmutable $orderedAt,
        public ?DateTimeImmutable $returnedAt,
        public readonly DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
        public ?DateTimeImmutable $dueReminderSentAt = null,
        public ?DateTimeImmutable $overdueReminderSentAt = null,
    ) {
    }

    /** Rental days, start and end day included. */
    public function days(): int
    {
        return $this->rentFrom->setTime(0, 0)->diff($this->rentUntil->setTime(0, 0))->days + 1;
    }

    /** Whether the subrental covers the given day (rental period, both ends included). */
    public function coversDay(DateTimeImmutable $day): bool
    {
        $key = $day->format('Y-m-d');

        return $key >= $this->rentFrom->format('Y-m-d') && $key <= $this->rentUntil->format('Y-m-d');
    }

    /** Whether the subrental covers every day from $from to $until. */
    public function coversPeriod(DateTimeImmutable $from, DateTimeImmutable $until): bool
    {
        return $this->rentFrom->format('Y-m-d') <= $from->format('Y-m-d')
            && $this->rentUntil->format('Y-m-d') >= $until->format('Y-m-d');
    }

    public function overlaps(DateTimeImmutable $from, DateTimeImmutable $until): bool
    {
        return $this->rentFrom->format('Y-m-d') <= $until->format('Y-m-d')
            && $this->rentUntil->format('Y-m-d') >= $from->format('Y-m-d');
    }

    /** Header data (supplier, period, costs, ...) can be changed until the subrental is completed or cancelled. */
    public function isEditable(): bool
    {
        return $this->status !== SubrentalStatus::Completed && $this->status !== SubrentalStatus::Cancelled;
    }

    public function isReturnOverdue(DateTimeImmutable $now): bool
    {
        return $this->status->awaitsReturn() && $this->returnDueAt < $now;
    }

    /** Whether the costs are borne by us (not invoiced to the organizer directly). */
    public function costsBorneByUs(): bool
    {
        return !$this->directBilling;
    }
}
