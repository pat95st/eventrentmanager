<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Controllers;

use App\Application\Dashboard\DashboardTileCatalog;
use App\Application\OrderConfirmation\Query\ListOrderConfirmations;
use App\Application\OrderConfirmation\Query\OrderConfirmationListEntry;
use App\Application\Offer\Query\ListOffers;
use App\Application\Offer\Query\OfferListEntry;
use App\Application\Purchase\Query\ListPurchaseOrders;
use App\Application\Purchase\Query\PurchaseOrderListEntry;
use App\Application\Query\QueryBus;
use App\Application\Reporting\Query\GetIncomeExpenseOverview;
use App\Application\Rma\Query\ListRmas;
use App\Application\Statistics\Query\GetStatistic;
use App\Domain\Customer\CustomerRepositoryInterface;
use App\Domain\Dashboard\DashboardLayout;
use App\Domain\Dashboard\DashboardWidget;
use App\Domain\Invoice\InvoiceRepositoryInterface;
use App\Domain\Offer\OfferStatus;
use App\Domain\OrderConfirmation\OrderConfirmationStatus;
use App\Domain\Purchase\PurchaseOrderStatus;
use App\Domain\Rental\RentalRepositoryInterface;
use App\Domain\Rma\RmaStatus;
use App\Infrastructure\Http\Auth\CurrentUser;
use App\Infrastructure\Http\ReceiptInboxBadge;
use App\Infrastructure\Http\Request;
use App\Infrastructure\Http\View;
use DateTimeImmutable;

use function App\Infrastructure\Http\t;

/**
 * Startseite ("/"): Dashboard aus Kacheln, die jeder Benutzer unter
 * /profil/dashboard selbst anordnet (siehe App\Application\Dashboard\
 * DashboardTileCatalog und App\Domain\Dashboard\DashboardLayout). Jeder Bereich
 * wird hier bewusst über die bereits bestehenden, fachlichen Queries/
 * Repository-Methoden der jeweiligen Module zusammengestellt (kein neuer
 * SQL-Code), analog zum Muster in anderen Controllern, die mehrere Quellen
 * für eine Seite zusammenführen (siehe z. B. InvoiceController::renderForm()).
 */
final class DashboardController
{
    /** Je Listen-Bereich höchstens so viele Einträge, der Rest wird nur noch über den Zähler sichtbar ("12 weitere, siehe Liste"). */
    private const int MAX_ITEMS_PER_WIDGET = 5;

    public function __construct(
        private readonly QueryBus $queries,
        private readonly RentalRepositoryInterface $rentals,
        private readonly InvoiceRepositoryInterface $invoices,
        private readonly CustomerRepositoryInterface $customers,
        private readonly ?\App\Domain\Audit\AuditLogRepositoryInterface $auditLog = null,
        private readonly ?\App\Application\Overbooking\OverbookingOverviewService $overbookings = null,
    ) {
    }

    public function index(Request $request): void
    {
        $user = CurrentUser::get();
        $tiles = $user !== null ? DashboardTileCatalog::permittedFor($user) : [];
        $layout = $user !== null ? DashboardTileCatalog::layoutFor($user) : DashboardLayout::fromZones([]);

        // Daten je Kachel. layoutFor() liefert nur Kacheln, die der Benutzer
        // sehen darf – für alle anderen wird hier gar nichts abgefragt.
        $zones = [];
        $sections = [];
        $charts = [];
        $schedule = [];
        foreach ($layout->zones() as $zone => $keys) {
            $zones[$zone] = [];
            foreach ($keys as $key) {
                $tile = $tiles[$key];
                if ($tile->statistic !== null) {
                    // Eine fehlerhafte Statistik soll die Startseite nicht unbrauchbar machen.
                    try {
                        $charts[$key] = $this->queries->ask(new GetStatistic($tile->statistic));
                    } catch (\Throwable $e) {
                        error_log('Dashboard-Statistik ' . $tile->statistic->value . ': ' . $e->getMessage());

                        continue;
                    }
                } elseif ($tile->widget === DashboardWidget::UpcomingRentals) {
                    $schedule = $this->warehouseSchedule();
                } elseif ($tile->widget !== null) {
                    // A failing widget (e.g. a pending migration) must not make the
                    // start page - and with it the login redirect - unusable.
                    try {
                        $sections[$key] = $this->buildSection($tile->widget);
                        if ($tile->widget->hiddenWhenEmpty() && $sections[$key]['count'] === 0) {
                            unset($sections[$key]);

                            continue;
                        }
                    } catch (\Throwable $e) {
                        error_log('Dashboard-Widget ' . $tile->widget->value . ': ' . $e->getMessage());

                        continue;
                    }
                }
                $zones[$zone][] = $tile;
            }
        }

        echo View::page('dashboard/index', [
            'zones' => $zones,
            'sections' => $sections,
            'charts' => $charts,
            'schedule' => $schedule,
            'auditAlert' => $this->auditAlert($user),
        ], activeNav: 'dashboard', title: t('dashboard.title'));
    }

