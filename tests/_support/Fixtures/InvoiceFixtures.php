<?php

declare(strict_types=1);

namespace Tests\Support\Fixtures;

use App\Application\Invoice\Query\InvoiceDetail;
use App\Application\Invoice\Query\InvoiceItemWithArticle;
use App\Application\Invoice\Query\InvoiceLaborItemWithArticle;
use App\Domain\Article\Article;
use App\Domain\Customer\Customer;
use App\Domain\Customer\CustomerType;
use App\Domain\Invoice\Invoice;
use App\Domain\Invoice\InvoiceFreeTextItem;
use App\Domain\Invoice\InvoiceItem;
use App\Domain\Invoice\InvoiceLaborItem;
use App\Domain\Invoice\InvoiceStatus;
use App\Domain\LaborTime\LaborTimeArticle;
use App\Domain\Settings\BankAccount;
use App\Domain\Settings\CompanySettings;
use App\Domain\Settings\InvoiceSettings;
use App\Domain\Settings\PaymentMethod;
use DateTimeImmutable;

/** Sample invoice (company, settings, detail) for PDF and e-invoice tests. */
trait InvoiceFixtures
{
    protected function settings(bool $zugferd = true, bool $smallBusiness = false): InvoiceSettings
    {
        return new InvoiceSettings(
            isSmallBusiness: $smallBusiness,
            vatRatePercent: '19.00',
            taxNumber: '241/123/45678',
            vatId: 'DE123456789',
            paymentTermDays: 14,
            bankName: null,
            iban: null,
            bic: null,
            registerCourt: 'Amtsgericht Nürnberg',
            registerNumber: 'HRB 12345',
            zugferdEnabled: $zugferd,
        );
    }

    protected function company(): CompanySettings
    {
        return new CompanySettings(
            name: 'Licht & Ton Verleih GmbH',
            street: 'Hauptstraße 1',
            postalCode: '90402',
            city: 'Nürnberg',
            country: 'Deutschland',
            logoFilename: null,
            phone: '0911 123456',
            email: 'info@example.org',
        );
    }

    protected function detail(bool $finalized = true, bool $smallBusiness = false, int $depositOffsetCents = 0): InvoiceDetail
    {
        $now = new DateTimeImmutable('2026-12-01 10:00:00');
        $invoice = new Invoice(
            id: 'inv-1',
            customerId: 'cust-1',
            eventLocation: 'Stadthalle',
            venueId: null,
            startDate: new DateTimeImmutable('2026-11-20'),
            endDate: new DateTimeImmutable('2026-11-22'),
            invoiceNumber: $finalized ? 'RE-2026-0042' : null,
            invoiceDate: $finalized ? new DateTimeImmutable('2026-12-01') : null,
            dueDate: $finalized ? new DateTimeImmutable('2026-12-15') : null,
            buyerReference: 'PO-778',
            status: $finalized ? InvoiceStatus::Sent : InvoiceStatus::Draft,
            isSmallBusiness: $finalized ? $smallBusiness : null,
            vatRatePercent: $finalized ? '19.00' : null,
            paidAt: null,
            note: null,
            sourceOfferId: null,
            sourceRentalId: null,
            createdAt: $now,
            updatedAt: $now,
            accessoryFlatRateEnabled: true,
            accessoryFlatRatePercent: '10.00',
            discountType: 'fixed',
            discountValue: '15.00',
            shippingAmount: '9.90',
        );
        $customer = new Customer(
            id: 'cust-1',
            customerNumber: 'K-1001',
            type: CustomerType::Geschaeftlich,
            companyName: 'Event Müller GmbH',
            firstName: 'Erika',
            lastName: 'Müller',
            street: 'Marktplatz 5',
            addressLine2: null,
            postalCode: '91054',
            city: 'Erlangen',
            phone: null,
            email: 'buchhaltung@example.com',
            telegramChatId: null,
            createdAt: $now,
            updatedAt: $now,
        );
        $article = static fn (string $id, string $name) => new Article($id, $name, null, null, null, null, null, null, null, false, null, null, null, null, false, true, true, '10.00', $now, $now);

        return new InvoiceDetail(
            invoice: $invoice,
            customer: $customer,
            items: [
                new InvoiceItemWithArticle(new InvoiceItem('it-1', 'inv-1', 'art-1', 2, '45.50', 'inkl. Stativ'), $article('art-1', 'Aktivlautsprecher')),
                new InvoiceItemWithArticle(new InvoiceItem('it-2', 'inv-1', 'art-2', 4, '12.00', null), $article('art-2', 'LED-Scheinwerfer')),
                new InvoiceItemWithArticle(new InvoiceItem('it-3', 'inv-1', 'art-3', 1, '19.99', null, isRentalItem: false), $article('art-3', 'Gaffa-Tape (Verkauf)')),
            ],
            laborItems: [
                new InvoiceLaborItemWithArticle(new InvoiceLaborItem('lab-1', 'inv-1', 'lta-1', null, '3.5', '48.00'), new LaborTimeArticle('lta-1', 'Techniker', '48.00', $now, $now), null),
            ],
            freeTextItems: [new InvoiceFreeTextItem('ft-1', 'inv-1', 'Aufbau-Service', '1', '30.00')],
            paymentMethod: new PaymentMethod('pm-1', 'Überweisung', 14, null, true, $now, $now),
            bankAccount: new BankAccount('ba-1', 'Geschäftskonto', null, 'Sparkasse', 'DE02120300000000202051', 'BYLADEM1001', true, $now, $now),
            depositOffsetCents: $depositOffsetCents,
        );
    }
}
