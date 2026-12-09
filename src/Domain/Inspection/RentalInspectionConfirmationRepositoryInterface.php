<?php

declare(strict_types=1);

namespace App\Domain\Inspection;

interface RentalInspectionConfirmationRepositoryInterface
{
    /** Inserts the confirmation (an existing one for the same rental, unit and type is kept). */
    public function save(RentalInspectionConfirmation $confirmation): void;

    /** @return RentalInspectionConfirmation[] */
    public function findByRental(string $rentalId): array;
}