    /**
     * Newest hash chain check of the audit log if it failed (decision F22),
     * for users with the permission "Änderungsprotokoll einsehen".
     */
    private function auditAlert(?\App\Domain\User\User $user): ?\App\Domain\Audit\AuditCheckResult
    {
        if ($this->auditLog === null || $user === null || !$user->has(\App\Domain\User\Permission::Aenderungsprotokoll)) {
            return null;
        }
        try {
            $check = $this->auditLog->latestCheck();
        } catch (\Throwable $e) {
            error_log('Dashboard audit log check: ' . $e->getMessage());

            return null;
        }

        return $check !== null && !$check->ok ? $check : null;
    }

    /**
     * Liefert eine für die View einheitliche Datenstruktur je Bereich:
     * ['count' => int, 'items' => array<array{label: string, sub: string, href: ?string}>, 'href' => string].
     * $count kann größer als count($items) sein (siehe MAX_ITEMS_PER_WIDGET).
     *
     * @return array{count: int, items: array<int, array{label: string, sub: string, href: ?string}>, href: string}
     */
    private function buildSection(DashboardWidget $widget): array
    {
        return match ($widget) {
            DashboardWidget::UpcomingRentals => throw new \LogicException('Der Lagerplan wird über warehouseSchedule() aufgebaut.'),
            DashboardWidget::OpenOffers => $this->openOffers(),
            DashboardWidget::OpenOrderConfirmations => $this->openOrderConfirmations(),
            DashboardWidget::UnpaidInvoices => $this->unpaidInvoices(),
            DashboardWidget::OverdueInvoices => $this->overdueInvoices(),
            DashboardWidget::OpenPurchaseOrders => $this->openPurchaseOrders(),
            DashboardWidget::ReceiptInbox => $this->receiptInbox(),
            DashboardWidget::OpenRma => $this->openRma(),
            DashboardWidget::RoutineMaintenanceDue => $this->routineMaintenanceDue(),
            DashboardWidget::DamagesToAssess => $this->damagesToAssess(),
            DashboardWidget::AccessoryReturnsOverdue => $this->accessoryReturnsOverdue(),
            DashboardWidget::DepositsToRefund => $this->depositsToRefund(),
            DashboardWidget::SubrentalReturnsDue => $this->subrentalReturnsDue(),
            DashboardWidget::Overbookings => $this->overbookings(),
            DashboardWidget::IncomeExpense => $this->incomeExpense(),
        };
    }

    /**
     * Lagerplan für die Startseite: Ausgaben und Rückgaben der nächsten 14
     * Tage, nach Tag gruppiert. Ausgabe = Ausgabetermin (pickupAt), sonst
     * Startdatum; Rückgabe = Rücklieferungstermin (returnAt), sonst Enddatum.
     * Heute steht immer als erster Tag drin (auch ohne Termine), damit die
     * Liste klar sagt „heute ist nichts zu tun“.
     *
     * @return list<array{date: DateTimeImmutable, isToday: bool, events: list<array{kind: string, time: ?string, name: string, customer: string, location: string, href: string}>}>
     */
    private function warehouseSchedule(): array
    {
        $today = new DateTimeImmutable('today');
        $lastDay = $today->modify('+13 days');
        $days = [$today->format('Y-m-d') => []];

        foreach ($this->rentals->findOverlapping($today, $lastDay) as $rental) {
            $customer = $this->customerLabel($rental->customerId, null);
            $moments = [
                'out' => $rental->pickupAt ?? $rental->startDate,
                'in' => $rental->returnAt ?? $rental->endDate,
            ];
            foreach ($moments as $kind => $moment) {
                $day = $moment->setTime(0, 0);
                if ($day < $today || $day > $lastDay) {
                    continue;
                }
                $hasTime = ($kind === 'out' ? $rental->pickupAt : $rental->returnAt) !== null;
                $days[$day->format('Y-m-d')][] = [
                    'kind' => $kind,
                    'time' => $hasTime ? $moment->format('H:i') : null,
                    'name' => $rental->eventName,
                    'customer' => $customer,
                    'location' => $rental->eventLocation ?? '',
                    'href' => '/veranstaltungen/' . $rental->id,
                ];
            }
        }

        ksort($days);
        $schedule = [];
        foreach ($days as $key => $events) {
            // Innerhalb eines Tages: Rückgaben vor Ausgaben (Material kommt
            // zuerst rein), dann nach Uhrzeit.
            usort($events, fn (array $a, array $b) => [$a['kind'] === 'out', $a['time'] ?? ''] <=> [$b['kind'] === 'out', $b['time'] ?? '']);
            $schedule[] = [
                'date' => new DateTimeImmutable($key),
                'isToday' => $key === $today->format('Y-m-d'),
                'events' => $events,
            ];
        }

        return $schedule;
    }

