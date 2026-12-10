<?php

declare(strict_types=1);

namespace App\Infrastructure\Subrental;

use App\Application\Subrental\SubrentalNumberGeneratorInterface;
use App\Domain\Numbering\NumberedDocumentType;
use App\Infrastructure\Persistence\Pdo\DocumentNumberSequence;
use PDO;

/** Allocates subrental numbers from the numbering "subrental" (Einstellungen › Nummerierung). */
final class SequenceSubrentalNumberGenerator implements SubrentalNumberGeneratorInterface
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly DocumentNumberSequence $sequence,
    ) {
    }

    public function next(): string
    {
        $ownTransaction = !$this->pdo->inTransaction();
        if ($ownTransaction) {
            $this->pdo->beginTransaction();
        }
        try {
            do {
                $number = $this->sequence->allocateNext(NumberedDocumentType::Subrental);
                $exists = $this->pdo->prepare('SELECT COUNT(*) FROM subrentals WHERE subrental_number = :number');
                $exists->execute(['number' => $number]);
            } while ((int) $exists->fetchColumn() > 0);
            if ($ownTransaction) {
                $this->pdo->commit();
            }

            return $number;
        } catch (\Throwable $e) {
            if ($ownTransaction && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }
}
