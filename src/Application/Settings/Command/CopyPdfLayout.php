<?php

declare(strict_types=1);

namespace App\Application\Settings\Command;

use App\Application\Command\CommandInterface;
use App\Domain\Settings\PdfLayout\PdfDocumentType;

/**
 * Transfers the design of one document type to others, e.g. a reworked
 * invoice layout to offers and order confirmations (Dokument-Layout page).
 */
final class CopyPdfLayout implements CommandInterface
{
    /** @param list<PdfDocumentType> $targets */
    public function __construct(
        public readonly PdfDocumentType $source,
        public readonly array $targets,
    ) {
    }
}
