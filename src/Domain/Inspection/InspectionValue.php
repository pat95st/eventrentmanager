<?php

declare(strict_types=1);

namespace App\Domain\Inspection;

/**
 * Recorded value of an inspection with a snapshot of label, unit and the
 * limits that applied when it was recorded (already resolved for the
 * protection class of the article).
 */
final class InspectionValue
{
    public function __construct(
        public readonly string $id,
        public readonly ?string $fieldId,
        public readonly string $label,
        public readonly InspectionFieldType $fieldType,
        public readonly ?string $unit,
        public readonly ?string $minValue,
        public readonly ?string $maxValue,
        public readonly ?bool $expectedBool,
        public readonly ?string $value,
        public readonly int $sortOrder,
    ) {
    }

    /** Message if the value violates its limits / expected answer, otherwise null. */
    public function violation(): ?string
    {
        if ($this->value === null || $this->value === '') {
            return null;
        }
        if ($this->fieldType === InspectionFieldType::Boolean) {
            if ($this->expectedBool === null) {
                return null;
            }
            $actual = $this->value === '1';

            return $actual === $this->expectedBool ? null : sprintf('%s: „%s“ (erwartet „%s“).', $this->label, $actual ? 'Ja' : 'Nein', $this->expectedBool ? 'Ja' : 'Nein');
        }
        if ($this->fieldType !== InspectionFieldType::Number || !is_numeric($this->value)) {
            return null;
        }
        $number = (float) $this->value;
        $unit = $this->unit !== null && $this->unit !== '' ? ' ' . $this->unit : '';
        if ($this->minValue !== null && $number < (float) $this->minValue) {
            return sprintf('%s (%s%s) unterschreitet den Mindestwert von %s%s.', $this->label, InspectionField::formatNumber($this->value), $unit, InspectionField::formatNumber($this->minValue), $unit);
        }
        if ($this->maxValue !== null && $number > (float) $this->maxValue) {
            return sprintf('%s (%s%s) überschreitet den Grenzwert von %s%s.', $this->label, InspectionField::formatNumber($this->value), $unit, InspectionField::formatNumber($this->maxValue), $unit);
        }

        return null;
    }

    public function displayValue(): string
    {
        if ($this->value === null || $this->value === '') {
            return '–';
        }

        return match ($this->fieldType) {
            InspectionFieldType::Boolean => $this->value === '1' ? 'Ja' : 'Nein',
            InspectionFieldType::Number => InspectionField::formatNumber($this->value) . ($this->unit !== null && $this->unit !== '' ? ' ' . $this->unit : ''),
            InspectionFieldType::Text => $this->value,
        };
    }

    public function limitsDescription(): string
    {
        if ($this->fieldType === InspectionFieldType::Boolean) {
            return $this->expectedBool === null ? '' : 'erwartet: ' . ($this->expectedBool ? 'Ja' : 'Nein');
        }

        return $this->fieldType === InspectionFieldType::Number ? InspectionField::describe($this->minValue, $this->maxValue, $this->unit) : '';
    }
}
