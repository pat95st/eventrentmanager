<?php

declare(strict_types=1);

namespace Tests\Unit\Application\Deposit;

use App\Application\Deposit\Command\ConfirmDepositOnlinePayment;
use App\Application\Deposit\Command\ConfirmDepositOnlinePaymentHandler;
use App\Application\Deposit\Command\CreateDepositPaymentLink;
use App\Application\Deposit\Command\CreateDepositPaymentLinkHandler;
use App\Application\Deposit\Command\OffsetDeposit;
use App\Application\Deposit\Command\OffsetDepositHandler;
use App\Application\Deposit\Command\RecordDepositTransaction;
use App\Application\Deposit\Command\RecordDepositTransactionHandler;
use App\Application\Deposit\Command\RefundDepositOnlinePayment;
use App\Application\Deposit\Command\RefundDepositOnlinePaymentHandler;
use App\Application\Deposit\Command\ReverseDepositTransaction;
use App\Application\Deposit\Command\ReverseDepositTransactionHandler;
use App\Application\Deposit\Command\SetDepositAmount;
use App\Application\Deposit\Command\SetDepositAmountHandler;
use App\Application\Deposit\Command\StartDepositOnlinePayment;
use App\Application\Deposit\Command\StartDepositOnlinePaymentHandler;
use App\Application\Deposit\DepositCalculator;
use App\Application\Deposit\DepositGatewayResult;
use App\Application\Deposit\DepositIssueGate;
use App\Application\Deposit\DepositPaymentGatewayRegistry;
use App\Application\Deposit\DepositService;
use App\Application\Deposit\DepositSource;
use App\Application\Deposit\DepositStatus;
use App\Application\Deposit\DepositUrlBuilder;
use App\Domain\Customer\Customer;
use App\Domain\Customer\CustomerType;
use App\Domain\Deposit\CustomerDepositMode;
use App\Domain\Deposit\CustomerDepositSetting;
use App\Domain\Deposit\DepositIssuePolicy;
use App\Domain\Deposit\DepositOnlinePaymentStatus;
use App\Domain\Deposit\DepositSettings;
use App\Domain\Deposit\DepositTransactionType;
use App\Domain\Deposit\DepositTypeRule;
use App\Domain\Exception\ValidationException;
use App\Domain\Invoice\Invoice;
use App\Domain\Invoice\InvoiceKind;
use App\Domain\Invoice\InvoiceStatus;
use App\Domain\OnlinePayment\OnlinePaymentProvider;
use App\Domain\OnlinePayment\OnlinePaymentSettings;
use App\Domain\Rental\Rental;
use App\Domain\Rental\RentalIssuedItem;
use App\Domain\Rental\RentalItem;
use App\Domain\Settings\IntegrationBaseSettings;
use App\Domain\Settings\IntegrationBaseSettingsRepositoryInterface;
use Codeception\Test\Unit;
use DateTimeImmutable;
use Tests\Support\Fakes\FakeDepositPaymentGateway;
use Tests\Support\Fakes\FakePayableInvoiceLookup;
use Tests\Support\Fakes\InMemoryArticleDepositRepository;
use Tests\Support\Fakes\InMemoryCompanySettingsRepository;
use Tests\Support\Fakes\InMemoryCustomerDepositRepository;
use Tests\Support\Fakes\InMemoryCustomerRepository;
use Tests\Support\Fakes\InMemoryDepositOnlinePaymentRepository;
use Tests\Support\Fakes\InMemoryDepositRepository;
use Tests\Support\Fakes\InMemoryDepositSettingsRepository;
use Tests\Support\Fakes\InMemoryDepositTransactionRepository;
use Tests\Support\Fakes\InMemoryInvoiceRepository;
use Tests\Support\Fakes\InMemoryOnlinePaymentSettingsRepository;
use Tests\Support\Fakes\InMemoryRentalIssuedItemRepository;
use Tests\Support\Fakes\InMemoryRentalItemRepository;
use Tests\Support\Fakes\InMemoryRentalRepository;

