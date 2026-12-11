<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Depreciation;

use App\Application\Depreciation\DepreciationQueryHandler;
use App\Application\Depreciation\GetDepreciationReport;
use App\Domain\Category\CategoryRepositoryInterface;
use App\Domain\Depreciation\DepreciationAsset;
use App\Domain\Depreciation\DepreciationRepositoryInterface;
use App\Domain\Depreciation\DepreciationSettings;
use App\Domain\InventoryNumber\RetirementType;
use Codeception\Test\Unit;
use DateTimeImmutable;

/** Migration 201: every retirement (e.g. written off as lost) is a disposal in the depreciation, not only sales. */
final class DepreciationDisposalTest extends Unit
{
    public function testDisposalDateIsTheEarlierOfSaleAndRetirement(): void
    {
        self::assertNull($this->asset()->disposalDate());
        self::assertSame('2026-05-10', $this->asset(retiredAt: '2026-05-10')->disposalDate()?->format('Y-m-d'));
        self::assertSame('2026-03-01', $this->asset(soldAt: '2026-03-01', retiredAt: '2026-05-10')->disposalDate()?->format('Y-m-d'));
        self::assertSame('Verkauf', $this->asset(soldAt: '2026-03-01')->disposalLabel());
        self::assertSame('Ausgemustert: Verloren', $this->asset(retiredAt: '2026-05-10', type: RetirementType::Verloren)->disposalLabel());
        self::assertSame('Ausgemustert: Sonstiges', $this->asset(retiredAt: '2026-05-10')->disposalLabel());
    }

    public function testLostUnitStopsDepreciatingAndRemainingBookValueIsDisposed(): void
    {
        $repository = $this->createMock(DepreciationRepositoryInterface::class);
        $repository->method('getSettings')->willReturn(DepreciationSettings::defaults());
        $repository->method('categoryUsefulLives')->willReturn([]);
        $repository->method('findAssets')->willReturn([
            $this->asset(retiredAt: '2026-07-15', type: RetirementType::Verloren),
            $this->asset(id: 'kept'),
        ]);
        $categories = $this->createMock(CategoryRepositoryInterface::class);
        $categories->method('findAll')->willReturn([]);

        $report = (new DepreciationQueryHandler($repository, $categories))->handle(new GetDepreciationReport(2026));
        $byId = [];
        foreach ($report->rows as $row) {
            $byId[$row->asset->inventoryNumberId] = $row->schedule;
        }

        self::assertGreaterThan(0, $byId['lost']->disposalIn(2026));
        self::assertSame(0.0, $byId['lost']->bookValueAtEndOf(2026));
        self::assertLessThan($byId['kept']->amountIn(2026), $byId['lost']->amountIn(2026), 'depreciation ends with the retirement');
        self::assertSame(0.0, $byId['kept']->disposalIn(2026));

        $next = (new DepreciationQueryHandler($repository, $categories))->handle(new GetDepreciationReport(2027));
        self::assertNotContains('lost', array_map(static fn ($row) => $row->asset->inventoryNumberId, $next->rows));
    }

    private function asset(string $id = 'lost', ?string $soldAt = null, ?string $retiredAt = null, ?RetirementType $type = null): DepreciationAsset
    {
        return new DepreciationAsset(
            $id,
            'MIK-' . $id,
            'a1',
            'Funkmikrofon',
            null,
            null,
            null,
            '2400.00',
            new DateTimeImmutable('2025-01-10'),
            $soldAt !== null ? new DateTimeImmutable($soldAt) : null,
            $retiredAt !== null ? new DateTimeImmutable($retiredAt) : null,
            $type,
        );
    }
}
