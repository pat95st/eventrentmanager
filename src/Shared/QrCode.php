<?php

declare(strict_types=1);

namespace App\Shared;

use InvalidArgumentException;

/**
 * Minimal QR code encoder (ISO/IEC 18004) for server-side rendering, e.g. the
 * online acceptance QR code in offer PDFs. Byte mode, error correction level
 * M, versions 1–40, mask chosen by the standard penalty rules. The browser
 * pages keep using the vendored JavaScript generator (public/assets/vendor/qrcode).
 *
 * Structure follows Project Nayuki's reference implementation (MIT).
 */
final class QrCode
{
    /** Error correction codewords per block, level M, index = version. */
    private const ECC_PER_BLOCK = [
        -1, 10, 16, 26, 18, 24, 16, 18, 22, 22, 26, 30, 22, 22, 24, 24, 28, 28, 26, 26, 26,
        26, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28,
    ];

    /** Number of error correction blocks, level M, index = version. */
    private const NUM_BLOCKS = [
        -1, 1, 1, 1, 2, 2, 4, 4, 4, 5, 5, 5, 8, 9, 9, 10, 10, 11, 13, 14, 16,
        17, 17, 18, 20, 21, 23, 25, 26, 28, 29, 31, 33, 35, 37, 38, 40, 43, 45, 47, 49,
    ];

    /** Format bits of error correction level M. */
    private const ECL_FORMAT_BITS = 0;

    public readonly int $size;

    /** @var array<int, array<int, bool>> [y][x], true = dark */
    private array $modules = [];

    /** @var array<int, array<int, bool>> [y][x], true = function pattern */
    private array $isFunction = [];

    private function __construct(public readonly int $version)
    {
        $this->size = $version * 4 + 17;
        $row = array_fill(0, $this->size, false);
        $this->modules = array_fill(0, $this->size, $row);
        $this->isFunction = array_fill(0, $this->size, $row);
    }

    /** Encodes $text (UTF-8 bytes) with the smallest version that fits. */
    public static function encode(string $text): self
    {
        $length = strlen($text);
        for ($version = 1; $version <= 40; $version++) {
            $countBits = $version <= 9 ? 8 : 16;
            $capacityBits = self::numDataCodewords($version) * 8;
            if (4 + $countBits + 8 * $length <= $capacityBits) {
                $qr = new self($version);
                $qr->build($text, $countBits, $capacityBits);

                return $qr;
            }
        }

        throw new InvalidArgumentException('Text is too long for a QR code.');
    }

    public function isDark(int $x, int $y): bool
    {
        return $this->modules[$y][$x];
    }

    private function build(string $text, int $countBits, int $capacityBits): void
    {
        $bits = [];
        self::appendBits($bits, 0b0100, 4);
        self::appendBits($bits, strlen($text), $countBits);
        foreach (str_split($text) as $char) {
            if ($char !== '') {
                self::appendBits($bits, ord($char), 8);
            }
        }
        self::appendBits($bits, 0, min(4, $capacityBits - count($bits)));
        self::appendBits($bits, 0, (8 - count($bits) % 8) % 8);
        for ($pad = 0xEC; count($bits) < $capacityBits; $pad ^= 0xEC ^ 0x11) {
            self::appendBits($bits, $pad, 8);
        }

        $data = array_fill(0, intdiv(count($bits), 8), 0);
        foreach ($bits as $i => $bit) {
            $data[$i >> 3] |= $bit << (7 - ($i & 7));
        }

        $this->drawFunctionPatterns();
        $this->drawCodewords($this->addEccAndInterleave($data));

        $bestMask = 0;
        $minPenalty = PHP_INT_MAX;
        for ($mask = 0; $mask < 8; $mask++) {
            $this->applyMask($mask);
            $this->drawFormatBits($mask);
            $penalty = $this->penaltyScore();
            if ($penalty < $minPenalty) {
                $bestMask = $mask;
                $minPenalty = $penalty;
            }
            $this->applyMask($mask); // XOR again = undo
        }
        $this->applyMask($bestMask);
        $this->drawFormatBits($bestMask);
    }

