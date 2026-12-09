<?php

declare(strict_types=1);

namespace App\Application\Damage\Command;

use App\Application\Command\CommandHandlerInterface;
use App\Application\Command\CommandInterface;
use App\Domain\Damage\DamageFileRepositoryInterface;
use App\Domain\Damage\DamageRepositoryInterface;
use App\Domain\Exception\NotFoundException;
use App\Domain\Exception\ValidationException;
use App\Infrastructure\FileStorage\LocalFileStorage;

final class DeleteDamageHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly DamageRepositoryInterface $damages,
        private readonly DamageFileRepositoryInterface $files,
        private readonly LocalFileStorage $fileStorage,
    ) {
    }

    public function handle(CommandInterface $command): mixed
    {
        assert($command instanceof DeleteDamage);

        $damage = $this->damages->findById($command->damageId)
            ?? throw new NotFoundException('Schaden wurde nicht gefunden.');
        if ($damage->invoiceId !== null) {
            throw new ValidationException(['damage' => 'Ein abgerechneter Schaden kann nicht gelöscht werden.']);
        }

        foreach ($this->files->findByDamage($damage->id) as $file) {
            $this->fileStorage->delete($file->subDirectory(), $file->storedFilename);
        }
        $this->damages->delete($damage->id); // files are removed by ON DELETE CASCADE

        return null;
    }
}
