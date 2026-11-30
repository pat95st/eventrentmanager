<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Inspection;

use App\Application\Inspection\InspectionAccess;
use App\Domain\Inspection\InspectionRelease;
use App\Domain\Inspection\InspectionReleaseScope;
use App\Domain\Inspection\InspectionSettings;
use Codeception\Test\Unit;
use DateTimeImmutable;

final class InspectionReleaseTest extends Unit
{
    public function testScopesOfARelease(): void
    {
        $today = new DateTimeImmutable('2026-06-15');
        $releasedAt = new DateTimeImmutable('2026-06-10 12:00');

        $rental = new InspectionRelease('r', 'unit', 'type', InspectionReleaseScope::Rental, 'rental-1', null, 'Grund', null, $releasedAt);
        $this->assertTrue($rental->isActive('rental-1', $today, null));
        $this->assertFalse($rental->isActive('rental-2', $today, null));
        $this->assertFalse($rental->isActive(null, $today, null));

        $untilDate = new InspectionRelease('r', 'unit', 'type', InspectionReleaseScope::UntilDate, null, new DateTimeImmutable('2026-06-15'), 'Grund', null, $releasedAt);
        $this->assertTrue($untilDate->isActive(null, $today, null));
        $this->assertFalse($untilDate->isActive(null, $today->modify('+1 day'), null));

        $untilNext = new InspectionRelease('r', 'unit', 'type', InspectionReleaseScope::UntilNextInspection, null, null, 'Grund', null, $releasedAt);
        $this->assertTrue($untilNext->isActive(null, $today, new DateTimeImmutable('2026-06-01')));
        $this->assertFalse($untilNext->isActive(null, $today, new DateTimeImmutable('2026-06-12')));
    }

    public function testInspectionRightsCanExpire(): void
    {
        $today = new DateTimeImmutable('2026-06-15');
        $rights = ['efk' => new DateTimeImmutable('2026-06-14'), 'lift' => null];

        $this->assertFalse(InspectionAccess::holdsAnyRight($rights, ['efk'], $today));
        $this->assertTrue(InspectionAccess::holdsAnyRight($rights, ['efk', 'lift'], $today));
        $this->assertTrue(InspectionAccess::holdsAnyRight(['efk' => new DateTimeImmutable('2026-06-15')], ['efk'], $today));
        $this->assertFalse(InspectionAccess::holdsAnyRight([], ['efk'], $today));
    }

    public function testDigestIsDueOnceOnTheConfiguredWeekday(): void
    {
        $monday = new DateTimeImmutable('2026-06-15');
        $settings = new InspectionSettings(true, 1, ['u1'], [], null);
        $this->assertTrue($settings->digestDue($monday));
        $this->assertFalse($settings->digestDue($monday->modify('+1 day')));
        $this->assertFalse((new InspectionSettings(true, 1, ['u1'], [], $monday))->digestDue($monday));
        $this->assertFalse((new InspectionSettings(false, 1, ['u1'], [], null))->digestDue($monday));
    }
}
