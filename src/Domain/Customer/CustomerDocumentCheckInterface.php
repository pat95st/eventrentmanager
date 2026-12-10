<?php

declare(strict_types=1);

namespace App\Domain\Customer;

/**
 * Whether a customer has documents that must be retained (invoices, sales,
 * offers, order confirmations). Decides whether the audit log entries of a
 * deleted customer are blacked out (GDPR) or kept.
 */
interface CustomerDocumentCheckInterface
{
    public function hasDocuments(string $customerId): bool;
}
