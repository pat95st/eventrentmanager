<?php

declare(strict_types=1);

namespace App\Domain\Inspection;

use App\Domain\Rma\RmaKind;
use DateTimeImmutable;

/**
 * Configurable kind of inspection (Settings › Prüfungen), e.g.
 * "Elektroprüfung" or "TÜV-Prüfung Traversenlift": values to record, default
 * interval, regulations, required inspection rights and what happens when an
 * inspection fails or is expired.
 */
final class InspectionType
{
    /** Shipped electrical inspection (deprecated /electrical-inspections API, power distributors). */
    public const SYSTEM_ELECTRICAL = 'electrical';

    /**
     * @param string[] $notifyEmails additional recipients on failure
     * @param string[] $regulationIds
     * @param string[] $rightIds a user needs one of them to record this type
     * @param InspectionField[] $fields
     */
    public function __construct(
        public readonly string $id,
        public ?string $systemKey,
        public string $name,
        public ?string $description,
        public ?int $intervalMonths,
        public int $dueSoonDays,
        public bool $onFailBlock,
        public bool $onFailCreateRma,
        public ?RmaKind $onFailRmaKind,
        public bool $onFailNotify,
        public bool $notifyRightsHolders,
        public bool $notifyAdmins,
        public array $notifyEmails,
        public ExpiredPolicy $onExpired,
        public bool $isActive,
        public int $sortOrder,
        public array $regulationIds,
        public array $rightIds,
        public array $fields,
        public readonly DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
    ) {
    }

    /** @return InspectionField[] active fields in display order */
    public function activeFields(): array
    {
        return array_values(array_filter($this->fields, static fn (InspectionField $f) => $f->isActive));
    }

    public function hasClassDependentFields(): bool
    {
        foreach ($this->activeFields() as $field) {
            if ($field->hasClassDependentLimits()) {
                return true;
            }
        }

        return false;
    }

    public function intervalLabel(?int $months = null): string
    {
        $months ??= $this->intervalMonths;

        return self::formatInterval($months);
    }

    public static function formatInterval(?int $months): string
    {
        if ($months === null) {
            return 'ohne festes Intervall';
        }
        if ($months % 12 === 0) {
            $years = intdiv($months, 12);

            return $years . ' ' . ($years === 1 ? 'Jahr' : 'Jahre');
        }

        return $months . ' ' . ($months === 1 ? 'Monat' : 'Monate');
    }
}
