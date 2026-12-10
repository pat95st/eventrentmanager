<?php

declare(strict_types=1);

namespace App\Application\Audit;

/**
 * Resolves referenced ids to their current display name, stored as a
 * snapshot next to the change (refs) so the entry stays readable after the
 * referenced record was renamed or deleted.
 */
interface AuditReferenceResolverInterface
{
    public const CUSTOMER = 'customer';
    public const CUSTOMER_CONTACT = 'customer_contact';
    public const VENUE = 'venue';
    public const ARTICLE = 'article';
    public const LABOR_TIME_ARTICLE = 'labor_time_article';
    public const USER = 'user';
    public const BANK_ACCOUNT = 'bank_account';
    public const PAYMENT_METHOD = 'payment_method';
    public const RENTAL = 'rental';
    public const OFFER = 'offer';
    public const INVOICE = 'invoice';
    public const VEHICLE = 'vehicle';
    public const ARTICLE_SET = 'article_set';
    public const SUPPLIER = 'supplier';
    public const SALE = 'sale';

    /**
     * @param list<string> $ids
     * @return array<string, string> id => name (unknown ids are left out)
     */
    public function names(string $kind, array $ids): array;
}
