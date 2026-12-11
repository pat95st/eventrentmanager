<?php

declare(strict_types=1);

namespace App\Domain\Settings\PdfLayout;

/**
 * Beschreibt EINEN im visuellen Editor verschiebbaren Block (Rahmen) eines
 * Dokumenttyps: Anzeigename, Default-Position (dort zeichnet der
 * *PdfGenerator den Block ohne eigene Position) und wie der Editor ihn
 * darstellt.
 *
 * Coordinates are mm from the top left corner. For text blocks ("baseline"
 * anchor) y is the baseline of the first line as the generator receives it;
 * the glyphs sit $baselineShiftPt lower (the title is drawn 4 pt below its
 * point). For the logo ("top" anchor) y is the top edge.
 */
final class PdfLayoutElementDefinition
{
    public const ANCHOR_TOP = 'top';
    public const ANCHOR_BASELINE = 'baseline';

    /** Resizing in the editor: none, width only (text wraps), proportional (logo). */
    public const RESIZE_NONE = 'none';
    public const RESIZE_WIDTH = 'width';
    public const RESIZE_PROPORTIONAL = 'proportional';

    public function __construct(
        public readonly string $key,
        public readonly string $label,
        public readonly float $defaultXMm,
        public readonly float $defaultYMm,
        public readonly ?float $defaultWidthMm,
        public readonly bool $supportsFontSize,
        public readonly ?float $defaultFontSize = null,
        public readonly string $anchor = self::ANCHOR_BASELINE,
        public readonly float $baselineShiftPt = 0.0,
        public readonly float $lineHeightPt = 14.0,
        public readonly string $resize = self::RESIZE_NONE,
        // Without an own position the block is part of the body flow (intro
        // and closing text) instead of a fixed frame.
        public readonly bool $flowsWhenAutomatic = false,
        // Without an own position the block follows another block (sender
        // line above the customer address) at this distance in pt.
        public readonly ?string $followsKey = null,
        public readonly float $followOffsetPt = 0.0,
        // Not printed unless switched on in the editor (logo on continuation pages).
        public readonly bool $hiddenByDefault = false,
        // Square QR code with a caption next to it (migrations 205/207).
        public readonly bool $isQrCode = false,
    ) {
    }
}
