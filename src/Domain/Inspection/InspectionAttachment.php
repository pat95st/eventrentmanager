<?php

declare(strict_types=1);

namespace App\Domain\Inspection;

use DateTimeImmutable;

/** File attached to an inspection (report, protocol, photo). */
final class InspectionAttachment
{
    public function __construct(
        public readonly string $id,
        public readonly string $inspectionId,
        public readonly string $originalFilename,
        public readonly string $storedFilename, // under storage/uploads/inspections/<inspectionId>/
        public readonly string $mimeType,
        public readonly int $sizeBytes,
        public readonly DateTimeImmutable $uploadedAt,
    ) {
    }

    public function humanReadableSize(): string
    {
        if ($this->sizeBytes < 1024) {
            return $this->sizeBytes . ' B';
        }
        if ($this->sizeBytes < 1024 * 1024) {
            return round($this->sizeBytes / 1024, 1) . ' KB';
        }

        return round($this->sizeBytes / (1024 * 1024), 1) . ' MB';
    }
}
