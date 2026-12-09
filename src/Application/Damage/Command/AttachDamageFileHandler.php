<?php

declare(strict_types=1);

namespace App\Application\Damage\Command;

use App\Application\Command\CommandHandlerInterface;
use App\Application\Command\CommandInterface;
use App\Application\Image\UploadedImageOptimizer;
use App\Domain\Damage\DamageFile;
use App\Domain\Damage\DamageFileRepositoryInterface;
use App\Domain\Damage\DamageRepositoryInterface;
use App\Domain\Exception\NotFoundException;
use App\Domain\Exception\ValidationException;
use App\Infrastructure\FileStorage\LocalFileStorage;
use App\Shared\Uuid;
use DateTimeImmutable;

/** Photos (JPEG/PNG/WebP/HEIC) and documents (PDF) of a damage, like the RMA documents. */
final class AttachDamageFileHandler implements CommandHandlerInterface
{
    private const ALLOWED_MIME_TYPES = ['image/jpeg', 'image/png', 'image/webp', 'image/heic', 'image/heif', 'application/pdf'];
    private const MAX_SIZE_BYTES = 15 * 1024 * 1024;

    public function __construct(
        private readonly DamageRepositoryInterface $damages,
        private readonly DamageFileRepositoryInterface $files,
        private readonly LocalFileStorage $fileStorage,
        private readonly ?UploadedImageOptimizer $imageOptimizer = null,
    ) {
    }

    public function handle(CommandInterface $command): string
    {
        assert($command instanceof AttachDamageFile);

        $damage = $this->damages->findById($command->damageId)
            ?? throw new NotFoundException('Schaden wurde nicht gefunden.');

        $file = $command->uploadedFile;
        if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
            throw new ValidationException(['files' => 'Die Datei „' . $file['name'] . '“ konnte nicht hochgeladen werden.']);
        }
        $mimeType = $this->detectMimeType($file);
        if (!in_array($mimeType, self::ALLOWED_MIME_TYPES, true)) {
            throw new ValidationException(['files' => 'Nur Fotos (JPEG, PNG, WebP, HEIC) oder PDF-Dateien sind erlaubt.']);
        }
        if ($file['size'] > self::MAX_SIZE_BYTES) {
            throw new ValidationException(['files' => 'Eine Datei darf höchstens 15 MB groß sein.']);
        }

        $id = Uuid::v4();
        $subDirectory = DamageFile::STORAGE_DIRECTORY . '/' . $damage->id;
        $stored = $this->fileStorage->storeUploadedFile($file, $subDirectory, $id);
        if ($this->imageOptimizer !== null && str_starts_with($mimeType, 'image/')) {
            $stored = $this->imageOptimizer->optimizeStored($stored, $subDirectory);
        }

        $damageFile = new DamageFile(
            id: $id,
            damageId: $damage->id,
            originalFilename: $stored['originalFilename'],
            storedFilename: $stored['storedFilename'],
            mimeType: $mimeType,
            sizeBytes: $stored['sizeBytes'],
            uploadedAt: new DateTimeImmutable(),
        );
        $this->files->add($damageFile);

        return $damageFile->id;
    }

    /** @param array{name: string, type: string, tmp_name: string} $file */
    private function detectMimeType(array $file): string
    {
        // The type reported by the browser is not trusted, the content is checked.
        if (is_file($file['tmp_name']) && function_exists('mime_content_type')) {
            $detected = mime_content_type($file['tmp_name']);
            if ($detected !== false) {
                return $detected;
            }
        }

        return $file['type'] !== '' ? $file['type'] : 'application/octet-stream';
    }
}
