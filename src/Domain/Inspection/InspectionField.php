<?php

declare(strict_types=1);

namespace App\Domain\Inspection;

use App\Domain\Article\ProtectionClass;
use DateTimeImmutable;

/**
 * A value to record for an inspection type, e.g. "Isolationswiderstand" in MΩ
 * with a minimum per protection class, or "Sichtprüfung i. O." (yes/no).
 * Numbers are kept as strings (DECIMAL columns, no rounding errors).
 */
final class InspectionField
{
    /**
     * @param ProtectionClass[] $protectionClasses only asked for these classes; empty = always
     * @param array<string, array{min: ?string, max: ?string}> $classLimits limits per protection class (key = class value), override min/max
     */
    public function __construct(
        public readonly string $id,
        public readonly string $inspectionTypeId,
        public string $label,
        public InspectionFieldType $fieldType,
        public ?string $unit,
        public ?string $minValue,
        public ?string $maxValue,
        public ?bool $expectedBool,
        public array $protectionClasses,
        public array $classLimits,
        public bool $isRequired,
        public int $sortOrder,
        public bool $isActive,
        public ?string $legacyKey,
        public readonly DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
    ) {
    }

    /**
     * Whether the field is asked for a unit of the given protection class.
     * Unknown class (null): fields restricted to classes are still shown, so
     * nothing gets lost when the article has no protection class.
     */
    public function appliesTo(?ProtectionClass $class): bool
    {
        if ($this->protectionClasses === [] || $class === null) {
            return true;
        }

        return in_array($class, $this->protectionClasses, true);
    }

    /** @return array{min: ?string, max: ?string} effective limits for the class */
    public function limitsFor(?ProtectionClass $class): array
    {
        if ($class !== null && isset($this->classLimits[$class->value])) {
            $limits = $this->classLimits[$class->value];

            return ['min' => $limits['min'] ?? null, 'max' => $limits['max'] ?? null];
        }

        return ['min' => $this->minValue, 'max' => $this->maxValue];
    }

    public function hasClassDependentLimits(): bool
    {
        return $this->classLimits !== [] || $this->protectionClasses !== [];
    }

    /** Human readable limits, e.g. "≥ 1 MΩ" or "SK I: ≥ 1 · SK II: ≥ 2". */
    public function limitsDescription(): string
    {
        if ($this->fieldType === InspectionFieldType::Boolean) {
            return $this->expectedBool === null ? '' : 'erwartet: ' . ($this->expectedBool ? 'Ja' : 'Nein');
        }
        if ($this->fieldType !== InspectionFieldType::Number) {
            return '';
        }
        $parts = [];
        $base = self::describe($this->minValue, $this->maxValue, $this->unit);
        if ($base !== '') {
            $parts[] = $base;
        }
        foreach ($this->classLimits as $class => $limits) {
            $text = self::describe($limits['min'] ?? null, $limits['max'] ?? null, $this->unit);
            if ($text !== '') {
                $parts[] = 'SK ' . $class . ': ' . $text;
            }
        }

        return implode(' · ', $parts);
    }

    public static function describe(?string $min, ?string $max, ?string $unit): string
    {
        $unitSuffix = $unit !== null && $unit !== '' ? ' ' . $unit : '';
        $parts = [];
        if ($min !== null) {
            $parts[] = '≥ ' . self::formatNumber($min) . $unitSuffix;
        }
        if ($max !== null) {
            $parts[] = '≤ ' . self::formatNumber($max) . $unitSuffix;
        }

        return implode(', ', $parts);
    }

    public static function formatNumber(string $value): string
    {
        if (!is_numeric($value)) {
            return $value;
        }
        $formatted = number_format((float) $value, 4, ',', '.');

        return rtrim(rtrim($formatted, '0'), ',');
    }
}