/** Deposits (migration 193): amount rules, ledger, offset, online deposits, issue gate. */
final class DepositModuleTest extends Unit
{
    private InMemoryDepositSettingsRepository $settings;
    private InMemoryCustomerRepository $customers;
    private InMemoryCustomerDepositRepository $customerDeposits;
    private InMemoryArticleDepositRepository $articleDeposits;
    private InMemoryDepositRepository $deposits;
    private InMemoryDepositTransactionRepository $transactions;
    private InMemoryDepositOnlinePaymentRepository $onlinePayments;
    private InMemoryRentalRepository $rentals;
    private InMemoryRentalItemRepository $rentalItems;
    private InMemoryRentalIssuedItemRepository $issuedItems;
    private InMemoryInvoiceRepository $invoices;
    private FakePayableInvoiceLookup $payable;
    private InMemoryOnlinePaymentSettingsRepository $onlineSettings;
    private FakeDepositPaymentGateway $paypal;
    private FakeDepositPaymentGateway $sumup;
    private DepositCalculator $calculator;
    private DepositService $service;

    protected function _before(): void
    {
        $this->settings = new InMemoryDepositSettingsRepository();
        $this->customers = new InMemoryCustomerRepository();
        $this->customerDeposits = new InMemoryCustomerDepositRepository();
        $this->articleDeposits = new InMemoryArticleDepositRepository();
        $this->deposits = new InMemoryDepositRepository();
        $this->transactions = new InMemoryDepositTransactionRepository();
        $this->onlinePayments = new InMemoryDepositOnlinePaymentRepository();
        $this->rentals = new InMemoryRentalRepository();
        $this->rentalItems = new InMemoryRentalItemRepository();
        $this->issuedItems = new InMemoryRentalIssuedItemRepository();
        $this->invoices = new InMemoryInvoiceRepository();
        $this->payable = new FakePayableInvoiceLookup($this->invoices);
        $this->onlineSettings = new InMemoryOnlinePaymentSettingsRepository(new OnlinePaymentSettings(
            paypalEnabled: true,
            paypalClientId: 'id',
            paypalClientSecret: 'secret',
            sumupEnabled: true,
            sumupApiKey: 'key',
            sumupMerchantCode: 'M1',
        ));
        $this->paypal = new FakeDepositPaymentGateway(OnlinePaymentProvider::PayPal);
        $this->sumup = new FakeDepositPaymentGateway(OnlinePaymentProvider::SumUp);
        $this->calculator = new DepositCalculator($this->settings, $this->customers, $this->customerDeposits, $this->articleDeposits, $this->deposits, $this->rentalItems);
        $this->service = new DepositService($this->calculator, $this->deposits, $this->transactions, $this->onlinePayments, $this->issuedItems);

        $now = new DateTimeImmutable('2026-12-01');
        $this->customers->save($this->customer('c1', CustomerType::Privat));
        $this->customers->save($this->customer('c2', CustomerType::Geschaeftlich));
        $this->rentals->save(new Rental('r1', 'c1', new DateTimeImmutable('2026-12-10'), new DateTimeImmutable('2026-12-12'), 'Stadtfest', null, null, 3, $now, $now));
        $this->rentalItems->save(new RentalItem('ri1', 'r1', 'a1', 2, false, $now, $now));
        $this->rentalItems->save(new RentalItem('ri2', 'r1', 'a2', 3, false, $now, $now));
        $this->articleDeposits->amounts = ['a1' => '100.00', 'a2' => '15.00'];
    }

    // --- amount -----------------------------------------------------------

    public function testArticleDepositsAreSummedForPrivateCustomers(): void
    {
        $requirement = $this->calculator->forRental($this->rental());

        self::assertSame(24500, $requirement->cents); // 2 × 100 + 3 × 15
        self::assertSame(DepositSource::Articles, $requirement->source);
    }

    public function testRoundingAndLimitsOfTheCustomerTypeApply(): void
    {
        $this->settings->settings = new DepositSettings(privateRule: new DepositTypeRule(true, rounding: '50.00', maxAmount: '280.00'));
        self::assertSame(25000, $this->calculator->forRental($this->rental())->cents);

        $this->settings->settings = new DepositSettings(privateRule: new DepositTypeRule(true, rounding: '100.00', maxAmount: '280.00'));
        self::assertSame(28000, $this->calculator->forRental($this->rental())->cents);

        $this->settings->settings = new DepositSettings(privateRule: new DepositTypeRule(true, minAmount: '500.00'));
        self::assertSame(50000, $this->calculator->forRental($this->rental())->cents);
    }

