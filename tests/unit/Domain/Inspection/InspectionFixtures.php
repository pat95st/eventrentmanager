<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Inspection;

use App\Domain\Article\ProtectionClass;
use App\Domain\Inspection\ExpiredPolicy;
use App\Domain\Inspection\Inspection;
use App\Domain\Inspection\InspectionField;
use App\Domain\Inspection\InspectionFieldType;
use App\Domain\Inspection\InspectionType;
use DateTimeImmutable;

/** Builders for inspection domain tests. */
final class InspectionFixtures
{
    /** @param InspectionField[] $fields */
    public static function type(array $fields = [], ?int $intervalMonths = 12, bool $onFailBlock = true, ExpiredPolicy $onExpired = ExpiredPolicy::Warn): InspectionType
    {
        $now = new DateTimeImmutable('2026-01-01');

        return new InspectionType('type', null, 'Elektroprüfung', null, $intervalMonths, 28, $onFailBlock, false, null, false, false, true, [], $onExpired, true, 0, [], [], $fields, $now, $now);
    }

    /**
     * @param ProtectionClass[] $classes
     * @param array<string, array{min: ?string, max: ?string}> $classLimits
     */
    public static function field(string $id, InspectionFieldType $type, ?string $min = null, ?string $max = null, ?bool $expected = null, bool $required = false, array $classes = [], array $classLimits = [], bool $active = true): InspectionField
    {
        $now = new DateTimeImmutable('2026-01-01');

        return new InspectionField($id, 'type', 'Feld ' . $id, $type, $type === InspectionFieldType::Number ? 'MΩ' : null, $min, $max, $expected, $classes, $classLimits, $required, 10, $active, null, $now, $now);
    }

    public static function inspection(string $inspectedAt, bool $passed = true, ?int $intervalMonths = 12, string $createdAt = '2026-01-01 10:00:00'): Inspection
    {
        return new Inspection('i1', 'unit', 'type', new DateTimeImmutable($inspectedAt), $intervalMonths, $passed, null, null, null, null, null, null, [], new DateTimeImmutable($createdAt), new DateTimeImmutable($createdAt));
    }
}
