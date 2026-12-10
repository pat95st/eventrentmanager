<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Pdo;

use App\Application\Audit\AuditReferenceResolverInterface;
use PDO;
use PDOException;

/**
 * Display names of referenced records for the audit log (refs snapshot).
 * One query per kind; a missing table (feature not migrated yet) or an
 * unknown id simply yields no name - the id itself is always stored.
 */
final class PdoAuditReferenceResolver implements AuditReferenceResolverInterface
{
    /** kind => [table, SQL expression of the display name] */
    private const SOURCES = [
        self::CUSTOMER => ['customers', "COALESCE(NULLIF(TRIM(company_name), ''), TRIM(CONCAT(COALESCE(first_name, ''), ' ', COALESCE(last_name, ''))))"],
        self::CUSTOMER_CONTACT => ['customer_contacts', 'name'],
        self::VENUE => ['venues', 'name'],
        self::ARTICLE => ['articles', 'name'],
        self::LABOR_TIME_ARTICLE => ['labor_time_articles', 'name'],
        self::USER => ['users', "COALESCE(NULLIF(TRIM(CONCAT(COALESCE(first_name, ''), ' ', COALESCE(last_name, ''))), ''), email)"],
        self::BANK_ACCOUNT => ['bank_accounts', "COALESCE(NULLIF(label, ''), bank_name)"],
        self::PAYMENT_METHOD => ['payment_methods', 'name'],
        self::RENTAL => ['rentals', 'event_name'],
        self::OFFER => ['offers', "COALESCE(offer_number, 'Entwurf')"],
        self::INVOICE => ['invoices', "COALESCE(invoice_number, 'Entwurf')"],
        self::VEHICLE => ['vehicles', "CONCAT(name, COALESCE(CONCAT(' (', license_plate, ')'), ''))"],
        self::ARTICLE_SET => ['article_sets', 'name'],
        self::SUPPLIER => ['suppliers', 'name'],
        self::SALE => ['sales', 'DATE(sold_at)'],
    ];

    public function __construct(private readonly PDO $pdo)
    {
    }

    public function names(string $kind, array $ids): array
    {
        $ids = array_values(array_unique(array_filter($ids, static fn ($id) => is_string($id) && $id !== '')));
        if ($ids === [] || !isset(self::SOURCES[$kind])) {
            return [];
        }
        [$table, $expression] = self::SOURCES[$kind];
        $placeholders = implode(', ', array_fill(0, count($ids), '?'));

        try {
            $stmt = $this->pdo->prepare('SELECT id, ' . $expression . ' AS name FROM ' . $table . ' WHERE id IN (' . $placeholders . ')');
            $stmt->execute($ids);
        } catch (PDOException) {
            return [];
        }
        $names = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            if ($row['name'] !== null && trim((string) $row['name']) !== '') {
                $names[(string) $row['id']] = (string) $row['name'];
            }
        }

        return $names;
    }
}
