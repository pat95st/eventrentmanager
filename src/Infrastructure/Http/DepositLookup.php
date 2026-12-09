<?php

declare(strict_types=1);

namespace App\Infrastructure\Http;

use App\Application\Deposit\DepositCalculator;
use App\Application\Deposit\DepositIssueGate;
use App\Application\Deposit\DepositOverview;
use App\Application\Deposit\DepositService;
use App\Domain\Deposit\ArticleDepositRepositoryInterface;
use App\Domain\Deposit\CustomerDepositRepositoryInterface;
use App\Domain\Deposit\CustomerDepositSetting;
use App\Domain\Deposit\DepositSettingsRepositoryInterface;
use App\Domain\Rental\Rental;

/**
 * Access of existing views and PDF generators (event page, issue checklist,
 * article and customer form, offer/order confirmation/packing list) to
 * deposits (migration 194), like DamageLookup; set in bootstrap.php.
 * Without it everything is empty.
 */
final class DepositLookup
{
    private static ?DepositService $service = null;
    private static ?DepositCalculator $calculator = null;
    private static ?DepositIssueGate $gate = null;
    private static ?DepositSettingsRepositoryInterface $settings = null;
    private static ?ArticleDepositRepositoryInterface $articleDeposits = null;
    private static ?CustomerDepositRepositoryInterface $customerDeposits = null;

    public static function set(
        DepositService $service,
        DepositCalculator $calculator,
        DepositIssueGate $gate,
        DepositSettingsRepositoryInterface $settings,
        ArticleDepositRepositoryInterface $articleDeposits,
        CustomerDepositRepositoryInterface $customerDeposits,
    ): void {
        self::$service = $service;
        self::$calculator = $calculator;
        self::$gate = $gate;
        self::$settings = $settings;
        self::$articleDeposits = $articleDeposits;
        self::$customerDeposits = $customerDeposits;
    }

    public static function reset(): void
    {
        self::$service = self::$calculator = self::$gate = self::$settings = self::$articleDeposits = self::$customerDeposits = null;
    }

    public static function isAvailable(): bool
    {
        return self::$service !== null;
    }

    public static function isEnabled(): bool
    {
        return self::$settings?->get()->enabled ?? false;
    }

    public static function overview(Rental $rental): ?DepositOverview
    {
        return self::isEnabled() ? self::$service?->overview($rental) : null;
    }

    public static function issueWarning(Rental $rental): ?string
    {
        return self::$gate?->warning($rental);
    }

    public static function articleDeposit(?string $articleId): ?string
    {
        return $articleId !== null && $articleId !== '' ? self::$articleDeposits?->forArticle($articleId) : null;
    }

    public static function customerDeposit(?string $customerId): CustomerDepositSetting
    {
        return $customerId !== null && $customerId !== '' && self::$customerDeposits !== null
            ? self::$customerDeposits->forCustomer($customerId)
            : new CustomerDepositSetting();
    }

    /**
     * Deposit hint for offers and order confirmations (calculated from the
     * customer and the article quantities), null when no deposit is required.
     *
     * @param array<string, int> $quantities article id => quantity
     */
    public static function documentNote(?string $customerId, array $quantities, ?string $override = null): ?string
    {
        if (!self::isEnabled() || self::$calculator === null || self::$settings === null) {
            return null;
        }
        $requirement = self::$calculator->forItems($customerId, $quantities, $override);

        return $requirement->isRequired() ? self::$settings->get()->documentNoteText($requirement->cents) : null;
    }

    /** Deposit hint for documents of an event (packing list), with its manual amount. */
    public static function rentalNote(Rental $rental): ?string
    {
        $overview = self::overview($rental);
        if ($overview === null || !$overview->requirement->isRequired() || self::$settings === null) {
            return null;
        }

        return self::$settings->get()->documentNoteText($overview->requirement->cents);
    }
}
