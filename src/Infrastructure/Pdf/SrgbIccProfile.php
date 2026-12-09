<?php

declare(strict_types=1);

namespace App\Infrastructure\Pdf;

/**
 * Generates a small ICC v2 display profile for sRGB (IEC 61966-2.1):
 * D50-adapted sRGB primaries plus a 1024-point tone curve of the sRGB
 * transfer function. PDF/A requires an output intent with an embedded ICC
 * profile; building it here avoids shipping a binary profile file.
 */
final class SrgbIccProfile
{
    public const DESCRIPTION = 'sRGB IEC61966-2.1';

    private static ?string $cached = null;

    public static function bytes(): string
    {
        return self::$cached ??= self::build();
    }

    private static function build(): string
    {
        $curve = '';
        for ($i = 0; $i < 1024; $i++) {
            $c = $i / 1023;
            $linear = $c <= 0.04045 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
            $curve .= pack('n', (int) round($linear * 65535));
        }

        $tags = [
            'desc' => self::textDescription(self::DESCRIPTION),
            'cprt' => 'text' . "\0\0\0\0" . "No copyright, use freely\0",
            'wtpt' => self::xyz(0.9642, 1.0, 0.8249),
            'rXYZ' => self::xyz(0.4360, 0.2225, 0.0139),
            'gXYZ' => self::xyz(0.3851, 0.7169, 0.0971),
            'bXYZ' => self::xyz(0.1431, 0.0606, 0.7141),
            'rTRC' => 'curv' . "\0\0\0\0" . pack('N', 1024) . $curve,
        ];
        // gTRC and bTRC share the data of rTRC.
        $entries = array_merge(array_keys($tags), ['gTRC', 'bTRC']);

        $offset = 128 + 4 + 12 * count($entries);
        $table = pack('N', count($entries));
        $data = '';
        $positions = [];
        foreach ($tags as $signature => $content) {
            $positions[$signature] = [$offset + strlen($data), strlen($content)];
            $data .= $content . str_repeat("\0", (4 - strlen($content) % 4) % 4);
        }
        $positions['gTRC'] = $positions['rTRC'];
        $positions['bTRC'] = $positions['rTRC'];
        foreach ($entries as $signature) {
            $table .= $signature . pack('NN', $positions[$signature][0], $positions[$signature][1]);
        }

        $size = 128 + strlen($table) + strlen($data);
        $header = pack('N', $size)
            . "\0\0\0\0"              // preferred CMM
            . pack('N', 0x02100000)   // version 2.1
            . 'mntr' . 'RGB ' . 'XYZ '
            . pack('nnnnnn', 2024, 1, 1, 0, 0, 0)
            . 'acsp'
            . "\0\0\0\0"              // primary platform
            . pack('N', 0)            // flags
            . "\0\0\0\0" . "\0\0\0\0" // device manufacturer / model
            . str_repeat("\0", 8)     // attributes
            . pack('N', 0)            // rendering intent: perceptual
            . substr(self::xyz(0.9642, 1.0, 0.8249), 8) // PCS illuminant D50
            . "\0\0\0\0"              // creator
            . str_repeat("\0", 44);   // profile ID + reserved

        return $header . $table . $data;
    }

    private static function xyz(float $x, float $y, float $z): string
    {
        return 'XYZ ' . "\0\0\0\0" . self::s15Fixed16($x) . self::s15Fixed16($y) . self::s15Fixed16($z);
    }

    private static function s15Fixed16(float $value): string
    {
        return pack('N', ((int) round($value * 65536)) & 0xFFFFFFFF);
    }

    private static function textDescription(string $text): string
    {
        return 'desc' . "\0\0\0\0"
            . pack('N', strlen($text) + 1) . $text . "\0"
            . pack('NN', 0, 0)          // Unicode language code / count
            . pack('nC', 0, 0)          // ScriptCode code / count
            . str_repeat("\0", 67);
    }
}
