<?php

declare(strict_types=1);

namespace Tests\Unit\Application\Inquiry;

use App\Application\Inquiry\SubmitInquiry;
use App\Application\Inquiry\SubmitInquiryHandler;
use App\Domain\CustomerPortal\CustomerPortalCatalogRepositoryInterface;
use App\Domain\Exception\ValidationException;
use App\Domain\Inquiry\Inquiry;
use App\Domain\Inquiry\InquiryRepositoryInterface;
use App\Domain\Inquiry\InquirySource;
use App\Domain\Inquiry\InquiryStatus;
use Codeception\Test\Unit;
use DateTimeImmutable;

final class SubmitInquiryHandlerTest extends Unit
{
    private InquiryRepositoryInterface $inquiries;
    private SubmitInquiryHandler $handler;

    protected function _before(): void
    {
        $this->inquiries = new class () implements InquiryRepositoryInterface {
            /** @var array<string, Inquiry> */
            public array $saved = [];
            /** @var array<string, array<int, mixed>> */
            public array $items = [];

            public function save(Inquiry $inquiry): void
            {
                $this->saved[$inquiry->id] = $inquiry;
            }

            public function findById(string $id): ?Inquiry
            {
                return $this->saved[$id] ?? null;
            }

            public function findItems(string $inquiryId): array
            {
                return $this->items[$inquiryId] ?? [];
            }

            public function replaceItems(string $inquiryId, array $items): void
            {
                $this->items[$inquiryId] = $items;
            }

            public function search(?InquiryStatus $status, int $limit, int $offset): array
            {
                return array_values($this->saved);
            }

            public function count(?InquiryStatus $status): int
            {
                return count($this->saved);
            }

            public function findByCustomer(string $customerId): array
            {
                return [];
            }
        };
        $catalog = new class () implements CustomerPortalCatalogRepositoryInterface {
            public function isListed(string $articleId): bool
            {
                return $articleId === 'a1';
            }

            public function setListed(string $articleId, bool $listed): void
            {
            }

            public function visibleEntries(): array
            {
                return [['id' => 'a1', 'name' => 'Lautsprecher', 'shortText' => null, 'category' => null, 'dailyPrice' => '25.00', 'imagePath' => null]];
            }

            public function listedArticles(): array
            {
                return [];
            }
        };
        $this->handler = new SubmitInquiryHandler($this->inquiries, $catalog);
    }

    public function testPublicInquiryIsSavedWithCatalogItems(): void
    {
        $id = $this->handler->handle($this->command(items: ['a1' => '2', 'a2' => '0']));

        $inquiry = $this->inquiries->findById($id);
        self::assertNotNull($inquiry);
        self::assertSame(InquiryStatus::New, $inquiry->status);
        self::assertNull($inquiry->customerId);
        $items = $this->inquiries->findItems($id);
        self::assertCount(1, $items);
        self::assertSame('Lautsprecher', $items[0]->articleName);
        self::assertSame(2, $items[0]->quantity);
    }

    public function testPublicFormRequiresContactPhoneAndPrivacy(): void
    {
        $errors = $this->errors($this->command(firstName: ' ', email: 'kein-mail', phone: '', privacy: false));

        self::assertSame(['first_name', 'email', 'phone', 'privacy'], array_keys($errors));
    }

    public function testPortalInquiryNeedsNeitherPhoneNorPrivacy(): void
    {
        $id = $this->handler->handle($this->command(source: InquirySource::Portal, customerId: 'c1', phone: '', privacy: false));

        self::assertSame('c1', $this->inquiries->findById($id)?->customerId);
    }

    public function testPeriodMustBeValidAndNotInThePast(): void
    {
        self::assertArrayHasKey('start_date', $this->errors($this->command(start: (new DateTimeImmutable('-1 day'))->format('Y-m-d'))));
        self::assertArrayHasKey('end_date', $this->errors($this->command(start: $this->day(5), end: $this->day(4))));
        self::assertArrayHasKey('start_date', $this->errors($this->command(start: '31.02.2027')));
    }

    public function testOnlyCatalogArticlesWithSensibleQuantities(): void
    {
        self::assertArrayHasKey('items', $this->errors($this->command(items: ['unknown' => '1'])));
        self::assertArrayHasKey('items', $this->errors($this->command(items: ['a1' => '1000'])));
        self::assertArrayHasKey('items', $this->errors($this->command(items: ['a1' => '-1'])));
    }

    /** @param array<string, string> $items */
    private function command(
        InquirySource $source = InquirySource::Public,
        ?string $customerId = null,
        string $firstName = 'Max',
        string $email = 'max@example.org',
        string $phone = '0123 4567',
        bool $privacy = true,
        ?string $start = null,
        ?string $end = null,
        array $items = [],
    ): SubmitInquiry {
        return new SubmitInquiry(
            source: $source,
            customerId: $customerId,
            companyName: '',
            firstName: $firstName,
            lastName: 'Neu',
            email: $email,
            phone: $phone,
            street: '',
            postalCode: '',
            city: '',
            eventType: 'Hochzeit',
            eventLocation: 'Halle',
            startDate: $start ?? $this->day(10),
            endDate: $end ?? $this->day(11),
            message: 'Hallo',
            items: $items,
            privacyAccepted: $privacy,
            ipAddress: null,
        );
    }

    private function day(int $offset): string
    {
        return (new DateTimeImmutable('+' . $offset . ' days'))->format('Y-m-d');
    }

    /** @return array<string, string> */
    private function errors(SubmitInquiry $command): array
    {
        try {
            $this->handler->handle($command);
        } catch (ValidationException $e) {
            return $e->errors();
        }
        self::fail('Expected a validation error.');
    }
}
