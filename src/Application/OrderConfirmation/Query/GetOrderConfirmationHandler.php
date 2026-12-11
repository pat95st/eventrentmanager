<?php

declare(strict_types=1);

namespace App\Application\OrderConfirmation\Query;

use App\Application\Query\QueryHandlerInterface;
use App\Application\Query\QueryInterface;
use App\Domain\Article\ArticleRepositoryInterface;
use App\Domain\Customer\CustomerContactRepositoryInterface;
use App\Application\Settings\PaymentSelection;
use App\Domain\Settings\InvoiceSettingsRepositoryInterface;
use App\Application\Article\Query\BundleComponentResolver;
use App\Domain\Settings\PaymentMethodRepositoryInterface;
use App\Domain\Customer\CustomerRepositoryInterface;
use App\Domain\Exception\NotFoundException;
use App\Domain\Manufacturer\ManufacturerRepositoryInterface;
use App\Domain\OrderConfirmation\OrderConfirmationRepositoryInterface;

final class GetOrderConfirmationHandler implements QueryHandlerInterface
{
    public function __construct(
        private readonly OrderConfirmationRepositoryInterface $orderConfirmations,
        private readonly CustomerRepositoryInterface $customers,
        private readonly ArticleRepositoryInterface $articles,
        private readonly ManufacturerRepositoryInterface $manufacturers,
        private readonly CustomerContactRepositoryInterface $customerContacts,
        private readonly ?PaymentMethodRepositoryInterface $paymentMethods = null,
        private readonly ?BundleComponentResolver $bundleResolver = null,
        private readonly ?InvoiceSettingsRepositoryInterface $invoiceSettings = null,
        private readonly ?\App\Application\ArticleSet\SetContentsResolver $setContents = null,
        private readonly ?\App\Domain\TravelCost\TravelCostSectionRepositoryInterface $travelCosts = null,
        // Labor time and sale positions (Migration 205).
        private readonly ?\App\Domain\LaborTime\LaborTimeArticleRepositoryInterface $laborTimeArticles = null,
        private readonly ?\App\Domain\User\UserRepositoryInterface $users = null,
        private readonly ?\App\Domain\InventoryNumber\InventoryNumberRepositoryInterface $inventoryNumbers = null,
    ) {
    }

    public function handle(QueryInterface $query): OrderConfirmationDetail
    {
        assert($query instanceof GetOrderConfirmation);

        $orderConfirmation = $this->orderConfirmations->findById($query->id);
        if ($orderConfirmation === null) {
            throw new NotFoundException("Auftragsbestätigung \"{$query->id}\" wurde nicht gefunden.");
        }

        $customer = $orderConfirmation->customerId !== null ? $this->customers->findById($orderConfirmation->customerId) : null;
        $contact = $orderConfirmation->contactId !== null ? $this->customerContacts->findById($orderConfirmation->contactId) : null;
        $paymentMethod = PaymentSelection::resolvePaymentMethod($this->paymentMethods, $orderConfirmation->paymentMethodId);

        // Siehe GetInvoiceHandler für die identische Begründung des
        // kleinen Hersteller-Caches.
        $manufacturerCache = [];
        $manufacturerFor = function (string $manufacturerId) use (&$manufacturerCache) {
            if (!array_key_exists($manufacturerId, $manufacturerCache)) {
                $manufacturerCache[$manufacturerId] = $this->manufacturers->findById($manufacturerId);
            }

            return $manufacturerCache[$manufacturerId];
        };

        $rawItems = $this->orderConfirmations->findItemsByOrderConfirmation($orderConfirmation->id);
        $items = array_values(array_filter(array_map(
            function ($item) use ($manufacturerFor) {
                $article = $this->articles->findById($item->articleId);

                return $article !== null ? new OrderConfirmationItemWithArticle($item, $article, $manufacturerFor(($article->manufacturerId ?? ''))) : null;
            },
            $rawItems
        )));

        $freeTextItems = $this->orderConfirmations->findFreeTextItemsByOrderConfirmation($orderConfirmation->id);
        $sectionTexts = $this->orderConfirmations->findSectionTextsByOrderConfirmation($orderConfirmation->id);

        $laborItems = [];
        if ($this->laborTimeArticles !== null) {
            foreach ($this->orderConfirmations->findLaborItemsByOrderConfirmation($orderConfirmation->id) as $laborItem) {
                $laborTimeArticle = $this->laborTimeArticles->findById($laborItem->laborTimeArticleId);
                if ($laborTimeArticle !== null) {
                    $user = $laborItem->userId !== null ? $this->users?->findById($laborItem->userId) : null;
                    $laborItems[] = new OrderConfirmationLaborItemWithArticle($laborItem, $laborTimeArticle, $user);
                }
            }
        }

        $saleItems = [];
        foreach ($this->orderConfirmations->findSaleItemsByOrderConfirmation($orderConfirmation->id) as $saleItem) {
            $article = $this->articles->findById($saleItem->articleId);
            if ($article !== null) {
                $inventoryNumber = $saleItem->inventoryNumberId !== null ? $this->inventoryNumbers?->findById($saleItem->inventoryNumberId) : null;
                $saleItems[] = new OrderConfirmationSaleItemWithArticle($saleItem, $article, $inventoryNumber, $manufacturerFor($article->manufacturerId ?? ''));
            }
        }

        $taxSettings = $this->invoiceSettings?->get();
        $bundleComponents = $this->bundleResolver?->resolve(array_map(static fn ($entry) => $entry->article, $items)) ?? [];
        return new OrderConfirmationDetail($orderConfirmation, $customer, $items, $freeTextItems, $sectionTexts, $contact, $paymentMethod, bundleComponents: $bundleComponents, setContents: $this->setContents?->resolve($freeTextItems) ?? [], isSmallBusiness: $taxSettings?->isSmallBusiness, vatRatePercent: $taxSettings?->vatRatePercent, travelCosts: $this->travelCosts?->findFor(\App\Domain\TravelCost\TravelCostDocumentType::OrderConfirmation, $orderConfirmation->id), laborItems: $laborItems, saleItems: $saleItems);
    }
}
