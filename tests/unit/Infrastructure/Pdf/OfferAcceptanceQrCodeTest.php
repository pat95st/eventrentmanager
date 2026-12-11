<?php

declare(strict_types=1);

namespace Tests\Unit\Infrastructure\Pdf;

use App\Application\Offer\OnlineAcceptance\OfferAcceptanceQrLink;
use App\Application\Offer\OnlineAcceptance\OfferAcceptanceTokenIssuer;
use App\Application\Offer\OnlineAcceptance\OfferAcceptanceUrlBuilder;
use App\Application\Offer\Query\OfferDetail;
use App\Domain\Offer\Offer;
use App\Domain\Offer\OfferAcceptanceSettings;
use App\Domain\Offer\OfferAcceptanceSettingsRepositoryInterface;
use App\Domain\Offer\OfferAcceptanceToken;
use App\Domain\Offer\OfferAcceptanceTokenRepositoryInterface;
use App\Domain\Offer\OfferStatus;
use App\Domain\Settings\IntegrationBaseSettings;
use App\Domain\Settings\IntegrationBaseSettingsRepositoryInterface;
use App\Domain\Settings\PdfLayout\PdfLayoutElementPosition;
use App\Domain\Settings\PdfLayout\PdfLayoutSettings;
use App\Infrastructure\FileStorage\LocalFileStorage;
use App\Infrastructure\Pdf\OfferPdfGenerator;
use App\Infrastructure\Pdf\RichTextPdfRenderer;
use App\Infrastructure\RichText\HtmlToRichTextParser;
use Codeception\Test\Unit;
use DateTimeImmutable;
use Tests\Support\Fixtures\InvoiceFixtures;

/** Online acceptance QR code in the offer PDF (Migration 205). */
final class OfferAcceptanceQrCodeTest extends Unit
{
    use InvoiceFixtures;

    private OfferAcceptanceSettings $settings;
    private ?string $baseUrl = 'https://verleih.example';
    /** @var array<string, OfferAcceptanceToken> */
    private array $tokens = [];

    protected function _before(): void
    {
        $this->settings = new OfferAcceptanceSettings();
        $this->tokens = [];
    }

    public function testSentAndDraftOffersCarryTheQrCode(): void
    {
        foreach ([OfferStatus::Sent, OfferStatus::Draft] as $status) {
            $pdf = $this->pdf($this->offer($status));

            self::assertStringContainsString('Angebot online annehmen', $pdf);
            self::assertStringContainsString('0 0 0 rg', $pdf);
        }
        self::assertCount(1, $this->tokens, 'The token of the offer is reused.');
        $url = 'https://verleih.example/angebot/' . $this->tokens['off-1']->token;
        self::assertSame($url, $this->link()->urlFor($this->offer(OfferStatus::Sent)));
    }

    public function testNoQrCodeWhenDisabledOrNotPossible(): void
    {
        $accepted = $this->offer(OfferStatus::Accepted);
        $disabled = $this->offer(OfferStatus::Sent);
        $disabled->onlineAcceptanceEnabled = false;
        $withoutPeriod = $this->offer(OfferStatus::Sent);
        $withoutPeriod->startDate = null;

        foreach ([$accepted, $disabled, $withoutPeriod] as $offer) {
            self::assertNull($this->link()->urlFor($offer));
            self::assertStringNotContainsString('Angebot online annehmen', $this->pdf($offer));
        }

        $this->settings->pdfQrCodeEnabled = false;
        self::assertNull($this->link()->urlFor($this->offer(OfferStatus::Sent)));

        $this->settings->pdfQrCodeEnabled = true;
        $this->baseUrl = null;
        self::assertNull($this->link()->urlFor($this->offer(OfferStatus::Sent)));
        self::assertSame([], $this->tokens);
    }

    public function testQrCodeFollowsItsLayoutPosition(): void
    {
        $layout = new PdfLayoutSettings(['acceptance_qr' => new PdfLayoutElementPosition(20.0, 150.0, 30.0)]);
        $pdf = $this->pdf($this->offer(OfferStatus::Sent), $layout);

        self::assertSame(1, preg_match('/([0-9.]+) ([0-9.]+) Td \(Angebot online annehmen\) Tj/', $pdf, $m));
        self::assertEqualsWithDelta(50.0 * 2.83465 + 14.0, (float) $m[1], 0.01);
        self::assertEqualsWithDelta(841.89 - 150.0 * 2.83465 - 18.0, (float) $m[2], 0.01);

        $hidden = new PdfLayoutSettings([], hidden: ['acceptance_qr' => true]);
        self::assertStringNotContainsString('Angebot online annehmen', $this->pdf($this->offer(OfferStatus::Sent), $hidden));
    }

    private function pdf(Offer $offer, ?PdfLayoutSettings $layout = null): string
    {
        $generator = new OfferPdfGenerator(
            new LocalFileStorage(sys_get_temp_dir()),
            new RichTextPdfRenderer(new HtmlToRichTextParser()),
            acceptanceQrLink: $this->link(),
        );

        return $generator->generate(new OfferDetail($offer, $this->detail()->customer, [], []), $this->company(), layout: $layout);
    }

    private function offer(OfferStatus $status): Offer
    {
        $now = new DateTimeImmutable('2026-12-01 10:00:00');

        return new Offer('off-1', 'AN-2026-0007', 'cust-1', 'Stadthalle', null, new DateTimeImmutable('2026-11-20'), new DateTimeImmutable('2026-11-22'), null, $status, null, null, $now, $now);
    }

    private function link(): OfferAcceptanceQrLink
    {
        $test = $this;
        $settings = new class ($test) implements OfferAcceptanceSettingsRepositoryInterface {
            public function __construct(private readonly OfferAcceptanceQrCodeTest $test)
            {
            }

            public function get(): OfferAcceptanceSettings
            {
                return $this->test->settings();
            }

            public function save(OfferAcceptanceSettings $settings): void
            {
            }
        };
        $tokens = new class ($test) implements OfferAcceptanceTokenRepositoryInterface {
            public function __construct(private readonly OfferAcceptanceQrCodeTest $test)
            {
            }

            public function save(OfferAcceptanceToken $token): void
            {
                $this->test->storeToken($token);
            }

            public function findByOfferId(string $offerId): ?OfferAcceptanceToken
            {
                return $this->test->token($offerId);
            }

            public function findByToken(string $token): ?OfferAcceptanceToken
            {
                return null;
            }
        };
        $base = new class ($test) implements IntegrationBaseSettingsRepositoryInterface {
            public function __construct(private readonly OfferAcceptanceQrCodeTest $test)
            {
            }

            public function get(): IntegrationBaseSettings
            {
                return new IntegrationBaseSettings($this->test->baseUrl());
            }

            public function save(IntegrationBaseSettings $settings): void
            {
            }
        };

        return new OfferAcceptanceQrLink($settings, new OfferAcceptanceTokenIssuer($tokens), new OfferAcceptanceUrlBuilder($base));
    }

    public function settings(): OfferAcceptanceSettings
    {
        return $this->settings;
    }

    public function baseUrl(): ?string
    {
        return $this->baseUrl;
    }

    public function storeToken(OfferAcceptanceToken $token): void
    {
        $this->tokens[$token->offerId] = $token;
    }

    public function token(string $offerId): ?OfferAcceptanceToken
    {
        return $this->tokens[$offerId] ?? null;
    }
}
