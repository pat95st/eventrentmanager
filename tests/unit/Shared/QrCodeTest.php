<?php

declare(strict_types=1);

namespace Tests\Unit\Shared;

use App\Shared\QrCode;
use Codeception\Test\Unit;
use InvalidArgumentException;

final class QrCodeTest extends Unit
{
    /**
     * Byte mode capacities of error correction level M (ISO/IEC 18004, table 7).
     *
     * @return array<string, array{int, int}>
     */
    public static function capacities(): array
    {
        return [
            'v1' => [1, 14],
            'v2' => [2, 26],
            'v5' => [5, 84],
            'v7' => [7, 122],
            'v10' => [10, 213],
            'v40' => [40, 2331],
        ];
    }

    /** @dataProvider capacities */
    public function testChoosesSmallestVersionByCapacity(int $version, int $capacity): void
    {
        self::assertSame($version, QrCode::encode(str_repeat('a', $capacity))->version);
        if ($version < 40) {
            self::assertSame($version + 1, QrCode::encode(str_repeat('a', $capacity + 1))->version);
        }
    }

    public function testDrawsFinderPatternsAndTiming(): void
    {
        $qr = QrCode::encode('https://example.org/angebot/' . str_repeat('ab', 32));
        self::assertSame($qr->version * 4 + 17, $qr->size);

        foreach ([[0, 0], [$qr->size - 7, 0], [0, $qr->size - 7]] as [$left, $top]) {
            for ($i = 0; $i < 7; $i++) {
                self::assertTrue($qr->isDark($left + $i, $top));
                self::assertTrue($qr->isDark($left, $top + $i));
                self::assertTrue($qr->isDark($left + 6, $top + $i));
            }
            self::assertFalse($qr->isDark($left + 1, $top + 1));
            self::assertTrue($qr->isDark($left + 3, $top + 3));
        }
        for ($i = 8; $i < $qr->size - 8; $i++) {
            self::assertSame($i % 2 === 0, $qr->isDark($i, 6));
        }
        self::assertTrue($qr->isDark(8, $qr->size - 8));
    }

    public function testRejectsTooLongText(): void
    {
        $this->expectException(InvalidArgumentException::class);
        QrCode::encode(str_repeat('a', 2332));
    }
}
