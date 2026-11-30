<?php

declare(strict_types=1);

namespace App\Domain\Inspection;

use DateTimeImmutable;

/** An administrator lifted the block of a unit for one inspection type (with reason, logged). */
final class InspectionRelease
{
    public function __construct(
        public readonly string $id,
        public readonly string $inventoryNumberId,
        public readonly string $inspectionTypeId,
        public readonly InspectionReleaseScope $scope,
        public readonly ?string $rentalId,
        public readonly ?DateTimeImmutable $validUntil,
        public readonly string $reason,
        public readonly ?string $releasedByUserId,
        public readonly DateTimeImmutable $releasedAt,
    ) {
    }

    /**
     * @param DateTimeImmutable|null $latestInspectionCreatedAt when the newest inspection of this type was recorded
     */
    public function isActive(?string $rentalId, DateTimeImmutable $today, ?DateTimeImmutable $latestInspectionCreatedAt): bool
    {
        return match ($this->scope) {
            InspectionReleaseScope::Rental => $rentalId !== null && $this->rentalId === $rentalId,
            InspectionReleaseScope::UntilDate => $this->validUntil !== null && $this->validUntil >= $today->setTime(0, 0),
            InspectionReleaseScope::UntilNextInspection => $latestInspectionCreatedAt === null || $latestInspectionCreatedAt <= $this->releasedAt,
        };
    }

    public function describe(): string
    {
        return match ($this->scope) {
            InspectionReleaseScope::Rental => 'für eine Vermietung',
            InspectionReleaseScope::UntilDate => 'bis ' . ($this->validUntil?->format('d.m.Y') ?? '?'),
            InspectionReleaseScope::UntilNextInspection => 'bis zur nächsten Prüfung',
        };
    }
}
