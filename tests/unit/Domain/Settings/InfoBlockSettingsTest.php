<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Settings;

use App\Domain\Settings\PdfLayout\InfoBlockSettings;
use App\Domain\Settings\PdfLayout\PdfDocumentType;
use Codeception\Test\Unit;

final class InfoBlockSettingsTest extends Unit
{
    public function testResolveDropsLinesWithoutData(): void
    {
        $lines = InfoBlockSettings::resolve(
            ['Nr.: {nummer}', 'Referenz: {referenz}', 'Fest: ohne Platzhalter', 'Unbekannt: {foo}', '{beginn} bis {ende}'],
            ['nummer' => 'RE-1', 'referenz' => '  ', 'beginn' => '01.12.2026', 'ende' => null],
            InfoBlockSettings::placeholdersFor(PdfDocumentType::Invoice),
        );

        self::assertSame(['Nr.: RE-1', 'Fest: ohne Platzhalter', 'Unbekannt: {foo}', '01.12.2026 bis'], $lines);
    }

    public function testSplitLabelKeepsTimes(): void
    {
        self::assertSame(['Beginn:', '10:00 Uhr'], InfoBlockSettings::splitLabel('Beginn: 10:00 Uhr'));
        self::assertSame([null, 'Ab 10:00 Uhr'], InfoBlockSettings::splitLabel('Ab 10:00 Uhr'));
    }

    public function testDefaultLinesOnlyUseKnownPlaceholders(): void
    {
        foreach (PdfDocumentType::cases() as $type) {
            preg_match_all('/\{([a-z_]+)\}/', implode("\n", InfoBlockSettings::defaultLinesFor($type)), $m);
            self::assertSame([], array_diff($m[1], array_keys(InfoBlockSettings::placeholdersFor($type))), $type->value);
        }
    }
}