    private function openOffers(): array
    {
        $result = $this->queries->ask(new ListOffers(status: OfferStatus::Sent, page: 1, pageSize: self::MAX_ITEMS_PER_WIDGET));

        $items = [];
        foreach ($result->items as $entry) {
            assert($entry instanceof OfferListEntry);
            $offer = $entry->offer;
            $items[] = [
                'label' => $this->customerLabel($offer->customerId, $offer->eventLocation),
                // Zeitraum optional (siehe Migration 102).
                'sub' => $offer->offerNumber . ' · ' . ($offer->startDate !== null && $offer->endDate !== null
                    ? $offer->startDate->format('d.m.Y') . ' – ' . $offer->endDate->format('d.m.Y')
                    : 'kein Zeitraum'),
                'href' => '/angebote/' . $offer->id,
            ];
        }

        return ['count' => $result->totalCount, 'items' => $items, 'href' => '/angebote?status=' . OfferStatus::Sent->value];
    }

    private function openOrderConfirmations(): array
    {
        $result = $this->queries->ask(new ListOrderConfirmations(status: OrderConfirmationStatus::Sent, page: 1, pageSize: self::MAX_ITEMS_PER_WIDGET));

        $items = [];
        foreach ($result->items as $entry) {
            assert($entry instanceof OrderConfirmationListEntry);
            $orderConfirmation = $entry->orderConfirmation;
            $items[] = [
                'label' => $this->customerLabel($orderConfirmation->customerId, $orderConfirmation->eventLocation),
                // Zeitraum optional (siehe Migration 102).
                'sub' => $orderConfirmation->orderConfirmationNumber . ' · ' . ($orderConfirmation->startDate !== null && $orderConfirmation->endDate !== null
                    ? $orderConfirmation->startDate->format('d.m.Y') . ' – ' . $orderConfirmation->endDate->format('d.m.Y')
                    : 'kein Zeitraum'),
                'href' => '/auftragsbestaetigungen/' . $orderConfirmation->id,
            ];
        }

        return ['count' => $result->totalCount, 'items' => $items, 'href' => '/auftragsbestaetigungen?status=' . OrderConfirmationStatus::Sent->value];
    }

    private function unpaidInvoices(): array
    {
        $invoices = $this->invoices->findSentUnpaid();

        $items = [];
        foreach (array_slice($invoices, 0, self::MAX_ITEMS_PER_WIDGET) as $invoice) {
            $items[] = [
                'label' => $this->customerLabel($invoice->customerId, $invoice->eventLocation),
                'sub' => ($invoice->invoiceNumber ?? '–') . ($invoice->dueDate !== null ? ' · fällig ' . $invoice->dueDate->format('d.m.Y') : ''),
                'href' => '/rechnungen/' . $invoice->id,
            ];
        }

        return ['count' => count($invoices), 'items' => $items, 'href' => '/rechnungen?status=sent'];
    }

    private function overdueInvoices(): array
    {
        $invoices = $this->invoices->findOverdue();
        $today = new DateTimeImmutable('today');

        $items = [];
        foreach (array_slice($invoices, 0, self::MAX_ITEMS_PER_WIDGET) as $invoice) {
            $daysOverdue = $invoice->dueDate !== null ? $today->diff($invoice->dueDate)->days : null;
            $items[] = [
                'label' => $this->customerLabel($invoice->customerId, $invoice->eventLocation),
                'sub' => ($invoice->invoiceNumber ?? '–') . ($daysOverdue !== null ? ' · ' . $daysOverdue . ' Tage überfällig' : ''),
                'href' => '/rechnungen/' . $invoice->id,
            ];
        }

        return ['count' => count($invoices), 'items' => $items, 'href' => '/rechnungen?status=sent'];
    }

