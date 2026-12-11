<?php

declare(strict_types=1);

namespace App\Domain\Audit;

/**
 * Entity types in audit_log.entity_type (migration 195) with their German
 * label and the detail page of a record. Unknown types (e.g. from a newer
 * version) are shown with their technical name.
 */
final class AuditEntityType
{
    public const INVOICE = 'invoice';
    public const INVOICE_CORRECTION = 'invoice_correction';
    public const LOGBOOK_ENTRY = 'logbook_entry';
    public const USER = 'user';
    public const AUDIT_LOG = 'audit_log';
    public const BACKUP = 'backup';
    public const OFFER = 'offer';
    public const ORDER_CONFIRMATION = 'order_confirmation';
    public const PURCHASE_ORDER = 'purchase_order';
    public const SALE = 'sale';
    public const VOUCHER = 'voucher';
    public const ACCOUNT_TRANSACTION = 'account_transaction';
    public const DATEV_EXPORT = 'datev_export';
    public const RENTAL = 'rental';
    public const CUSTOMER = 'customer';
    public const SUPPLIER = 'supplier';
    public const ARTICLE = 'article';
    public const LABOR_TIME_ARTICLE = 'labor_time_article';
    public const ARTICLE_SET = 'article_set';
    public const BANK_ACCOUNT = 'bank_account';
    public const PAYMENT_METHOD = 'payment_method';
    public const API_TOKEN = 'api_token';
    // Settings tables; entity_id is the table name (e.g. smtp_settings).
    public const SETTINGS = 'settings';
    // Inventory counts and retirements of units (migration 202).
    public const INVENTORY_COUNT = 'inventory_count';
    public const INVENTORY_NUMBER = 'inventory_number';

    private const LABELS = [
        self::INVOICE => 'Rechnung',
        self::INVOICE_CORRECTION => 'Rechnungskorrektur',
        self::LOGBOOK_ENTRY => 'Fahrt (Fahrtenbuch)',
        self::USER => 'Benutzer',
        self::AUDIT_LOG => 'Änderungsprotokoll',
        self::BACKUP => 'Datensicherung',
        self::OFFER => 'Angebot',
        self::ORDER_CONFIRMATION => 'Auftragsbestätigung',
        self::PURCHASE_ORDER => 'Bestellung',
        self::SALE => 'Verkauf',
        self::VOUCHER => 'Gutschein',
        self::ACCOUNT_TRANSACTION => 'Kontobuchung',
        self::DATEV_EXPORT => 'DATEV-Export',
        self::RENTAL => 'Veranstaltung',
        self::CUSTOMER => 'Kunde',
        self::SUPPLIER => 'Lieferant',
        self::ARTICLE => 'Artikel',
        self::LABOR_TIME_ARTICLE => 'Arbeitszeit-Artikel',
        self::ARTICLE_SET => 'Set',
        self::BANK_ACCOUNT => 'Bankverbindung',
        self::PAYMENT_METHOD => 'Zahlungsart',
        self::API_TOKEN => 'API-Token',
        self::SETTINGS => 'Einstellungen',
        self::INVENTORY_COUNT => 'Inventur',
        self::INVENTORY_NUMBER => 'Exemplar (Inventarnummer)',
    ];

    private const URLS = [
        self::INVOICE => '/rechnungen/%s',
        self::INVOICE_CORRECTION => '/rechnungskorrekturen/%s',
        self::LOGBOOK_ENTRY => '/fahrtenbuch/%s/bearbeiten',
        self::USER => '/benutzer/%s/bearbeiten',
        self::OFFER => '/angebote/%s',
        self::ORDER_CONFIRMATION => '/auftragsbestaetigungen/%s',
        self::PURCHASE_ORDER => '/bestellungen/%s',
        self::VOUCHER => '/gutscheine/%s/bearbeiten',
        self::RENTAL => '/veranstaltungen/%s',
        self::CUSTOMER => '/kunden/%s/bearbeiten',
        self::SUPPLIER => '/lieferanten/%s/bearbeiten',
        self::ARTICLE => '/artikel/%s',
        self::LABOR_TIME_ARTICLE => '/arbeitszeit-artikel/%s/bearbeiten',
        self::ARTICLE_SET => '/sets/%s',
        self::INVENTORY_COUNT => '/inventuren/%s',
        self::INVENTORY_NUMBER => '/inventurnummern/%s',
        self::BANK_ACCOUNT => '/einstellungen/bankverbindungen/%s/bearbeiten',
        self::PAYMENT_METHOD => '/einstellungen/zahlungsarten/%s/bearbeiten',
    ];

    public static function label(string $type): string
    {
        return self::LABELS[$type] ?? $type;
    }

    /** @return array<string, string> type => label */
    public static function options(): array
    {
        return self::LABELS;
    }

    public static function url(string $type, ?string $id): ?string
    {
        if ($id === null || !isset(self::URLS[$type])) {
            return null;
        }

        return sprintf(self::URLS[$type], rawurlencode($id));
    }
}
