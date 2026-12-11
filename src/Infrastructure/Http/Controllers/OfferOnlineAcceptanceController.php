<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Controllers;

use App\Application\Command\CommandBus;
use App\Application\Offer\OnlineAcceptance\OfferAcceptanceEligibility;
use App\Application\Offer\OnlineAcceptance\OfferAcceptanceTokenIssuer;
use App\Application\Offer\OnlineAcceptance\SetOfferOnlineAcceptance;
use App\Application\Offer\OnlineAcceptance\UpdateOfferAcceptanceSettings;
use App\Domain\Exception\NotFoundException;
use App\Domain\Exception\ValidationException;
use App\Domain\Offer\OfferAcceptanceSettingsRepositoryInterface;
use App\Domain\Offer\OfferRepositoryInterface;
use App\Infrastructure\Http\Flash;
use App\Infrastructure\Http\Request;
use App\Infrastructure\Http\Response;
use App\Infrastructure\Http\View;

use function App\Infrastructure\Http\t;

/**
 * Internal side of the online offer acceptance (Migration 205): create or
 * regenerate the public link of an offer, switch the online acceptance per
 * offer, and the settings page (default for new offers, notification address).
 */
final class OfferOnlineAcceptanceController
{
    public function __construct(
        private readonly CommandBus $commands,
        private readonly OfferRepositoryInterface $offers,
        private readonly OfferAcceptanceTokenIssuer $issuer,
        private readonly OfferAcceptanceSettingsRepositoryInterface $settings,
    ) {
    }

    public function createLink(Request $request): void
    {
        $this->issueLink($request->param('id'), false);
    }

    public function regenerateLink(Request $request): void
    {
        $this->issueLink($request->param('id'), true);
    }

    public function enable(Request $request): void
    {
        $this->setEnabled($request->param('id'), true);
    }

    public function disable(Request $request): void
    {
        $this->setEnabled($request->param('id'), false);
    }

    public function editSettings(Request $request): void
    {
        echo View::page('settings/offer-acceptance', [
            'settings' => $this->settings->get(),
            'errors' => [],
            'old' => [],
        ], activeNav: 'settings-online-annahme', title: t('settings.offer_acceptance.title'));
    }

    public function updateSettings(Request $request): void
    {
        try {
            $this->commands->dispatch(new UpdateOfferAcceptanceSettings(
                defaultOnlineAcceptanceEnabled: $request->input('default_online_acceptance_enabled') === '1',
                notificationEmail: $request->input('notification_email'),
                pdfQrCodeEnabled: $request->input('pdf_qr_code_enabled') === '1',
            ));
            Flash::success(t('settings.offer_acceptance.flash.saved'));
            Response::redirect('/einstellungen/online-annahme');
        } catch (ValidationException $e) {
            echo View::page('settings/offer-acceptance', [
                'settings' => $this->settings->get(),
                'errors' => $e->errors(),
                'old' => $request->post,
            ], activeNav: 'settings-online-annahme', title: t('settings.offer_acceptance.title'));
        }
    }

    private function issueLink(string $offerId, bool $forceNew): void
    {
        $offer = $this->offers->findById($offerId);
        if ($offer === null) {
            Response::notFound();

            return;
        }

        if (!OfferAcceptanceEligibility::canOfferLink($offer)) {
            Flash::error(t('offers.online_acceptance.flash.link_not_possible'));
        } else {
            $this->issuer->issue($offer->id, $forceNew);
            Flash::success(t($forceNew ? 'offers.online_acceptance.flash.link_regenerated' : 'offers.online_acceptance.flash.link_created'));
        }

        Response::redirect('/angebote/' . $offer->id);
    }

    private function setEnabled(string $offerId, bool $enabled): void
    {
        try {
            $this->commands->dispatch(new SetOfferOnlineAcceptance($offerId, $enabled));
            Flash::success(t($enabled ? 'offers.online_acceptance.flash.enabled' : 'offers.online_acceptance.flash.disabled'));
        } catch (NotFoundException $e) {
            Response::notFound($e->getMessage());

            return;
        }

        Response::redirect('/angebote/' . $offerId);
    }
}