    /** @param list<int> $bits */
    private static function appendBits(array &$bits, int $value, int $length): void
    {
        for ($i = $length - 1; $i >= 0; $i--) {
            $bits[] = ($value >> $i) & 1;
        }
    }

    private static function numRawDataModules(int $version): int
    {
        $result = (16 * $version + 128) * $version + 64;
        if ($version >= 2) {
            $numAlign = intdiv($version, 7) + 2;
            $result -= (25 * $numAlign - 10) * $numAlign - 55;
            if ($version >= 7) {
                $result -= 36;
            }
        }

        return $result;
    }

    private static function numDataCodewords(int $version): int
    {
        return intdiv(self::numRawDataModules($version), 8) - self::ECC_PER_BLOCK[$version] * self::NUM_BLOCKS[$version];
    }

    /**
     * @param list<int> $data
     * @return list<int>
     */
    private function addEccAndInterleave(array $data): array
    {
        $numBlocks = self::NUM_BLOCKS[$this->version];
        $eccLength = self::ECC_PER_BLOCK[$this->version];
        $rawCodewords = intdiv(self::numRawDataModules($this->version), 8);
        $numShortBlocks = $numBlocks - $rawCodewords % $numBlocks;
        $shortBlockLength = intdiv($rawCodewords, $numBlocks);

        $divisor = self::reedSolomonDivisor($eccLength);
        $blocks = [];
        $offset = 0;
        for ($i = 0; $i < $numBlocks; $i++) {
            $length = $shortBlockLength - $eccLength + ($i < $numShortBlocks ? 0 : 1);
            $block = array_slice($data, $offset, $length);
            $offset += $length;
            $ecc = self::reedSolomonRemainder($block, $divisor);
            if ($i < $numShortBlocks) {
                $block[] = 0;
            }
            $blocks[] = array_merge($block, $ecc);
        }

        $result = [];
        $blockLength = count($blocks[0]);
        for ($i = 0; $i < $blockLength; $i++) {
            foreach ($blocks as $j => $block) {
                if ($i !== $shortBlockLength - $eccLength || $j >= $numShortBlocks) {
                    $result[] = $block[$i];
                }
            }
        }

        return $result;
    }

    /** @return list<int> */
    private static function reedSolomonDivisor(int $degree): array
    {
        $result = array_fill(0, $degree, 0);
        $result[$degree - 1] = 1;
        $root = 1;
        for ($i = 0; $i < $degree; $i++) {
            for ($j = 0; $j < $degree; $j++) {
                $result[$j] = self::gfMultiply($result[$j], $root);
                if ($j + 1 < $degree) {
                    $result[$j] ^= $result[$j + 1];
                }
            }
            $root = self::gfMultiply($root, 0x02);
        }

        return $result;
    }

    /**
     * @param list<int> $data
     * @param list<int> $divisor
     * @return list<int>
     */
    private static function reedSolomonRemainder(array $data, array $divisor): array
    {
        $result = array_fill(0, count($divisor), 0);
        foreach ($data as $byte) {
            $factor = $byte ^ array_shift($result);
            $result[] = 0;
            foreach ($divisor as $i => $coefficient) {
                $result[$i] ^= self::gfMultiply($coefficient, $factor);
            }
        }

        return $result;
    }

    private static function gfMultiply(int $x, int $y): int
    {
        $z = 0;
        for ($i = 7; $i >= 0; $i--) {
            $z = (($z << 1) ^ (($z >> 7) * 0x11D)) & 0xFF;
            $z ^= (($y >> $i) & 1) * $x;
        }

        return $z;
    }

    private function setFunctionModule(int $x, int $y, bool $dark): void
    {
        $this->modules[$y][$x] = $dark;
        $this->isFunction[$y][$x] = true;
    }