    public function testBusinessCustomersNeedNoDepositByDefault(): void
    {
        $requirement = $this->calculator->forItems('c2', ['a1' => 2]);

        self::assertFalse($requirement->isRequired());
        self::assertSame(DepositSource::NotRequired, $requirement->source);
    }

    public function testFlatAmountOfTheCustomerTypeReplacesTheArticleSum(): void
    {
        $this->settings->settings = new DepositSettings(businessRule: new DepositTypeRule(true, fixedAmount: '400.00'));

        $requirement = $this->calculator->forItems('c2', ['a1' => 1]);

        self::assertSame(40000, $requirement->cents);
        self::assertSame(DepositSource::CustomerType, $requirement->source);
    }

    public function testCustomerSettingWinsOverTheTypeRule(): void
    {
        $this->customerDeposits->save('c1', new CustomerDepositSetting(CustomerDepositMode::None));
        self::assertFalse($this->calculator->forRental($this->rental())->isRequired());

        $this->customerDeposits->save('c2', new CustomerDepositSetting(CustomerDepositMode::Fixed, '75.00'));
        $requirement = $this->calculator->forItems('c2', ['a1' => 1]);
        self::assertSame(7500, $requirement->cents);
        self::assertSame(DepositSource::Customer, $requirement->source);
    }

    public function testManualAmountWinsOverEverything(): void
    {
        $this->customerDeposits->save('c1', new CustomerDepositSetting(CustomerDepositMode::None));
        (new SetDepositAmountHandler($this->rentals, $this->deposits, $this->service))->handle(new SetDepositAmount('r1', '123,45', 'Stammkunde'));

        $requirement = $this->calculator->forRental($this->rental());

        self::assertSame(12345, $requirement->cents);
        self::assertSame(DepositSource::Manual, $requirement->source);
        self::assertSame('Stammkunde', $this->deposits->findByRental('r1')?->overrideReason);
    }

    public function testDisabledDepositsRequireNothing(): void
    {
        $this->settings->settings = new DepositSettings(enabled: false);

        self::assertSame(DepositSource::Disabled, $this->calculator->forRental($this->rental())->source);
        self::assertSame(DepositStatus::None, $this->service->overview($this->rental())->status());
    }

    // --- ledger -----------------------------------------------------------

    public function testCollectingAndRefundingUpdatesTheStatus(): void
    {
        $this->record('collected', '100,00');
        self::assertSame(DepositStatus::Partial, $this->service->overview($this->rental())->status());

        $this->record('collected', '145,00', 'ueberweisung');
        $overview = $this->service->overview($this->rental());
        self::assertSame(DepositStatus::Secured, $overview->status());
        self::assertSame(0, $overview->outstandingCents());

        $this->issuedItems->save(new RentalIssuedItem('i1', 'r1', 'a1', 'u1', new DateTimeImmutable(), returnedAt: new DateTimeImmutable()));
        self::assertSame(DepositStatus::ToRefund, $this->service->overview($this->rental())->status());

        $this->record('refunded', '245,00');
        self::assertSame(DepositStatus::Settled, $this->service->overview($this->rental())->status());
    }

    public function testRefundCannotExceedTheCollectedAmount(): void
    {
        $this->record('collected', '50,00');

        $this->expectException(ValidationException::class);
        $this->record('refunded', '50,01');
    }

    public function testOnlyManualMethodsCanBeRecorded(): void
    {
        $this->expectException(ValidationException::class);
        $this->record('collected', '50,00', 'paypal');
    }

    public function testReversalCancelsAnEntry(): void
    {
        $id = $this->record('collected', '80,00');

        $this->reverseHandler()->handle(new ReverseDepositTransaction($id, 'Tippfehler'));

        $overview = $this->service->overview($this->rental());
        self::assertSame(0, $overview->securedCents());
        self::assertTrue($overview->ledger->isReversed($id));
        $this->expectException(ValidationException::class);
        $this->reverseHandler()->handle(new ReverseDepositTransaction($id));
    }

