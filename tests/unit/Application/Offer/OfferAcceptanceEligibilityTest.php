<?php

declare(strict_types=1);

namespace Tests\Unit\Application\Offer;

use App\Application\Offer\OnlineAcceptance\OfferAcceptanceEligibility;
use App\Domain\Offer\Offer;
use App\Domain\Offer\OfferStatus;
use Codeception\Test\Unit;
use DateTimeImmutable;

final class OfferAcceptanceEligibilityTest extends Unit
{
    public function testSentOfferWithCustomerAndPeriodCanBeAccepted(): void
    {
        $offer = $this->offer();

        self::assertNull(OfferAcceptanceEligibility::blockedReason($offer, new DateTimeImmutable('2026-05-01')));
        self::assertTrue(OfferAcceptanceEligibility::canOfferLink($offer));
    }

    public function testDraftOfferIsNeitherAcceptableNorLinked(): void
    {
        $offer = $this->offer(OfferStatus::Draft);

        self::assertNotNull(OfferAcceptanceEligibility::blockedReason($offer));
        self::assertFalse(OfferAcceptanceEligibility::canOfferLink($offer));
    }

    public function testAcceptedOfferKeepsItsLinkButCannotBeAcceptedAgain(): void
    {
        $offer = $this->offer(OfferStatus::Accepted);

        self::assertSame('Dieses Angebot wurde bereits angenommen.', OfferAcceptanceEligibility::blockedReason($offer));
        self::assertTrue(OfferAcceptanceEligibility::canOfferLink($offer));
    }

    public function testDisabledOfferIsBlocked(): void
    {
        $offer = $this->offer();
        $offer->onlineAcceptanceEnabled = false;

        self::assertNotNull(OfferAcceptanceEligibility::blockedReason($offer));
        self::assertFalse(OfferAcceptanceEligibility::canOfferLink($offer));
    }

    public function testMissingCustomerOrPeriodIsBlocked(): void
    {
        $withoutCustomer = $this->offer();
        $withoutCustomer->customerId = null;
        $withoutPeriod = $this->offer();
        $withoutPeriod->endDate = null;

        self::assertNotNull(OfferAcceptanceEligibility::blockedReason($withoutCustomer));
        self::assertNotNull(OfferAcceptanceEligibility::blockedReason($withoutPeriod));
        self::assertFalse(OfferAcceptanceEligibility::canOfferLink($withoutPeriod));
    }

    public function testExpiredOfferIsBlocked(): void
    {
        $offer = $this->offer();

        self::assertNull(OfferAcceptanceEligibility::blockedReason($offer, new DateTimeImmutable('2026-06-30')));
        self::assertStringContainsString(
            '30.06.2026',
            (string) OfferAcceptanceEligibility::blockedReason($offer, new DateTimeImmutable('2026-07-01')),
        );
    }

    public function testDraftsHaveALinkForStaffButDeclinedOffersDoNot(): void
    {
        self::assertTrue(OfferAcceptanceEligibility::canHaveLink($this->offer(OfferStatus::Draft)));
        self::assertTrue(OfferAcceptanceEligibility::canHaveLink($this->offer(OfferStatus::Accepted)));
        self::assertFalse(OfferAcceptanceEligibility::canHaveLink($this->offer(OfferStatus::Declined)));

        $withoutCustomer = $this->offer(OfferStatus::Draft);
        $withoutCustomer->customerId = null;
        self::assertFalse(OfferAcceptanceEligibility::canHaveLink($withoutCustomer));
    }

    private function offer(OfferStatus $status = OfferStatus::Sent): Offer
    {
        return new Offer(
            id: 'offer-1',
            offerNumber: 'AN-2026-0001',
            customerId: 'customer-1',
            eventLocation: null,
            venueId: null,
            startDate: new DateTimeImmutable('2026-08-01'),
            endDate: new DateTimeImmutable('2026-08-02'),
            validUntil: new DateTimeImmutable('2026-06-30'),
            status: $status,
            note: null,
            convertedRentalId: null,
            createdAt: new DateTimeImmutable('2026-04-01'),
            updatedAt: new DateTimeImmutable('2026-04-01'),
        );
    }
}
