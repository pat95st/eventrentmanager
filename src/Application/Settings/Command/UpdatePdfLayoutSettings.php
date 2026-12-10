<?php

declare(strict_types=1);

namespace App\Application\Settings\Command;

use App\Application\Command\CommandInterface;
use App\Domain\Settings\PdfLayout\PdfDocumentType;

final class UpdatePdfLayoutSettings implements CommandInterface
{
    /**
     * @param array<string, array{x?: float, y?: float, width?: float|null, fontSize?: float|null, hidden?: string}> $positions
     *     keyed nach element_key, wie vom Editor (siehe pdf-layout-editor.php) per fetch() gesendet
     */
    public function __construct(
        public readonly PdfDocumentType $documentType,
        public readonly array $positions,
        /**
         * Info block form (migration 198), null = leave unchanged:
         * {custom: bool, lines: string (one template per line), style: string, heading: string, numberInTitle: bool}
         *
         * @var array{custom?: bool, lines?: string, style?: string, heading?: string, numberInTitle?: bool}|null
         */
        public readonly ?array $infoBlock = null,
        // true: $positions are the blocks of the continuation pages
        public readonly bool $continuation = false,
    ) {
    }
}
