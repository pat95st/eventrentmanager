<?php

declare(strict_types=1);

namespace App\Domain\Inspection;

use DateInterval;
use DateTimeImmutable;

/** A recorded inspection of one inventory number. */
final class Inspection
{
    /** @param InspectionValue[] $values */
    public function __construct(
        public readonly string $id,
        public readonly string $inventoryNumberId,
        public readonly string $inspectionTypeId,
        public DateTimeImmutable $inspectedAt,
        public ?int $intervalMonths,
        public bool $passed,
        public ?string $overrideReason,
        public ?string $inspectorUserId,
        public ?string $inspectorName,
        public ?string $providerId,
        public ?string $notes,
        public ?string $createdByUserId,
        public array $values,
        public readonly DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
    ) {
    }

    /** Last day the inspection is valid; null without interval. */
    public function validUntil(): ?DateTimeImmutable
    {
        if ($this->intervalMonths === null) {
            return null;
        }

        return $this->inspectedAt->add(new DateInterval('P' . $this->intervalMonths . 'M'));
    }

    /** @return string[] */
    public function violations(): array
    {
        $messages = [];
        foreach ($this->values as $value) {
            $message = $value->violation();
            if ($message !== null) {
                $messages[] = $message;
            }
        }

        return $messages;
    }

    public function valueForField(string $fieldId): ?InspectionValue
    {
        foreach ($this->values as $value) {
            if ($value->fieldId === $fieldId) {
                return $value;
            }
        }

        return null;
    }
}
