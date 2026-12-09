<?php

declare(strict_types=1);

namespace App\Domain\Inspection;

/** Regulation an inspection type is based on, e.g. "DGUV Vorschrift 3". */
final class InspectionRegulation
{
    public function __construct(
        public readonly string $id,
        public string $code,
        public ?string $title,
        public ?string $url,
        public bool $isActive,
        public int $sortOrder,
    ) {
    }

    public function label(): string
    {
        return $this->title !== null && $this->title !== '' ? $this->code . ' – ' . $this->title : $this->code;
    }
}
