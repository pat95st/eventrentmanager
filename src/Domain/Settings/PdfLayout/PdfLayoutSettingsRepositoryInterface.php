<?php

declare(strict_types=1);

namespace App\Domain\Settings\PdfLayout;

interface PdfLayoutSettingsRepositoryInterface
{
    public function getForDocumentType(PdfDocumentType $type): PdfLayoutSettings;

    /**
     * Replaces the saved blocks of $type: all of them, or only those in
     * $scopeKeys (e.g. the blocks of the continuation pages).
     *
     * @param array<string, PdfLayoutElementPosition> $positions keyed by element_key
     * @param array<string, bool> $hidden element_key => hidden, for blocks whose visibility was changed
     * @param list<string>|null $scopeKeys
     */
    public function saveForDocumentType(PdfDocumentType $type, array $positions, array $hidden = [], ?array $scopeKeys = null): void;

    public function resetElement(PdfDocumentType $type, string $elementKey): void;

    public function saveInfoBlock(PdfDocumentType $type, InfoBlockSettings $infoBlock): void;
}
