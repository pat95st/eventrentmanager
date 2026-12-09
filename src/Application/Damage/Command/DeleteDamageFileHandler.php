<?php

declare(strict_types=1);

namespace App\Application\Damage\Command;

use App\Application\Command\CommandHandlerInterface;
use App\Application\Command\CommandInterface;
use App\Domain\Damage\DamageFileRepositoryInterface;
use App\Domain\Exception\NotFoundException;
use App\Infrastructure\FileStorage\LocalFileStorage;

final class DeleteDamageFileHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly DamageFileRepositoryInterface $files,
        private readonly LocalFileStorage $fileStorage,
    ) {
    }

    /** @return string id of the damage the file belonged to */
    public function handle(CommandInterface $command): string
    {
        assert($command instanceof DeleteDamageFile);

        $file = $this->files->findById($command->fileId)
            ?? throw new NotFoundException('Datei wurde nicht gefunden.');
        $this->fileStorage->delete($file->subDirectory(), $file->storedFilename);
        $this->files->delete($file->id);

        return $file->damageId;
    }
}
