<?php

declare(strict_types=1);

namespace App\Domain\Dashboard;

use App\Domain\User\Permission;

/**
 * Ein Bereich der Startseite mit Daten aus einem der Module (Zähler, kurze
 * Liste oder Kennzahl; die Statistik-Diagramme kommen aus StatisticKey).
 * Jeder Bereich verlangt eines der bestehenden Rechte (siehe
 * requiredPermission()) – ohne dieses Recht wird er NIE angezeigt, egal was
 * der Benutzer gespeichert hat. Anordnung und Rechteprüfung der Startseite:
 * App\Application\Dashboard\DashboardTileCatalog.
 *
 * Ein neuer Bereich wird hier als weiterer case ergänzt. Benutzer ohne
 * eigene Anordnung sehen ihn sofort, alle anderen finden ihn unter
 * /profil/dashboard bei „Ausgeblendet“.
 */
enum DashboardWidget: string
{
    case UpcomingRentals = 'upcoming_rentals';
    case OpenOffers = 'open_offers';
    case OpenOrderConfirmations = 'open_order_confirmations';
    case UnpaidInvoices = 'unpaid_invoices';
    case OverdueInvoices = 'overdue_invoices';
    case OpenPurchaseOrders = 'open_purchase_orders';
    case ReceiptInbox = 'receipt_inbox';
    case OpenRma = 'open_rma';
    case RoutineMaintenanceDue = 'routine_maintenance_due';
    case DamagesToAssess = 'damages_to_assess';
    // Missing accessories (migration 209); only shown while there are overdue late deliveries.
    case AccessoryReturnsOverdue = 'accessory_returns_overdue';
    case DepositsToRefund = 'deposits_to_refund';
    case SubrentalReturnsDue = 'subrental_returns_due';
    case Overbookings = 'overbookings';
    case IncomeExpense = 'income_expense';

    public function label(): string
    {
        return match ($this) {
            self::UpcomingRentals => 'Anstehende Veranstaltungen',
            self::OpenOffers => 'Offene Angebote',
            self::OpenOrderConfirmations => 'Offene Auftragsbestätigungen',
            self::UnpaidInvoices => 'Offene Rechnungen',
            self::OverdueInvoices => 'Überfällige Rechnungen',
            self::OpenPurchaseOrders => 'Offene Bestellungen',
            self::ReceiptInbox => 'Beleg-Posteingang',
            self::OpenRma => 'Offene RMA-Vorgänge',
            self::RoutineMaintenanceDue => 'Routine-Wartungen',
            self::DamagesToAssess => 'Schäden zu bewerten',
            self::AccessoryReturnsOverdue => 'Nachlieferung überfällig',
            self::DepositsToRefund => 'Kautionen zu erstatten',
            self::SubrentalReturnsDue => 'Rückgaben an Lieferanten',
            self::Overbookings => 'Überbuchungen',
            self::IncomeExpense => 'Einnahmen & Ausgaben (dieser Monat)',
        };
    }

    /** Kurzer Erklärtext für die Auswahl unter /profil/dashboard. */
    public function description(): string
    {
        return match ($this) {
            self::UpcomingRentals => 'Veranstaltungen, deren Zeitraum in die nächsten 14 Tage fällt.',
            self::OpenOffers => 'Angebote mit Status "Versendet", die noch auf eine Antwort warten.',
            self::OpenOrderConfirmations => 'Auftragsbestätigungen mit Status "Versendet".',
            self::UnpaidInvoices => 'Versendete, noch nicht bezahlte Rechnungen.',
            self::OverdueInvoices => 'Rechnungen, deren Zahlungsziel bereits überschritten ist.',
            self::OpenPurchaseOrders => 'Bestellungen mit Status "Bestellt", die noch nicht abgeschlossen sind.',
            self::ReceiptInbox => 'Anzahl noch nicht zugeordneter Belege im Posteingang.',
            self::OpenRma => 'RMA-Vorgänge, die noch nicht als "Abgeschlossen" markiert sind.',
            self::RoutineMaintenanceDue => 'Wartungen nach Betriebsstunden, Vermietungen oder Zeit, die fällig, in Arbeit oder bald fällig sind.',
            self::DamagesToAssess => 'Gemeldete Schäden, für die Haftung und Kosten noch festzulegen sind.',
            self::AccessoryReturnsOverdue => 'Vorläufige Schäden für fehlendes Zubehör, deren Nachlieferfrist abgelaufen ist. Erscheint nur, wenn es solche gibt.',
            self::SubrentalReturnsDue => 'Fremdangemietetes Material, dessen Rückgabefrist beim Lieferanten bald erreicht oder bereits überschritten ist.',
            self::Overbookings => 'Veranstaltungen der nächsten 90 Tage, bei denen eingeplantes Material nicht reicht.',
            self::DepositsToRefund => 'Kautionen von Veranstaltungen, deren Material vollständig zurück ist, die aber noch nicht erstattet oder verrechnet sind.',
            self::IncomeExpense => 'Einnahmen, Ausgaben und Saldo des aktuellen Kalendermonats.',
        };
    }

    /** Das Recht, das ein Benutzer besitzen muss, damit dieser Bereich für ihn überhaupt in Frage kommt. */
    public function requiredPermission(): Permission
    {
        return match ($this) {
            self::UpcomingRentals,
            self::OpenOffers,
            self::OpenOrderConfirmations,
            self::UnpaidInvoices,
            self::OverdueInvoices => Permission::AusgabeRuecknahme,
            self::OpenPurchaseOrders,
            self::ReceiptInbox,
            self::OpenRma,
            self::RoutineMaintenanceDue => Permission::Artikelverwaltung,
            self::DamagesToAssess,
            self::AccessoryReturnsOverdue,
            self::DepositsToRefund => Permission::KautionenSchaeden,
            self::SubrentalReturnsDue,
            self::Overbookings => Permission::Fremdanmietungen,
            self::IncomeExpense => Permission::Administration,
        };
    }

    /**
     * Further permissions that each also unlock this area (any one of
     * requiredPermission() and these is enough).
     *
     * @return Permission[]
     */
    public function alternativePermissions(): array
    {
        return match ($this) {
            self::Overbookings => [Permission::Artikelverwaltung, Permission::AusgabeRuecknahme],
            default => [],
        };
    }

    /** Areas that are left out of the start page while their count is 0. */
    public function hiddenWhenEmpty(): bool
    {
        return $this === self::AccessoryReturnsOverdue;
    }

    /** Alle Bereiche in fester, sinnvoller Anzeigereihenfolge. */
    public static function all(): array
    {
        return [
            self::UpcomingRentals,
            self::OpenOffers,
            self::OpenOrderConfirmations,
            self::UnpaidInvoices,
            self::OverdueInvoices,
            self::OpenPurchaseOrders,
            self::ReceiptInbox,
            self::OpenRma,
            self::RoutineMaintenanceDue,
            self::DamagesToAssess,
            self::AccessoryReturnsOverdue,
            self::DepositsToRefund,
            self::SubrentalReturnsDue,
            self::Overbookings,
            self::IncomeExpense,
        ];
    }
}
