<?php

declare(strict_types=1);

namespace App\Domain\Damage;

use DateTimeImmutable;

/** A photo or another file of a damage, stored under storage/uploads/schaeden/<damageId>/. */
final class DamageFile
{
    public const STORAGE_DIRECTORY = 'schaeden';

    public function __construct(
        public readonly string $id,
        public readonly string $damageId,
        public readonly string $originalFilename,
        public readonly string $storedFilename,
        public readonly string $mimeType,
        public readonly int $sizeBytes,
        public readonly DateTimeImmutable $uploadedAt,
    ) {
    }

    public function isImage(): bool
    {
        return str_starts_with($this->mimeType, 'image/');
    }

    public function subDirectory(): string
    {
        return self::STORAGE_DIRECTORY . '/' . $this->damageId;
    }
}
