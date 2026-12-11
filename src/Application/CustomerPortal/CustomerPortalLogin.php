<?php

declare(strict_types=1);

namespace App\Application\CustomerPortal;

use App\Application\Mail\EmailTemplateRenderer;
use App\Domain\Customer\CustomerRepositoryInterface;
use App\Domain\CustomerPortal\CustomerPortalAccessRepositoryInterface;
use App\Domain\CustomerPortal\CustomerPortalSession;
use App\Domain\CustomerPortal\CustomerPortalSettingsRepositoryInterface;
use App\Domain\Mail\EmailTemplateKey;
use App\Domain\Mail\MailCategory;
use App\Domain\Settings\CompanySettingsRepositoryInterface;
use App\Infrastructure\Mail\MailerInterface;
use App\Shared\Uuid;
use DateTimeImmutable;
use Throwable;

/**
 * Sign-in to the customer portal by email link (Migration 206):
 *  - every address of a customer or of one of its contacts may sign in and
 *    sees the whole customer;
 *  - the link is valid for LINK_MINUTES and can be used once, the session
 *    then lasts SESSION_DAYS;
 *  - requests for unknown addresses look exactly like successful ones, and
 *    requests are limited per client and per address.
 */
final class CustomerPortalLogin
{
    public const LINK_MINUTES = 15;
    public const SESSION_DAYS = 30;
    public const MAX_REQUESTS_PER_CLIENT = 10;
    public const MAX_REQUESTS_PER_ADDRESS = 3;
    public const REQUEST_WINDOW_MINUTES = 15;

    public function __construct(
        private readonly CustomerPortalAccessRepositoryInterface $access,
        private readonly CustomerPortalSettingsRepositoryInterface $settings,
        private readonly CustomerRepositoryInterface $customers,
        private readonly PublicFormThrottle $throttle,
        private readonly MailerInterface $mailer,
        private readonly EmailTemplateRenderer $templates,
        private readonly CompanySettingsRepositoryInterface $companySettings,
        private readonly CustomerPortalUrls $urls,
    ) {
    }

    /**
     * Sends sign-in links to $email if it belongs to a customer. Returns
     * false only if the request was rate limited; unknown addresses return
     * true like known ones.
     */
    public function requestLink(string $email, string $client, ?DateTimeImmutable $now = null): bool
    {
        $now ??= new DateTimeImmutable();
        $email = trim($email);
        if (!$this->throttle->allow('portal_login_client', $client, self::MAX_REQUESTS_PER_CLIENT, self::REQUEST_WINDOW_MINUTES, $now)) {
            return false;
        }
        if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false || !$this->settings->get()->enabled) {
            return true;
        }
        if (!$this->throttle->allow('portal_login_address', $email, self::MAX_REQUESTS_PER_ADDRESS, self::REQUEST_WINDOW_MINUTES, $now)) {
            return false;
        }

        foreach ($this->access->customerIdsByEmail($email) as $customerId) {
            $customer = $this->customers->findById($customerId);
            if ($customer === null || $this->access->isBlocked($customerId)) {
                continue;
            }
            $token = bin2hex(random_bytes(32));
            $this->access->addLoginToken(Uuid::v4(), $customerId, $email, hash('sha256', $token), $now->modify('+' . self::LINK_MINUTES . ' minutes'));
            $this->sendLink($email, $customer->displayName(), $token);
        }
        $this->access->purgeExpired($now);

        return true;
    }

    /** Whether the sign-in link can still be used (for the confirmation page). */
    public function linkUsable(string $token, ?DateTimeImmutable $now = null): bool
    {
        return $this->settings->get()->enabled && $this->access->loginTokenUsable(hash('sha256', $token), $now ?? new DateTimeImmutable());
    }

    /** Uses the sign-in link and returns the session token for the cookie, null if the link is invalid. */
    public function signIn(string $token, ?string $ipAddress, ?string $userAgent, ?DateTimeImmutable $now = null): ?string
    {
        $now ??= new DateTimeImmutable();
        if (!$this->settings->get()->enabled) {
            return null;
        }
        $login = $this->access->consumeLoginToken(hash('sha256', $token), $now);
        if ($login === null || $this->access->isBlocked($login['customerId'])) {
            return null;
        }

        $sessionToken = bin2hex(random_bytes(32));
        $this->access->addSession(
            Uuid::v4(),
            $login['customerId'],
            $login['email'],
            hash('sha256', $sessionToken),
            $now->modify('+' . self::SESSION_DAYS . ' days'),
            $ipAddress,
            $userAgent,
        );

        return $sessionToken;
    }

    /** The session of the cookie, null if it is unknown, expired, blocked or the portal is off. */
    public function session(?string $sessionToken, ?DateTimeImmutable $now = null): ?CustomerPortalSession
    {
        if ($sessionToken === null || $sessionToken === '' || !$this->settings->get()->enabled) {
            return null;
        }
        $now ??= new DateTimeImmutable();
        $session = $this->access->findSessionByHash(hash('sha256', $sessionToken));
        if ($session === null || $session->expiresAt <= $now || $this->access->isBlocked($session->customerId)) {
            return null;
        }
        if ($session->lastSeenAt < $now->modify('-5 minutes')) {
            $this->access->touchSession($session->id, $now);
        }

        return $session;
    }

    public function signOut(?string $sessionToken): void
    {
        if ($sessionToken !== null && $sessionToken !== '') {
            $this->access->deleteSessionByHash(hash('sha256', $sessionToken));
        }
    }

    private function sendLink(string $email, string $customerName, string $token): void
    {
        $link = $this->urls->url('/portal/anmelden/' . $token);
        if ($link === null) {
            return;
        }
        $escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        try {
            $rendered = $this->templates->render(EmailTemplateKey::CustomerPortalLogin, [
                'link' => $escape($link),
                'customer_name' => $escape($customerName),
                'company_name' => $escape((string) $this->companySettings->get()->name),
                'valid_minutes' => (string) self::LINK_MINUTES,
            ]);
            $attachments = $rendered->logoAttachment !== null ? [$rendered->logoAttachment] : [];
            $this->mailer->send($email, $rendered->subject, $rendered->textBody, $attachments, $rendered->htmlBody, MailCategory::CustomerPortalLogin);
        } catch (Throwable $e) {
            error_log('Customer portal sign-in mail failed: ' . $e->getMessage());
        }
    }
}