    private function drawFunctionPatterns(): void
    {
        for ($i = 0; $i < $this->size; $i++) {
            $this->setFunctionModule(6, $i, $i % 2 === 0);
            $this->setFunctionModule($i, 6, $i % 2 === 0);
        }

        $this->drawFinderPattern(3, 3);
        $this->drawFinderPattern($this->size - 4, 3);
        $this->drawFinderPattern(3, $this->size - 4);

        $positions = $this->alignmentPatternPositions();
        $count = count($positions);
        foreach ($positions as $i => $x) {
            foreach ($positions as $j => $y) {
                $isCorner = ($i === 0 && $j === 0) || ($i === 0 && $j === $count - 1) || ($i === $count - 1 && $j === 0);
                if (!$isCorner) {
                    $this->drawAlignmentPattern($x, $y);
                }
            }
        }

        $this->drawFormatBits(0); // reserve the area; overwritten after masking
        $this->drawVersion();
    }

    private function drawFinderPattern(int $x, int $y): void
    {
        for ($dy = -4; $dy <= 4; $dy++) {
            for ($dx = -4; $dx <= 4; $dx++) {
                $distance = max(abs($dx), abs($dy));
                $xx = $x + $dx;
                $yy = $y + $dy;
                if ($xx >= 0 && $xx < $this->size && $yy >= 0 && $yy < $this->size) {
                    $this->setFunctionModule($xx, $yy, $distance !== 2 && $distance !== 4);
                }
            }
        }
    }

    private function drawAlignmentPattern(int $x, int $y): void
    {
        for ($dy = -2; $dy <= 2; $dy++) {
            for ($dx = -2; $dx <= 2; $dx++) {
                $this->setFunctionModule($x + $dx, $y + $dy, max(abs($dx), abs($dy)) !== 1);
            }
        }
    }

    /** @return list<int> */
    private function alignmentPatternPositions(): array
    {
        if ($this->version === 1) {
            return [];
        }
        $numAlign = intdiv($this->version, 7) + 2;
        $step = intdiv($this->version * 8 + $numAlign * 3 + 5, $numAlign * 4 - 4) * 2;
        $result = [6];
        for ($position = $this->size - 7; count($result) < $numAlign; $position -= $step) {
            array_splice($result, 1, 0, [$position]);
        }

        return $result;
    }

    private function drawFormatBits(int $mask): void
    {
        $data = (self::ECL_FORMAT_BITS << 3) | $mask;
        $remainder = $data;
        for ($i = 0; $i < 10; $i++) {
            $remainder = ($remainder << 1) ^ (($remainder >> 9) * 0x537);
        }
        $bits = (($data << 10) | $remainder) ^ 0x5412;
        $bit = static fn (int $i): bool => (($bits >> $i) & 1) === 1;

        for ($i = 0; $i <= 5; $i++) {
            $this->setFunctionModule(8, $i, $bit($i));
        }
        $this->setFunctionModule(8, 7, $bit(6));
        $this->setFunctionModule(8, 8, $bit(7));
        $this->setFunctionModule(7, 8, $bit(8));
        for ($i = 9; $i < 15; $i++) {
            $this->setFunctionModule(14 - $i, 8, $bit($i));
        }

        for ($i = 0; $i < 8; $i++) {
            $this->setFunctionModule($this->size - 1 - $i, 8, $bit($i));
        }
        for ($i = 8; $i < 15; $i++) {
            $this->setFunctionModule(8, $this->size - 15 + $i, $bit($i));
        }
        $this->setFunctionModule(8, $this->size - 8, true);
    }

    private function drawVersion(): void
    {
        if ($this->version < 7) {
            return;
        }
        $remainder = $this->version;
        for ($i = 0; $i < 12; $i++) {
            $remainder = ($remainder << 1) ^ (($remainder >> 11) * 0x1F25);
        }
        $bits = ($this->version << 12) | $remainder;
        for ($i = 0; $i < 18; $i++) {
            $dark = (($bits >> $i) & 1) === 1;
            $a = $this->size - 11 + $i % 3;
            $b = intdiv($i, 3);
            $this->setFunctionModule($a, $b, $dark);
            $this->setFunctionModule($b, $a, $dark);
        }
    }

