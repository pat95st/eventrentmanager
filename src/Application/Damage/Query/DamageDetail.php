<?php

declare(strict_types=1);

namespace App\Application\Damage\Query;

use App\Domain\Damage\Damage;
use App\Domain\Damage\DamageFile;
use App\Domain\Invoice\Invoice;
use App\Domain\InventoryNumber\InventoryNumber;
use App\Domain\Rental\Rental;
use App\Domain\Rma\Rma;

final class DamageDetail
{
    /** @param DamageFile[] $files */
    public function __construct(
        public readonly Damage $damage,
        public readonly array $files,
        public readonly ?string $articleLabel,
        public readonly ?InventoryNumber $inventoryNumber,
        public readonly ?Rental $rental,
        public readonly ?string $customerName,
        public readonly ?Rma $rma,
        public readonly ?Invoice $invoice,
        // suggestion for a total loss (replacement value / purchase price)
        public readonly ?string $totalLossValue,
    ) {
    }

    public function rmaClosed(): bool
    {
        return $this->rma !== null && $this->rma->returnedAt !== null;
    }

    public function isBlockingUnit(): bool
    {
        return $this->damage->blocksIssue($this->rmaClosed());
    }

    /** @return DamageFile[] */
    public function images(): array
    {
        return array_values(array_filter($this->files, static fn (DamageFile $file) => $file->isImage()));
    }
}
