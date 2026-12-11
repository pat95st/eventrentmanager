<?php

declare(strict_types=1);

namespace App\Infrastructure\Pdf;

use App\Domain\Settings\PdfLayout\PdfLayoutElementPosition;
use App\Domain\Settings\PdfLayout\PdfLayoutSettings;
use App\Shared\QrCode;

/**
 * A QR code with a short caption next to it, used for the online acceptance
 * link on offers (migration 205) and the EPC payment code on invoices
 * (migration 207).
 *
 * Without an own position in the PDF layout the block follows the body text
 * (it moves to a new page when it does not fit). With a position from the
 * layout editor it is drawn there on the current page (the page with the
 * totals) without taking room in the body flow; the width of the position
 * is the edge length of the code including its quiet zone.
 */
final class QrCodePdfBlock
{
    /** Default edge length (incl. quiet zone) in pt, 25.4 mm. */
    public const DEFAULT_SIZE_PT = 72.0;
    public const DEFAULT_SIZE_MM = 25.4;
    public const MIN_SIZE_PT = 42.0; // ~15 mm, still scannable

    private const QUIET_ZONE_MODULES = 2;
    private const TEXT_GAP = 14.0;
    private const MIN_TEXT_WIDTH = 110.0;

    /**
     * @param list<array{text: string, size?: float, bold?: bool, color?: string, url?: bool}> $caption
     *        paragraphs next to the code; "url" breaks at any character
     */
    public function __construct(
        private readonly string $payload,
        private readonly array $caption,
    ) {
    }

    /**
     * Draws the block either at its layout position or in the flow below $y.
     * Returns the new flow position ($y unchanged for a positioned block).
     *
     * @param callable(): float $newPage adds a continuation page and returns its first content y
     */
    public function drawInFlowOrAt(
        SimplePdfWriter $writer,
        ?PdfLayoutSettings $layout,
        string $elementKey,
        float $y,
        float $margin,
        float $contentBottom,
        callable $newPage,
    ): float {
        if ($layout?->isHidden($elementKey) ?? false) {
            return $y;
        }

        $position = $layout?->get($elementKey);
        if ($position !== null) {
            $point = $position->toPdfPoint($writer->pageHeight());
            $this->draw($writer, $point['x'], $point['y'], self::sizeFor($position), $margin);

            return $y;
        }

        $size = self::DEFAULT_SIZE_PT;
        $top = $y - 16.0;
        if ($top - $size < $contentBottom) {
            $top = $newPage() - 10.0;
        }

        return $this->draw($writer, $margin, $top, $size, $margin) - 6.0;
    }

    public static function sizeFor(?PdfLayoutElementPosition $position): float
    {
        $width = $position?->widthPt();

        return $width !== null ? max(self::MIN_SIZE_PT, $width) : self::DEFAULT_SIZE_PT;
    }

    /**
     * Draws code and caption with the top left corner of the code at
     * ($left, $top). The caption goes to the right of the code, to the left
     * when there is no room on the right, otherwise below it.
     *
     * @return float lowest y of the block
     */
    public function draw(SimplePdfWriter $writer, float $left, float $top, float $size, float $margin): float
    {
        self::drawCode($writer, QrCode::encode($this->payload), $left, $top, $size);

        $pageWidth = $writer->pageWidth();
        $rightWidth = $pageWidth - $margin - ($left + $size + self::TEXT_GAP);
        $leftWidth = $left - self::TEXT_GAP - $margin;
        if ($rightWidth >= self::MIN_TEXT_WIDTH) {
            $bottom = $this->drawCaption($writer, $left + $size + self::TEXT_GAP, $top - 18.0, $rightWidth);
        } elseif ($leftWidth >= self::MIN_TEXT_WIDTH) {
            $width = min($leftWidth, 220.0);
            $bottom = $this->drawCaption($writer, $left - self::TEXT_GAP - $width, $top - 18.0, $width);
        } else {
            $width = max(self::MIN_TEXT_WIDTH, $pageWidth - $margin - $left);
            $bottom = $this->drawCaption($writer, $left, $top - $size - 12.0, $width);

            return $bottom;
        }

        return min($top - $size, $bottom);
    }

    /** Dark modules as filled rectangles, one per horizontal run. */
    public static function drawCode(SimplePdfWriter $writer, QrCode $qr, float $left, float $top, float $size): void
    {
        $moduleSize = $size / ($qr->size + 2 * self::QUIET_ZONE_MODULES);
        $originX = $left + self::QUIET_ZONE_MODULES * $moduleSize;
        $originTop = $top - self::QUIET_ZONE_MODULES * $moduleSize;
        for ($row = 0; $row < $qr->size; $row++) {
            $column = 0;
            while ($column < $qr->size) {
                if (!$qr->isDark($column, $row)) {
                    $column++;
                    continue;
                }
                $start = $column;
                while ($column < $qr->size && $qr->isDark($column, $row)) {
                    $column++;
                }
                // Slight overlap avoids hairline gaps between modules in some viewers.
                $writer->filledRect(
                    $originX + $start * $moduleSize,
                    $originTop - ($row + 1) * $moduleSize,
                    ($column - $start) * $moduleSize + 0.05,
                    $moduleSize + 0.05,
                    '0 0 0'
                );
            }
        }
    }

    /** @return float y below the last line */
    private function drawCaption(SimplePdfWriter $writer, float $x, float $baseline, float $width): float
    {
        $y = $baseline;
        foreach ($this->caption as $index => $paragraph) {
            $size = $paragraph['size'] ?? 8.5;
            $bold = $paragraph['bold'] ?? false;
            $color = $paragraph['color'] ?? '0 0 0';
            $lines = ($paragraph['url'] ?? false)
                ? self::wrapAnywhere($writer, $paragraph['text'], $width, $size)
                : self::wrapWords($writer, $paragraph['text'], $width, $size, $bold);
            if ($index > 0) {
                $y -= 2.0;
            }
            foreach ($lines as $line) {
                $writer->text($x, $y, $line, $size, $bold, false, $color);
                $y -= max(9.5, $size * 1.3);
            }
        }

        return $y;
    }

    /** @return list<string> */
    private static function wrapWords(SimplePdfWriter $writer, string $text, float $width, float $size, bool $bold): array
    {
        $lines = [];
        $current = '';
        foreach (preg_split('/\s+/u', trim($text)) ?: [] as $word) {
            $candidate = $current === '' ? $word : $current . ' ' . $word;
            if ($current !== '' && $writer->textWidth($candidate, $size, $bold) > $width) {
                $lines[] = $current;
                $current = $word;
            } else {
                $current = $candidate;
            }
        }
        if ($current !== '') {
            $lines[] = $current;
        }

        return $lines;
    }

    /** @return list<string> text broken into lines at any character (URLs) */
    private static function wrapAnywhere(SimplePdfWriter $writer, string $text, float $width, float $size): array
    {
        $lines = [];
        $current = '';
        foreach (mb_str_split($text) as $char) {
            if ($current !== '' && $writer->textWidth($current . $char, $size) > $width) {
                $lines[] = $current;
                $current = '';
            }
            $current .= $char;
        }
        if ($current !== '') {
            $lines[] = $current;
        }

        return $lines;
    }
}