    /** @param list<int> $data */
    private function drawCodewords(array $data): void
    {
        $totalBits = count($data) * 8;
        $i = 0;
        for ($right = $this->size - 1; $right >= 1; $right -= 2) {
            if ($right === 6) {
                $right = 5;
            }
            for ($vertical = 0; $vertical < $this->size; $vertical++) {
                for ($j = 0; $j < 2; $j++) {
                    $x = $right - $j;
                    $upward = (($right + 1) & 2) === 0;
                    $y = $upward ? $this->size - 1 - $vertical : $vertical;
                    if (!$this->isFunction[$y][$x] && $i < $totalBits) {
                        $this->modules[$y][$x] = (($data[$i >> 3] >> (7 - ($i & 7))) & 1) === 1;
                        $i++;
                    }
                }
            }
        }
    }

    private function applyMask(int $mask): void
    {
        for ($y = 0; $y < $this->size; $y++) {
            for ($x = 0; $x < $this->size; $x++) {
                if ($this->isFunction[$y][$x]) {
                    continue;
                }
                $invert = match ($mask) {
                    0 => ($x + $y) % 2 === 0,
                    1 => $y % 2 === 0,
                    2 => $x % 3 === 0,
                    3 => ($x + $y) % 3 === 0,
                    4 => (intdiv($x, 3) + intdiv($y, 2)) % 2 === 0,
                    5 => $x * $y % 2 + $x * $y % 3 === 0,
                    6 => ($x * $y % 2 + $x * $y % 3) % 2 === 0,
                    default => (($x + $y) % 2 + $x * $y % 3) % 2 === 0,
                };
                if ($invert) {
                    $this->modules[$y][$x] = !$this->modules[$y][$x];
                }
            }
        }
    }

    private function penaltyScore(): int
    {
        $size = $this->size;
        $penalty = 0;

        // Rule 1 (runs of 5+ equal modules) and rule 3 (finder-like patterns), rows and columns.
        for ($pass = 0; $pass < 2; $pass++) {
            for ($a = 0; $a < $size; $a++) {
                $line = [];
                for ($b = 0; $b < $size; $b++) {
                    $line[] = $pass === 0 ? $this->modules[$a][$b] : $this->modules[$b][$a];
                }
                $run = 1;
                for ($b = 1; $b <= $size; $b++) {
                    if ($b < $size && $line[$b] === $line[$b - 1]) {
                        $run++;
                        continue;
                    }
                    if ($run >= 5) {
                        $penalty += 3 + ($run - 5);
                    }
                    $run = 1;
                }
                $bits = '';
                foreach ($line as $dark) {
                    $bits .= $dark ? '1' : '0';
                }
                $padded = '0000' . $bits . '0000';
                $penalty += 40 * (substr_count($padded, '00001011101') + substr_count($padded, '10111010000'));
            }
        }

        // Rule 2: 2x2 blocks of one colour.
        $dark = 0;
        for ($y = 0; $y < $size; $y++) {
            for ($x = 0; $x < $size; $x++) {
                if ($this->modules[$y][$x]) {
                    $dark++;
                }
                if ($x < $size - 1 && $y < $size - 1) {
                    $colour = $this->modules[$y][$x];
                    if ($colour === $this->modules[$y][$x + 1] && $colour === $this->modules[$y + 1][$x] && $colour === $this->modules[$y + 1][$x + 1]) {
                        $penalty += 3;
                    }
                }
            }
        }

        // Rule 4: balance of dark and light modules.
        $total = $size * $size;
        $k = (int) ceil(abs($dark * 20 - $total * 10) / $total) - 1;

        return $penalty + max(0, $k) * 10;
    }
}
