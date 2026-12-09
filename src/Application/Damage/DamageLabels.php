<?php

declare(strict_types=1);

namespace App\Application\Damage;

use App\Domain\Article\ArticleDisplayName;
use App\Domain\Article\ArticleRepositoryInterface;
use App\Domain\Customer\CustomerRepositoryInterface;
use App\Domain\Damage\Damage;
use App\Domain\InventoryNumber\InventoryNumberRepositoryInterface;
use App\Domain\Manufacturer\ManufacturerRepositoryInterface;
use App\Domain\Rental\RentalRepositoryInterface;

/** Display names around a damage (article, unit, customer, event), cached per request. */
final class DamageLabels
{
    /** @var array<string, ?string> */
    private array $articleLabels = [];
    /** @var array<string, ?string> */
    private array $unitNumbers = [];
    /** @var array<string, ?string> */
    private array $customerNames = [];
    /** @var array<string, ?string> */
    private array $rentalNames = [];

    public function __construct(
        private readonly ArticleRepositoryInterface $articles,
        private readonly ManufacturerRepositoryInterface $manufacturers,
        private readonly InventoryNumberRepositoryInterface $inventoryNumbers,
        private readonly CustomerRepositoryInterface $customers,
        private readonly RentalRepositoryInterface $rentals,
    ) {
    }

    public function article(?string $articleId): ?string
    {
        if ($articleId === null) {
            return null;
        }
        if (!array_key_exists($articleId, $this->articleLabels)) {
            $article = $this->articles->findById($articleId);
            $manufacturer = $article?->manufacturerId !== null ? $this->manufacturers->findById($article->manufacturerId) : null;
            $this->articleLabels[$articleId] = $article !== null ? ArticleDisplayName::of($article, $manufacturer) : null;
        }

        return $this->articleLabels[$articleId];
    }

    public function unitNumber(?string $inventoryNumberId): ?string
    {
        if ($inventoryNumberId === null) {
            return null;
        }
        if (!array_key_exists($inventoryNumberId, $this->unitNumbers)) {
            $this->unitNumbers[$inventoryNumberId] = $this->inventoryNumbers->findById($inventoryNumberId)?->number;
        }

        return $this->unitNumbers[$inventoryNumberId];
    }

    public function customer(?string $customerId): ?string
    {
        if ($customerId === null) {
            return null;
        }
        if (!array_key_exists($customerId, $this->customerNames)) {
            $this->customerNames[$customerId] = $this->customers->findById($customerId)?->displayName();
        }

        return $this->customerNames[$customerId];
    }

    public function rental(?string $rentalId): ?string
    {
        if ($rentalId === null) {
            return null;
        }
        if (!array_key_exists($rentalId, $this->rentalNames)) {
            $this->rentalNames[$rentalId] = $this->rentals->findById($rentalId)?->eventName;
        }

        return $this->rentalNames[$rentalId];
    }

    /** "Kabel defekt – Shure SM58 (MIK-0012)", the description of an invoice line. */
    public function invoiceLine(Damage $damage): string
    {
        $parts = [];
        $article = $this->article($damage->articleId);
        if ($article !== null) {
            $number = $this->unitNumber($damage->inventoryNumberId);
            $parts[] = $article . ($number !== null ? ' (' . $number . ')' : '');
        }

        return 'Schaden: ' . $damage->title . ($parts !== [] ? ' – ' . implode(', ', $parts) : '')
            . ($damage->isTotalLoss ? ' – Verlust/Totalschaden' : '');
    }
}