    public function testCollectionCannotBeReversedAfterItWasRefunded(): void
    {
        $id = $this->record('collected', '80,00');
        $this->record('refunded', '80,00');

        $this->expectException(ValidationException::class);
        $this->reverseHandler()->handle(new ReverseDepositTransaction($id));
    }

    // --- offset -----------------------------------------------------------

    public function testOffsetReducesTheDepositAndPaysAFullyCoveredSentInvoice(): void
    {
        $this->record('collected', '245,00');
        $this->damageInvoice('inv1', InvoiceStatus::Sent, '80.00');

        $this->offsetHandler()->handle(new OffsetDeposit('r1', 'inv1', '80,00'));

        $overview = $this->service->overview($this->rental());
        self::assertSame(16500, $overview->securedCents());
        self::assertSame(8000, $overview->ledger->offsetForInvoice('inv1'));
        // Offset money was provided by the customer: the deposit is not missing again.
        self::assertSame(0, $overview->outstandingCents());
        self::assertSame(InvoiceStatus::Paid, $this->invoices->findById('inv1')?->status);
    }

    public function testOffsetIsLimitedToTheOpenAmountAndTheDeposit(): void
    {
        $this->record('collected', '50,00');
        $this->damageInvoice('inv1', InvoiceStatus::Sent, '80.00');

        try {
            $this->offsetHandler()->handle(new OffsetDeposit('r1', 'inv1', '90,00'));
            self::fail('more than the open amount');
        } catch (ValidationException $e) {
            self::assertArrayHasKey('amount', $e->errors());
        }
        $this->expectException(ValidationException::class);
        $this->offsetHandler()->handle(new OffsetDeposit('r1', 'inv1', '60,00'));
    }

    public function testOffsetNeedsADamageInvoiceOfTheSameEvent(): void
    {
        $this->record('collected', '50,00');
        $this->damageInvoice('inv1', InvoiceStatus::Sent, '80.00', kind: InvoiceKind::Standard);

        $this->expectException(ValidationException::class);
        $this->offsetHandler()->handle(new OffsetDeposit('r1', 'inv1', '10,00'));
    }

    public function testOffsetOfASentInvoiceCannotBeReversed(): void
    {
        $this->record('collected', '100,00');
        $this->damageInvoice('inv1', InvoiceStatus::Draft, '80.00');
        $this->offsetHandler()->handle(new OffsetDeposit('r1', 'inv1', '30,00'));
        $offset = $this->entries(DepositTransactionType::Offset)[0];

        $this->invoices->findById('inv1')->status = InvoiceStatus::Sent;
        try {
            $this->reverseHandler()->handle(new ReverseDepositTransaction($offset->id));
            self::fail('offset of a sent invoice was reversed');
        } catch (ValidationException) {
        }

        $this->invoices->findById('inv1')->status = InvoiceStatus::Draft;
        $this->reverseHandler()->handle(new ReverseDepositTransaction($offset->id));
        self::assertSame(10000, $this->service->overview($this->rental())->securedCents());
    }

    // --- online -----------------------------------------------------------

    public function testPayPalPreAuthorizationIsCapturedOnOffsetAndTheRestReleased(): void
    {
        $paymentId = $this->payOnline(OnlinePaymentProvider::PayPal, new DepositGatewayResult(DepositOnlinePaymentStatus::Authorized, '245.00', 'EUR', 'AUTH-1', new DateTimeImmutable('+29 days')));

        self::assertSame('245.00', $this->paypal->checkouts[0]->amount);
        self::assertSame(DepositOnlinePaymentStatus::Authorized, $this->onlinePayments->findById($paymentId)?->status);
        self::assertSame(DepositStatus::Secured, $this->service->overview($this->rental())->status());

        $this->damageInvoice('inv1', InvoiceStatus::Sent, '100.00');
        $this->offsetHandler()->handle(new OffsetDeposit('r1', 'inv1', '100,00', $paymentId));

        self::assertSame([['AUTH-1', '100.00']], $this->paypal->captures);
        self::assertSame(DepositOnlinePaymentStatus::Closed, $this->onlinePayments->findById($paymentId)?->status);
        self::assertSame(14500, $this->service->overview($this->rental())->ledger->sumOf(DepositTransactionType::Released));
        self::assertSame(0, $this->service->overview($this->rental())->securedCents());
    }

