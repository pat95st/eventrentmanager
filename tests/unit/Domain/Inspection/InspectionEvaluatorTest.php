<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Inspection;

use App\Domain\Article\ProtectionClass;
use App\Domain\Inspection\InspectionEvaluator;
use App\Domain\Inspection\InspectionFieldType;
use Codeception\Test\Unit;

final class InspectionEvaluatorTest extends Unit
{
    public function testLimitsArePerProtectionClassAndSnapshotted(): void
    {
        $type = InspectionFixtures::type([
            InspectionFixtures::field('iso', InspectionFieldType::Number, classLimits: ['I' => ['min' => '1', 'max' => null], 'II' => ['min' => '2', 'max' => null]]),
        ]);

        $classTwo = InspectionEvaluator::evaluate($type, ProtectionClass::II, ['iso' => '1,5']);
        $this->assertSame([], $classTwo->errors);
        $this->assertSame('1.5', $classTwo->values[0]->value);
        $this->assertSame('2', $classTwo->values[0]->minValue);
        $this->assertCount(1, $classTwo->violations);
        $this->assertStringContainsString('unterschreitet den Mindestwert von 2 MΩ', $classTwo->violations[0]);

        $classOne = InspectionEvaluator::evaluate($type, ProtectionClass::I, ['iso' => '1,5']);
        $this->assertSame([], $classOne->violations);
    }

    public function testFieldsRestrictedToAProtectionClassAreSkippedForOthers(): void
    {
        $type = InspectionFixtures::type([
            InspectionFixtures::field('pe', InspectionFieldType::Number, max: '1', required: true, classes: [ProtectionClass::I]),
        ]);

        $this->assertSame([], InspectionEvaluator::evaluate($type, ProtectionClass::II, [])->values);
        $this->assertArrayHasKey('field_pe', InspectionEvaluator::evaluate($type, ProtectionClass::I, [])->errors);
        // Unknown protection class: the field is still asked.
        $this->assertArrayHasKey('field_pe', InspectionEvaluator::evaluate($type, null, [])->errors);
    }

    public function testBooleanAgainstExpectedAnswerAndInvalidInput(): void
    {
        $type = InspectionFixtures::type([
            InspectionFixtures::field('visual', InspectionFieldType::Boolean, expected: true, required: true),
            InspectionFixtures::field('number', InspectionFieldType::Number),
            InspectionFixtures::field('plate', InspectionFieldType::Text),
            InspectionFixtures::field('old', InspectionFieldType::Text, required: true, active: false),
        ]);

        $result = InspectionEvaluator::evaluate($type, null, ['visual' => '0', 'number' => 'abc', 'plate' => '  TÜV-123  ']);
        $this->assertSame(['field_number'], array_keys($result->errors));
        $this->assertCount(1, $result->violations);
        $this->assertSame('TÜV-123', $result->values[1]->value);

        $this->assertArrayHasKey('field_visual', InspectionEvaluator::evaluate($type, null, ['visual' => 'vielleicht'])->errors);
        $this->assertSame([], InspectionEvaluator::evaluate($type, null, ['visual' => '1'])->violations);
    }
}
