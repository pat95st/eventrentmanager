<?php

declare(strict_types=1);

namespace Tests\Unit\Application\CustomerPortal;

use App\Application\CustomerPortal\CustomerPortalLogin;
use App\Application\CustomerPortal\CustomerPortalUrls;
use App\Application\CustomerPortal\PublicFormThrottle;
use App\Application\Mail\EmailTemplateRenderer;
use App\Domain\Customer\Customer;
use App\Domain\Customer\CustomerType;
use App\Domain\CustomerPortal\CustomerPortalSettings;
use App\Domain\CustomerPortal\CustomerPortalSettingsRepositoryInterface;
use App\Domain\Mail\EmailTemplate;
use App\Domain\Mail\EmailTemplateKey;
use App\Domain\Mail\EmailTemplateRepositoryInterface;
use App\Domain\Mail\MailCategory;
use App\Domain\Settings\IntegrationBaseSettings;
use App\Domain\Settings\IntegrationBaseSettingsRepositoryInterface;
use App\Infrastructure\FileStorage\LocalFileStorage;
use App\Infrastructure\Mail\MailerInterface;
use Codeception\Test\Unit;
use DateTimeImmutable;
use Tests\Support\Fakes\InMemoryCompanySettingsRepository;
use Tests\Support\Fakes\InMemoryCustomerPortalAccessRepository;
use Tests\Support\Fakes\InMemoryCustomerRepository;
use Tests\Support\Fakes\InMemoryPublicFormAttemptRepository;

final class CustomerPortalLoginTest extends Unit
{
    private InMemoryCustomerPortalAccessRepository $access;
    private CustomerPortalSettings $settings;
    /** @var object{sent: list<array{to: string, subject: string, html: ?string, category: ?MailCategory}>} */
    private object $mailer;
    private CustomerPortalLogin $login;

    protected function _before(): void
    {
        $now = new DateTimeImmutable();
        $customers = new InMemoryCustomerRepository();
        $customers->save(new Customer('c1', 'K-1', CustomerType::Privat, null, 'Erika', 'Muster', 'Weg 1', null, '12345', 'Ort', null, 'erika@example.org', null, $now, $now));
        $customers->save(new Customer('c2', 'K-2', CustomerType::Privat, null, 'Max', 'Muster', 'Weg 2', null, '12345', 'Ort', null, 'max@example.org', null, $now, $now));

        $this->access = new InMemoryCustomerPortalAccessRepository();
        $this->access->addresses = ['erika@example.org' => ['c1'], 'team@example.org' => ['c1', 'c2']];
        $this->settings = new CustomerPortalSettings(enabled: true);
        $settings = new class ($this->settings) implements CustomerPortalSettingsRepositoryInterface {
            public function __construct(private CustomerPortalSettings $settings)
            {
            }

            public function get(): CustomerPortalSettings
            {
                return $this->settings;
            }

            public function save(CustomerPortalSettings $settings): void
            {
                $this->settings = $settings;
            }
        };
        $baseSettings = new class () implements IntegrationBaseSettingsRepositoryInterface {
            public function get(): IntegrationBaseSettings
            {
                return new IntegrationBaseSettings('https://verleih.example.org/');
            }

            public function save(IntegrationBaseSettings $settings): void
            {
            }
        };
        $templates = new class () implements EmailTemplateRepositoryInterface {
            public function get(EmailTemplateKey $key): EmailTemplate
            {
                return new EmailTemplate($key, $key->defaultSubject(), $key->defaultBodyHtml());
            }

            public function getAll(): array
            {
                return [];
            }

            public function save(EmailTemplate $template): void
            {
            }

            public function resetToDefault(EmailTemplateKey $key): void
            {
            }
        };
        $this->mailer = new class () implements MailerInterface {
            /** @var list<array{to: string, subject: string, html: ?string, category: ?MailCategory}> */
            public array $sent = [];

            public function send(string $toAddress, string $subject, string $textBody, array $attachments = [], ?string $htmlBody = null, ?MailCategory $category = null): void
            {
                $this->sent[] = ['to' => $toAddress, 'subject' => $subject, 'html' => $htmlBody, 'category' => $category];
            }
        };
        $companySettings = new InMemoryCompanySettingsRepository();

        $this->login = new CustomerPortalLogin(
            $this->access,
            $settings,
            $customers,
            new PublicFormThrottle(new InMemoryPublicFormAttemptRepository()),
            $this->mailer,
            new EmailTemplateRenderer($templates, $companySettings, new LocalFileStorage(sys_get_temp_dir())),
            $companySettings,
            new CustomerPortalUrls($baseSettings, $settings),
        );
    }