    public function testConfirmationIsIdempotent(): void
    {
        $paymentId = $this->payOnline(OnlinePaymentProvider::SumUp, new DepositGatewayResult(DepositOnlinePaymentStatus::Completed, '245.00', 'EUR', 'TX-1'));

        $this->confirmHandler()->handle(ConfirmDepositOnlinePayment::byPaymentId($paymentId));

        self::assertCount(1, $this->entries(DepositTransactionType::Collected));
    }

    public function testDeviatingAmountIsNotBooked(): void
    {
        $paymentId = $this->payOnline(OnlinePaymentProvider::SumUp, new DepositGatewayResult(DepositOnlinePaymentStatus::Completed, '10.00', 'EUR', 'TX-1'));

        self::assertSame(DepositOnlinePaymentStatus::Failed, $this->onlinePayments->findById($paymentId)?->status);
        self::assertSame([], $this->transactions->transactions);
    }

    public function testSumUpDepositIsRefundedThroughTheProvider(): void
    {
        $paymentId = $this->payOnline(OnlinePaymentProvider::SumUp, new DepositGatewayResult(DepositOnlinePaymentStatus::Completed, '245.00', 'EUR', 'TX-1'));
        $handler = new RefundDepositOnlinePaymentHandler($this->onlinePayments, $this->transactions, $this->onlineSettings, $this->registry());

        $handler->handle(new RefundDepositOnlinePayment($paymentId, '200,00'));
        self::assertSame([['TX-1', '200.00']], $this->sumup->refunds);
        self::assertSame(DepositOnlinePaymentStatus::Completed, $this->onlinePayments->findById($paymentId)?->status);

        $handler->handle(new RefundDepositOnlinePayment($paymentId, '45,00'));
        self::assertSame(DepositOnlinePaymentStatus::Closed, $this->onlinePayments->findById($paymentId)?->status);

        // Online money can never be refunded as a manual entry.
        $this->expectException(ValidationException::class);
        $this->record('refunded', '1,00');
    }

    // --- issue gate --------------------------------------------------------

    public function testBlockPolicyPreventsIssueUntilTheDepositIsProvided(): void
    {
        $gate = new DepositIssueGate($this->settings, $this->service);
        $this->settings->settings = new DepositSettings(issuePolicy: DepositIssuePolicy::Warn);
        $gate->assertIssuable($this->rental());
        self::assertNotNull($gate->warning($this->rental()));

        $this->settings->settings = new DepositSettings(issuePolicy: DepositIssuePolicy::Block);
        try {
            $gate->assertIssuable($this->rental());
            self::fail('issue was not blocked');
        } catch (ValidationException $e) {
            self::assertStringContainsString('245,00', $e->errors()['inventoryNumberId']);
        }

        $this->record('collected', '245,00');
        $gate->assertIssuable($this->rental());
        self::assertNull($gate->warning($this->rental()));
    }

    // --- helpers ------------------------------------------------------------

    private function rental(): Rental
    {
        return $this->rentals->findById('r1') ?? throw new \LogicException();
    }

    private function customer(string $id, CustomerType $type): Customer
    {
        $now = new DateTimeImmutable('2026-01-01');

        return new Customer($id, 'K-' . $id, $type, $type === CustomerType::Geschaeftlich ? 'Firma GmbH' : null, 'Erika', 'Muster', 'Weg 1', null, '12345', 'Ort', null, null, null, $now, $now);
    }

    private function record(string $type, string $amount, string $method = 'bar'): string
    {
        return (new RecordDepositTransactionHandler($this->rentals, $this->service, $this->transactions))
            ->handle(new RecordDepositTransaction('r1', $type, $amount, $method));
    }

    private function reverseHandler(): ReverseDepositTransactionHandler
    {
        return new ReverseDepositTransactionHandler($this->transactions, $this->invoices);
    }

