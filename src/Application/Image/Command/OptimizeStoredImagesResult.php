<?php

declare(strict_types=1);

namespace App\Application\Image\Command;

final class OptimizeStoredImagesResult
{
    /** @param list<string> $errors */
    public function __construct(
        public readonly int $total,
        public readonly int $nextOffset,
        public readonly int $optimized,
        public readonly int $skipped,
        public readonly int $failed,
        public readonly int $savedBytes,
        public readonly array $errors,
    ) {
    }

    public function isDone(): bool
    {
        return $this->nextOffset >= $this->total;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'total' => $this->total,
            'nextOffset' => $this->nextOffset,
            'optimized' => $this->optimized,
            'skipped' => $this->skipped,
            'failed' => $this->failed,
            'savedBytes' => $this->savedBytes,
            'errors' => $this->errors,
            'done' => $this->isDone(),
        ];
    }
}
