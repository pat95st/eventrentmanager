<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Inspection;

use App\Domain\Inspection\ExpiredPolicy;
use App\Domain\Inspection\InspectionGate;
use App\Domain\Inspection\InspectionStatus;
use App\Domain\Inspection\UnitInspectionIssue;
use Codeception\Test\Unit;
use DateTimeImmutable;

final class InspectionGateTest extends Unit
{
    private DateTimeImmutable $today;

    protected function _before(): void
    {
        $this->today = new DateTimeImmutable('2026-06-15');
    }

    public function testFailedInspectionBlocksWhenTheTypeSaysSo(): void
    {
        $failed = InspectionFixtures::inspection('2026-06-01', passed: false);

        $this->assertSame(['issue' => UnitInspectionIssue::Failed, 'gate' => InspectionGate::BLOCK], InspectionGate::evaluate(InspectionFixtures::type(), $failed, 12, $this->today));
        $notBlocking = InspectionFixtures::type(onFailBlock: false, onExpired: ExpiredPolicy::Warn);
        $this->assertSame(InspectionGate::WARN, InspectionGate::evaluate($notBlocking, $failed, 12, $this->today)['gate']);
    }

    public function testMissingExpiredAndExpiringDuringTheRentalFollowThePolicy(): void
    {
        $block = InspectionFixtures::type(onExpired: ExpiredPolicy::Block);
        $this->assertSame(['issue' => UnitInspectionIssue::Missing, 'gate' => InspectionGate::BLOCK], InspectionGate::evaluate($block, null, 12, $this->today));

        $expired = InspectionFixtures::inspection('2025-06-01');
        $this->assertSame(UnitInspectionIssue::Expired, InspectionGate::evaluate($block, $expired, 12, $this->today)['issue']);

        // Valid until 2026-06-20, rental ends on 2026-06-22.
        $soon = InspectionFixtures::inspection('2025-06-20');
        $this->assertSame(['issue' => null, 'gate' => InspectionGate::NONE], InspectionGate::evaluate($block, $soon, 12, $this->today, new DateTimeImmutable('2026-06-20')));
        $this->assertSame(UnitInspectionIssue::ExpiresDuring, InspectionGate::evaluate($block, $soon, 12, $this->today, new DateTimeImmutable('2026-06-22'))['issue']);

        $allow = InspectionFixtures::type(onExpired: ExpiredPolicy::Allow);
        $this->assertSame(InspectionGate::NONE, InspectionGate::evaluate($allow, $expired, 12, $this->today)['gate']);
    }

    public function testTypesWithoutIntervalNeverExpire(): void
    {
        $type = InspectionFixtures::type(intervalMonths: null, onExpired: ExpiredPolicy::Block);
        $this->assertSame(InspectionGate::NONE, InspectionGate::evaluate($type, null, null, $this->today)['gate']);
        $this->assertSame(InspectionGate::NONE, InspectionGate::evaluate($type, InspectionFixtures::inspection('2020-01-01', intervalMonths: null), null, $this->today)['gate']);
        $this->assertSame(InspectionStatus::NotRequired, InspectionStatus::compute(null, null, 28, $this->today));
    }

    public function testStatusUsesTheLeadTimeOfTheType(): void
    {
        $inspection = InspectionFixtures::inspection('2025-07-01'); // valid until 2026-07-01
        $this->assertSame(InspectionStatus::DueSoon, InspectionStatus::compute($inspection, 12, 28, $this->today));
        $this->assertSame(InspectionStatus::Valid, InspectionStatus::compute($inspection, 12, 7, $this->today));
        $this->assertSame(InspectionStatus::Missing, InspectionStatus::compute(null, 12, 28, $this->today));
        $this->assertSame(InspectionStatus::Failed, InspectionStatus::compute(InspectionFixtures::inspection('2026-06-01', passed: false), 12, 28, $this->today));
        $this->assertSame(InspectionStatus::Expired, InspectionStatus::compute(InspectionFixtures::inspection('2025-01-01'), 12, 28, $this->today));
    }
}