    private function openPurchaseOrders(): array
    {
        $result = $this->queries->ask(new ListPurchaseOrders(status: PurchaseOrderStatus::Ordered, page: 1, pageSize: self::MAX_ITEMS_PER_WIDGET));

        $items = [];
        foreach ($result->items as $entry) {
            // ListPurchaseOrders yields PurchaseOrderListEntry (order + resolved supplier), not PurchaseOrder.
            assert($entry instanceof PurchaseOrderListEntry);
            $purchaseOrder = $entry->order;
            $items[] = [
                'label' => $entry->supplier?->name ?? 'Unbekannter Lieferant',
                'sub' => $purchaseOrder->orderedAt !== null ? 'Bestellt am ' . $purchaseOrder->orderedAt->format('d.m.Y') : '',
                'href' => '/bestellungen/' . $purchaseOrder->id,
            ];
        }

        return ['count' => $result->totalCount, 'items' => $items, 'href' => '/bestellungen?status=' . PurchaseOrderStatus::Ordered->value];
    }

    private function receiptInbox(): array
    {
        return ['count' => ReceiptInboxBadge::pendingCount(), 'items' => [], 'href' => '/belege'];
    }

    private function openRma(): array
    {
        $entries = array_values(array_filter(
            $this->queries->ask(new ListRmas()),
            static fn ($entry) => $entry->rma->status() !== RmaStatus::Abgeschlossen,
        ));

        $items = [];
        foreach (array_slice($entries, 0, self::MAX_ITEMS_PER_WIDGET) as $entry) {
            $items[] = [
                'label' => \App\Domain\Article\ArticleDisplayName::of($entry->article, $entry->manufacturer),
                'sub' => $entry->inventoryNumber->number . ' · ' . $entry->rma->status()->label(),
                'href' => '/rma',
            ];
        }

        return ['count' => count($entries), 'items' => $items, 'href' => '/rma'];
    }

    /** Routine maintenance (migration 208): due, in progress and due soon. */
    private function routineMaintenanceDue(): array
    {
        $rows = \App\Infrastructure\Http\RoutineMaintenanceLookup::attention();
        $items = [];
        foreach (array_slice($rows, 0, self::MAX_ITEMS_PER_WIDGET) as $row) {
            $items[] = [
                'label' => $row['number'] . ' · ' . $row['state']->template->name,
                'sub' => $row['state']->status()->label() . ' · ' . $row['state']->progress->describe(),
                'href' => '/inventurnummern/' . $row['inventoryNumberId'] . '/routine-wartungen',
            ];
        }

        return ['count' => count($rows), 'items' => $items, 'href' => '/routine-wartungen'];
    }

    /** Damages (migration 192) in status "gemeldet". */
    private function damagesToAssess(): array
    {
        $result = $this->queries->ask(new \App\Application\Damage\Query\ListDamages(
            new \App\Domain\Damage\DamageFilter(status: \App\Domain\Damage\DamageStatus::Gemeldet),
            1,
            self::MAX_ITEMS_PER_WIDGET,
        ));
        $items = [];
        foreach ($result->entries as $entry) {
            $items[] = [
                'label' => $entry->damage->title,
                'sub' => implode(' · ', array_filter([$entry->inventoryNumber, $entry->rentalName ?? 'intern', $entry->damage->reportedAt->format('d.m.Y')])),
                'href' => '/schaeden/' . $entry->damage->id,
            ];
        }

        return ['count' => $result->total, 'items' => $items, 'href' => '/schaeden?status=gemeldet'];
    }

    /** Missing accessories (migration 209): provisional damages whose deadline for the late delivery has passed. */
    private function accessoryReturnsOverdue(): array
    {
        $result = $this->queries->ask(new \App\Application\Damage\Query\ListDamages(
            new \App\Domain\Damage\DamageFilter(returnOverdueOn: new DateTimeImmutable('today')),
            1,
            self::MAX_ITEMS_PER_WIDGET,
        ));
        $items = [];
        foreach ($result->entries as $entry) {
            $items[] = [
                'label' => $entry->damage->title,
                'sub' => implode(' · ', array_filter([
                    $entry->rentalName,
                    $entry->customerName,
                    'Frist ' . ($entry->damage->accessoryReturnDeadline?->format('d.m.Y') ?? ''),
                ])),
                'href' => '/schaeden/' . $entry->damage->id,
            ];
        }

        return ['count' => $result->total, 'items' => $items, 'href' => '/schaeden?status=nachlieferung-ueberfaellig'];
    }

