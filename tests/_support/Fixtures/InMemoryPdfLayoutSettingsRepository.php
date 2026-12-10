<?php

declare(strict_types=1);

namespace Tests\Support\Fixtures;

use App\Domain\Settings\PdfLayout\InfoBlockSettings;
use App\Domain\Settings\PdfLayout\PdfDocumentType;
use App\Domain\Settings\PdfLayout\PdfLayoutSettings;
use App\Domain\Settings\PdfLayout\PdfLayoutSettingsRepositoryInterface;

final class InMemoryPdfLayoutSettingsRepository implements PdfLayoutSettingsRepositoryInterface
{
    /** @var array<string, array<string, \App\Domain\Settings\PdfLayout\PdfLayoutElementPosition>> */
    public array $positions = [];
    /** @var array<string, array<string, bool>> */
    public array $hidden = [];
    /** @var array<string, InfoBlockSettings> */
    public array $infoBlocks = [];

    public function getForDocumentType(PdfDocumentType $type): PdfLayoutSettings
    {
        return new PdfLayoutSettings($this->positions[$type->value] ?? [], $this->infoBlocks[$type->value] ?? new InfoBlockSettings(), $this->hidden[$type->value] ?? []);
    }

    public function saveForDocumentType(PdfDocumentType $type, array $positions, array $hidden = [], ?array $scopeKeys = null): void
    {
        $keep = static fn (array $map): array => $scopeKeys === null ? [] : array_diff_key($map, array_flip($scopeKeys));
        $this->positions[$type->value] = $keep($this->positions[$type->value] ?? []) + $positions;
        $this->hidden[$type->value] = $keep($this->hidden[$type->value] ?? []) + $hidden;
    }

    public function resetElement(PdfDocumentType $type, string $elementKey): void
    {
        unset($this->positions[$type->value][$elementKey], $this->hidden[$type->value][$elementKey]);
    }

    public function saveInfoBlock(PdfDocumentType $type, InfoBlockSettings $infoBlock): void
    {
        $this->infoBlocks[$type->value] = $infoBlock;
    }
}
