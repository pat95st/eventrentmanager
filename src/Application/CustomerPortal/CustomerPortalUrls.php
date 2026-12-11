<?php

declare(strict_types=1);

namespace App\Application\CustomerPortal;

use App\Domain\CustomerPortal\CustomerPortalSettingsRepositoryInterface;
use App\Domain\Settings\IntegrationBaseSettingsRepositoryInterface;

/** Absolute URLs of the customer portal, based on the configured base URL. */
final class CustomerPortalUrls
{
    public function __construct(
        private readonly IntegrationBaseSettingsRepositoryInterface $baseSettings,
        private readonly CustomerPortalSettingsRepositoryInterface $settings,
    ) {
    }

    public function url(string $path = '/portal'): ?string
    {
        $baseUrl = trim((string) $this->baseSettings->get()->baseUrl);

        return $baseUrl !== '' ? rtrim($baseUrl, '/') . $path : null;
    }

    /** Portal link for mails, null while the portal is off or no base URL is set. */
    public function portalLinkIfEnabled(): ?string
    {
        return $this->settings->get()->enabled ? $this->url() : null;
    }

    /** {{portal_link}} / {{portal_link_html}} for the document mails. */
    public function mailVariables(): array
    {
        $link = $this->portalLinkIfEnabled();
        $escaped = $link !== null ? htmlspecialchars($link, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') : '';

        return [
            'portal_link' => $escaped,
            'portal_link_html' => $link !== null
                ? '<p>Alle Angebote, Rechnungen und Veranstaltungen finden Sie auch in unserem Kundenportal:<br><a href="' . $escaped . '">' . $escaped . '</a></p>'
                : '',
        ];
    }
}
