<?php

declare(strict_types=1);

namespace App\Domain\Settings\PdfLayout;

/**
 * Alle vom Administrator für EINEN Dokumenttyp gespeicherten
 * Block-Positionen, keyed nach element_key (siehe
 * PdfLayoutBlueprint::ELEMENTS). Ein Block ohne Eintrag ist nicht
 * angepasst — get() liefert dann null, und der jeweilige *PdfGenerator
 * zeichnet ihn über seine bisherige, fest kodierte Logik (siehe
 * Migration 091 für die Begründung dieses Fallback-Verhaltens).
 */
final class PdfLayoutSettings
{
    /** @param array<string, PdfLayoutElementPosition> $positions */
    public function __construct(
        private readonly array $positions = [],
        // Content and presentation of the info block (migration 198).
        public readonly InfoBlockSettings $infoBlock = new InfoBlockSettings(),
        // element_key => hidden; only for blocks whose visibility was changed in the editor
        private readonly array $hidden = [],
    ) {
    }

    /** Element keys of continuation pages carry this prefix (see PdfLayoutBlueprint::elementsFor()). */
    public const CONTINUATION_PREFIX = 'continuation.';

    public function isHidden(string $elementKey, bool $default = false): bool
    {
        return $this->hidden[$elementKey] ?? $default;
    }

    /** @return array<string, bool> */
    public function hiddenFlags(): array
    {
        return $this->hidden;
    }

    /** The layout of the continuation pages (page 2 onwards), keys without prefix. */
    public function continuation(): self
    {
        $strip = static function (array $map): array {
            $out = [];
            foreach ($map as $key => $value) {
                if (str_starts_with((string) $key, self::CONTINUATION_PREFIX)) {
                    $out[substr((string) $key, strlen(self::CONTINUATION_PREFIX))] = $value;
                }
            }

            return $out;
        };

        return new self($strip($this->positions), $this->infoBlock, $strip($this->hidden));
    }

    /** @return array<string, PdfLayoutElementPosition> */
    public function positions(): array
    {
        return $this->positions;
    }

    public function get(string $elementKey): ?PdfLayoutElementPosition
    {
        return $this->positions[$elementKey] ?? null;
    }

    public function isEmpty(): bool
    {
        return $this->positions === [] && $this->hidden === [];
    }
}
