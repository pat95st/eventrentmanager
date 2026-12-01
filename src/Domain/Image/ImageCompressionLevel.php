<?php

declare(strict_types=1);

namespace App\Domain\Image;

/**
 * How strongly uploaded images are compressed (Settings › Bildoptimierung).
 * Each level combines a JPEG/WebP quality with a maximum edge length;
 * larger images are scaled down proportionally, smaller ones keep their size.
 */
enum ImageCompressionLevel: string
{
    case Low = 'low';
    case Medium = 'medium';
    case High = 'high';

    /** JPEG/WebP quality (1–100). */
    public function quality(): int
    {
        return match ($this) {
            self::Low => 90,
            self::Medium => 82,
            self::High => 70,
        };
    }

    /** Longest edge in pixels; larger images are scaled down. */
    public function maxDimension(): int
    {
        return match ($this) {
            self::Low => 3840,
            self::Medium => 2560,
            self::High => 1600,
        };
    }

    public static function fromInput(?string $value): ?self
    {
        return $value === null ? null : self::tryFrom(trim($value));
    }
}
