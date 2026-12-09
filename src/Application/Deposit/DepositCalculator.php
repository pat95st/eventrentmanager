<?php

declare(strict_types=1);

namespace App\Application\Deposit;

use App\Domain\Customer\CustomerRepositoryInterface;
use App\Domain\Customer\CustomerType;
use App\Domain\Deposit\ArticleDepositRepositoryInterface;
use App\Domain\Deposit\CustomerDepositMode;
use App\Domain\Deposit\CustomerDepositRepositoryInterface;
use App\Domain\Deposit\DepositRepositoryInterface;
use App\Domain\Deposit\DepositSettingsRepositoryInterface;
use App\Domain\Deposit\Money;
use App\Domain\Rental\Rental;
use App\Domain\Rental\RentalItemRepositoryInterface;

/**
 * Required deposit (migration 194), by precedence:
 *  1. manual amount on the deposit of the event,
 *  2. setting of the customer (no deposit / fixed amount),
 *  3. rule of the customer type: not required, or a flat amount,
 *  4. sum of the article deposits (quantity × deposit per piece).
 * Rounding and min/max of the customer type apply to 3 and 4 only.
 */
final class DepositCalculator
{
    public function __construct(
        private readonly DepositSettingsRepositoryInterface $settings,
        private readonly CustomerRepositoryInterface $customers,
        private readonly CustomerDepositRepositoryInterface $customerDeposits,
        private readonly ArticleDepositRepositoryInterface $articleDeposits,
        private readonly DepositRepositoryInterface $deposits,
        private readonly RentalItemRepositoryInterface $rentalItems,
    ) {
    }

    public function forRental(Rental $rental): DepositRequirement
    {
        $quantities = [];
        foreach ($this->rentalItems->findByRental($rental->id) as $item) {
            $quantities[$item->articleId] = ($quantities[$item->articleId] ?? 0) + $item->quantity;
        }

        return $this->forItems($rental->customerId, $quantities, $this->deposits->findByRental($rental->id)?->amountOverride);
    }

    /** @param array<string, int> $quantities article id => quantity */
    public function forItems(?string $customerId, array $quantities, ?string $override = null): DepositRequirement
    {
        $settings = $this->settings->get();
        if (!$settings->enabled) {
            return new DepositRequirement(0, DepositSource::Disabled);
        }

        $articleCents = 0;
        $amounts = $quantities !== [] ? $this->articleDeposits->forArticles(array_map('strval', array_keys($quantities))) : [];
        foreach ($quantities as $articleId => $quantity) {
            $articleCents += (Money::toCents($amounts[(string) $articleId] ?? null) ?? 0) * max(0, $quantity);
        }

        $manual = Money::toCents($override);
        if ($manual !== null) {
            return new DepositRequirement(max(0, $manual), DepositSource::Manual, $articleCents);
        }

        $customer = $customerId !== null ? $this->customers->findById($customerId) : null;
        if ($customer !== null) {
            $setting = $this->customerDeposits->forCustomer($customer->id);
            if ($setting->mode === CustomerDepositMode::None) {
                return new DepositRequirement(0, DepositSource::Customer, $articleCents);
            }
            if ($setting->mode === CustomerDepositMode::Fixed) {
                return new DepositRequirement(max(0, Money::toCents($setting->amount) ?? 0), DepositSource::Customer, $articleCents);
            }
        }

        $rule = $settings->ruleFor($customer?->type ?? CustomerType::Privat);
        if (!$rule->required) {
            return new DepositRequirement(0, DepositSource::NotRequired, $articleCents);
        }
        $fixed = Money::toCents($rule->fixedAmount);
        if ($fixed !== null) {
            return new DepositRequirement($rule->adjust($fixed), DepositSource::CustomerType, $articleCents);
        }

        return new DepositRequirement($rule->adjust($articleCents), DepositSource::Articles, $articleCents);
    }
}