    /** Deposits (migration 194) whose material is back but that still hold money. */
    private function depositsToRefund(): array
    {
        $overviews = $this->queries->ask(new \App\Application\Deposit\Query\ListDeposits(\App\Application\Deposit\DepositStatus::ToRefund->value));
        $items = [];
        foreach (array_slice($overviews, 0, self::MAX_ITEMS_PER_WIDGET) as $overview) {
            $items[] = [
                'label' => $overview->rental->eventName,
                'sub' => $overview->formattedSecured() . ' · ' . $overview->rental->endDate->format('d.m.Y'),
                'href' => '/veranstaltungen/' . $overview->rental->id . '/kaution',
            ];
        }

        return ['count' => count($overviews), 'items' => $items, 'href' => '/kautionen?status=to_refund'];
    }

    /** Subrentals (migration 199): returns to suppliers due soon or overdue. */
    private function subrentalReturnsDue(): array
    {
        $entries = $this->queries->ask(new \App\Application\Subrental\Query\ListSubrentalReturnsDue());
        $now = new DateTimeImmutable();
        $items = [];
        foreach (array_slice($entries, 0, self::MAX_ITEMS_PER_WIDGET) as $entry) {
            $overdue = $entry->subrental->isReturnOverdue($now);
            $items[] = [
                'label' => $entry->subrental->subrentalNumber . ' · ' . $entry->supplierName(),
                'sub' => ($overdue ? 'Überfällig seit ' : 'Rückgabe bis ') . $entry->subrental->returnDueAt->format('d.m.Y H:i')
                    . ($entry->rental !== null ? ' · ' . $entry->rental->eventName : ''),
                'href' => '/fremdanmietungen/' . $entry->subrental->id,
            ];
        }

        return ['count' => count($entries), 'items' => $items, 'href' => '/fremdanmietungen?faellig=1'];
    }

    /** Overbooked events of the next 90 days (overbooking overview). */
    private function overbookings(): array
    {
        if ($this->overbookings === null) {
            return ['count' => 0, 'items' => [], 'href' => '/ueberbuchungen'];
        }
        $today = new DateTimeImmutable('today');
        $summary = $this->overbookings->summary($today, $today->modify('+' . (\App\Application\Overbooking\OverbookingOverviewService::DEFAULT_HORIZON_DAYS - 1) . ' days'));
        $items = [];
        if ($summary['next'] !== null) {
            $next = $summary['next'];
            $items[] = [
                'label' => 'Nächste: ' . $next->eventName,
                'sub' => $next->startDate->format('d.m.Y') . ($next->endDate != $next->startDate ? ' – ' . $next->endDate->format('d.m.Y') : '')
                    . ' · ' . $this->customerLabel($next->customerId, null),
                'href' => '/ueberbuchungen#rental-' . rawurlencode($next->id),
            ];
        }

        return ['count' => $summary['count'], 'items' => $items, 'href' => '/ueberbuchungen'];
    }

    private function incomeExpense(): array
    {
        $now = new DateTimeImmutable();
        $overview = $this->queries->ask(new GetIncomeExpenseOverview((int) $now->format('Y')));
        $currentMonth = $overview->months[((int) $now->format('n')) - 1];

        $items = [[
            'label' => 'Einnahmen: ' . number_format($currentMonth->income, 2, ',', '.') . ' €',
            'sub' => 'Ausgaben: ' . number_format($currentMonth->expense, 2, ',', '.') . ' € · Saldo: ' . number_format($currentMonth->saldo(), 2, ',', '.') . ' €',
            'href' => null,
        ]];

        return ['count' => 0, 'items' => $items, 'href' => '/berichte/einnahmen-ausgaben'];
    }

    private function customerLabel(?string $customerId, ?string $fallback): string
    {
        if ($customerId !== null) {
            $customer = $this->customers->findById($customerId);
            if ($customer !== null) {
                return $customer->displayName();
            }
        }

        return $fallback !== null && $fallback !== '' ? $fallback : '–';
    }
}
