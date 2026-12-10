<?php

declare(strict_types=1);

namespace App\Infrastructure\Pdf;

use App\Domain\Settings\PdfLayout\PdfLayoutElementPosition;

/**
 * Frame model of the document header (see PDF layout editor): every header
 * block (logo, addresses, title, info block, …) is drawn at its own
 * position — the one from the layout editor or its default — like a text
 * frame in a word processor. Moving one block never moves another one; the
 * body (intro text, item table, …) starts below the lowest block.
 *
 * This replaces the earlier flow model in which a block with an own
 * position reset the writing cursor, so that e.g. an info block moved to
 * the top pulled the item table up under the (automatic) title.
 */
final class HeaderFrames
{
    /** Share of the font size below the baseline (descenders). */
    public const DESCENT = 0.25;

    private float $lowestY;

    public function __construct(float $pageHeight)
    {
        $this->lowestY = $pageHeight;
    }

    /** Registers the lowest point (PDF y, origin bottom left) a block occupies. */
    public function occupy(float $bottomY): void
    {
        $this->lowestY = min($this->lowestY, $bottomY);
    }

    /** Registers a text line by its baseline and font size. */
    public function occupyText(float $baselineY, float $fontSize): void
    {
        $this->occupy($baselineY - $fontSize * self::DESCENT);
    }

    public function lowestY(): float
    {
        return $this->lowestY;
    }

    /**
     * Position of a block: the saved one from the layout editor, otherwise
     * the given default (PDF coordinates).
     *
     * @return array{x: float, y: float}
     */
    public static function point(?PdfLayoutElementPosition $override, float $defaultX, float $defaultY, float $pageHeight): array
    {
        return $override !== null ? $override->toPdfPoint($pageHeight) : ['x' => $defaultX, 'y' => $defaultY];
    }

    /**
     * Logo size: the width set in the layout editor (height follows the
     * aspect ratio), otherwise the size fitted into the default box.
     *
     * @param array{0: float, 1: float} $fittedBox
     * @return array{0: float, 1: float}
     */
    public static function logoSize(array $fittedBox, ?PdfLayoutElementPosition $override): array
    {
        $width = $override?->widthPt();
        if ($width === null || $width <= 0 || $fittedBox[0] <= 0) {
            return $fittedBox;
        }

        return [$width, $fittedBox[1] * $width / $fittedBox[0]];
    }

    /**
     * Word-wraps the lines of a text frame to the frame width set in the
     * layout editor; without a width the lines stay as they are.
     *
     * @param list<string> $lines
     * @return list<string>
     */
    public static function wrapLines(SimplePdfWriter $writer, array $lines, ?float $maxWidth, float $fontSize): array
    {
        if ($maxWidth === null || $maxWidth <= 0) {
            return $lines;
        }
        $wrapped = [];
        foreach ($lines as $line) {
            $current = '';
            foreach (preg_split('/\s+/u', trim($line)) ?: [] as $word) {
                $candidate = $current === '' ? $word : $current . ' ' . $word;
                if ($current !== '' && $writer->textWidth($candidate, $fontSize) > $maxWidth) {
                    $wrapped[] = $current;
                    $current = $word;
                } else {
                    $current = $candidate;
                }
            }
            $wrapped[] = $current;
        }

        return $wrapped;
    }
}