    public function testSignInWithMagicLinkCreatesSession(): void
    {
        self::assertTrue($this->login->requestLink('Erika@Example.org', '203.0.113.7'));
        self::assertCount(1, $this->mailer->sent);
        self::assertSame('Erika@Example.org', $this->mailer->sent[0]['to']);
        self::assertSame(MailCategory::CustomerPortalLogin, $this->mailer->sent[0]['category']);
        $token = $this->tokenFromMail(0);

        self::assertTrue($this->login->linkUsable($token));
        $sessionToken = $this->login->signIn($token, '203.0.113.7', 'Test');
        self::assertNotNull($sessionToken);
        self::assertNull($this->login->signIn($token, '203.0.113.7', 'Test'), 'The link can only be used once.');
        self::assertFalse($this->login->linkUsable($token));

        $session = $this->login->session($sessionToken);
        self::assertNotNull($session);
        self::assertSame('c1', $session->customerId);
        self::assertSame('Erika@Example.org', $session->email);

        $this->login->signOut($sessionToken);
        self::assertNull($this->login->session($sessionToken));
    }

    public function testLinkExpiresAfterFifteenMinutes(): void
    {
        $now = new DateTimeImmutable('2026-12-01 10:00');
        $this->login->requestLink('erika@example.org', 'client', $now);
        $token = $this->tokenFromMail(0);

        self::assertFalse($this->login->linkUsable($token, $now->modify('+16 minutes')));
        self::assertNull($this->login->signIn($token, null, null, $now->modify('+16 minutes')));
    }

    public function testSessionLastsThirtyDays(): void
    {
        $now = new DateTimeImmutable('2026-12-01 10:00');
        $this->login->requestLink('erika@example.org', 'client', $now);
        $sessionToken = $this->login->signIn($this->tokenFromMail(0), null, null, $now);

        self::assertNotNull($this->login->session($sessionToken, $now->modify('+29 days')));
        self::assertNull($this->login->session($sessionToken, $now->modify('+31 days')));
    }

    public function testUnknownAddressesGetTheSameAnswerButNoMail(): void
    {
        self::assertTrue($this->login->requestLink('unknown@example.org', 'client'));
        self::assertTrue($this->login->requestLink('no address', 'client'));
        self::assertSame([], $this->mailer->sent);
    }

    public function testSharedAddressGetsOneLinkPerCustomerExceptBlockedOnes(): void
    {
        $this->login->requestLink('team@example.org', 'client');
        self::assertCount(2, $this->mailer->sent);

        $this->mailer->sent = [];
        $this->access->setBlocked('c2', true);
        $this->login->requestLink('team@example.org', 'other-client');
        self::assertCount(1, $this->mailer->sent);
    }

    public function testBlockingEndsExistingSessions(): void
    {
        $this->login->requestLink('erika@example.org', 'client');
        $sessionToken = $this->login->signIn($this->tokenFromMail(0), null, null);

        $this->access->setBlocked('c1', true);
        self::assertNull($this->login->session($sessionToken));
    }

    public function testDisabledPortalSendsNothingAndAcceptsNoSessions(): void
    {
        $this->login->requestLink('erika@example.org', 'client');
        $token = $this->tokenFromMail(0);
        $this->mailer->sent = [];

        $this->settings->enabled = false;
        self::assertTrue($this->login->requestLink('erika@example.org', 'client'));
        self::assertSame([], $this->mailer->sent);
        self::assertNull($this->login->signIn($token, null, null));
    }

    public function testRequestsAreRateLimitedPerAddressAndClient(): void
    {
        for ($i = 0; $i < CustomerPortalLogin::MAX_REQUESTS_PER_ADDRESS; $i++) {
            self::assertTrue($this->login->requestLink('erika@example.org', 'client-' . $i));
        }
        self::assertFalse($this->login->requestLink('erika@example.org', 'client-x'));

        for ($i = 0; $i < CustomerPortalLogin::MAX_REQUESTS_PER_CLIENT; $i++) {
            $this->login->requestLink('user' . $i . '@example.org', 'busy-client');
        }
        self::assertFalse($this->login->requestLink('fresh@example.org', 'busy-client'));
    }

    private function tokenFromMail(int $index): string
    {
        self::assertMatchesRegularExpression('#https://verleih\.example\.org/portal/anmelden/([0-9a-f]{64})#', (string) $this->mailer->sent[$index]['html']);
        preg_match('#/portal/anmelden/([0-9a-f]{64})#', (string) $this->mailer->sent[$index]['html'], $match);

        return $match[1];
    }
}