    private function offsetHandler(): OffsetDepositHandler
    {
        // The fake lookup returns a fixed amount; subtract offsets like InvoicePayableInvoiceLookup does.
        $payable = new class ($this->payable, $this->transactions) implements \App\Application\OnlinePayment\PayableInvoiceLookupInterface {
            public function __construct(private readonly FakePayableInvoiceLookup $inner, private readonly InMemoryDepositTransactionRepository $transactions)
            {
            }

            public function find(string $invoiceId): ?\App\Application\OnlinePayment\PayableInvoice
            {
                $invoice = $this->inner->find($invoiceId);
                if ($invoice === null) {
                    return null;
                }
                $offset = (new \App\Domain\Deposit\DepositLedger($this->transactions->findByInvoice($invoiceId)))->offsetForInvoice($invoiceId);

                return new \App\Application\OnlinePayment\PayableInvoice($invoice->invoiceId, $invoice->invoiceNumber, $invoice->status, number_format((float) $invoice->amountDue - $offset / 100, 2, '.', ''), null, null, null, null);
            }
        };

        return new OffsetDepositHandler($this->rentals, $this->service, $this->transactions, $this->onlinePayments, $this->invoices, $payable, $this->onlineSettings, $this->registry());
    }

    private function confirmHandler(): ConfirmDepositOnlinePaymentHandler
    {
        return new ConfirmDepositOnlinePaymentHandler($this->onlinePayments, $this->onlineSettings, $this->registry(), $this->transactions);
    }

    private function registry(): DepositPaymentGatewayRegistry
    {
        return new DepositPaymentGatewayRegistry($this->paypal, $this->sumup);
    }

    private function payOnline(OnlinePaymentProvider $provider, DepositGatewayResult $result): string
    {
        $token = (new CreateDepositPaymentLinkHandler($this->rentals, $this->service, $this->deposits, $this->onlineSettings))->handle(new CreateDepositPaymentLink('r1'));
        $baseSettings = new class () implements IntegrationBaseSettingsRepositoryInterface {
            public function get(): IntegrationBaseSettings
            {
                return new IntegrationBaseSettings('https://verleih.test');
            }

            public function save(IntegrationBaseSettings $settings): void
            {
            }
        };
        $start = new StartDepositOnlinePaymentHandler($this->deposits, $this->rentals, $this->service, $this->onlineSettings, $this->onlinePayments, $this->registry(), new DepositUrlBuilder($baseSettings), new InMemoryCompanySettingsRepository());
        $redirect = $start->handle(new StartDepositOnlinePayment($token, $provider));
        self::assertStringStartsWith('https://provider.test/', $redirect);

        $gateway = $provider === OnlinePaymentProvider::PayPal ? $this->paypal : $this->sumup;
        $gateway->nextResult = $result;
        $paymentId = array_key_last($this->onlinePayments->payments);
        $this->confirmHandler()->handle(ConfirmDepositOnlinePayment::byPaymentId((string) $paymentId));

        return (string) $paymentId;
    }

    private function damageInvoice(string $id, InvoiceStatus $status, string $amount, InvoiceKind $kind = InvoiceKind::Damage): void
    {
        $now = new DateTimeImmutable();
        $this->invoices->save(new Invoice(
            id: $id,
            customerId: 'c1',
            eventLocation: null,
            venueId: null,
            startDate: null,
            endDate: null,
            invoiceNumber: 'RE-' . $id,
            invoiceDate: $now,
            dueDate: null,
            buyerReference: null,
            status: $status,
            isSmallBusiness: false,
            vatRatePercent: '19.00',
            paidAt: null,
            note: null,
            sourceOfferId: null,
            sourceRentalId: 'r1',
            createdAt: $now,
            updatedAt: $now,
            kind: $kind,
        ));
        $this->payable->amounts[$id] = $amount;
    }

    /** @return \App\Domain\Deposit\DepositTransaction[] */
    private function entries(DepositTransactionType $type): array
    {
        return array_values(array_filter($this->transactions->transactions, static fn ($t) => $t->type === $type));
    }
}
