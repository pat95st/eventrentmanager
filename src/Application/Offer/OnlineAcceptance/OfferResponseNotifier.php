<?php

declare(strict_types=1);

namespace App\Application\Offer\OnlineAcceptance;

use App\Application\Mail\EmailTemplateRenderer;
use App\Application\Offer\Query\GetOffer;
use App\Application\Offer\Query\GetOfferHandler;
use App\Application\OrderConfirmation\Query\GetOrderConfirmation;
use App\Application\OrderConfirmation\Query\GetOrderConfirmationHandler;
use App\Domain\Mail\EmailTemplateKey;
use App\Domain\Mail\MailCategory;
use App\Domain\Offer\OfferAcceptanceSettingsRepositoryInterface;
use App\Domain\Offer\OfferCustomerResponse;
use App\Domain\Offer\OfferCustomerResponseKind;
use App\Domain\Settings\CompanySettingsRepositoryInterface;
use App\Domain\Settings\IntegrationBaseSettingsRepositoryInterface;
use App\Domain\Settings\PdfDesignSettingsRepositoryInterface;
use App\Domain\Settings\PdfLayout\PdfDocumentType;
use App\Domain\Settings\PdfLayout\PdfLayoutSettingsRepositoryInterface;
use App\Infrastructure\Mail\MailAttachment;
use App\Infrastructure\Mail\MailerInterface;
use App\Infrastructure\Pdf\OrderConfirmationPdfGenerator;
use Throwable;

use function App\Infrastructure\Http\e;

/**
 * Mails about a customer response to an offer (Migration 205):
 *  - after an online acceptance, the customer receives the order
 *    confirmation as PDF (template OrderConfirmationAccepted), sent to the
 *    contact of the offer, otherwise to the customer address;
 *  - every response (acceptance, decline, change request) is reported to the
 *    internal address from the online acceptance settings.
 *
 * Mail errors never undo the response: they are logged and swallowed, the
 * response is already stored and visible on the offer page.
 */
final class OfferResponseNotifier implements OfferResponseNotifierInterface
{
    public function __construct(
        private readonly GetOfferHandler $offers,
        private readonly GetOrderConfirmationHandler $orderConfirmations,
        private readonly OfferAcceptanceSettingsRepositoryInterface $settings,
        private readonly CompanySettingsRepositoryInterface $companySettings,
        private readonly PdfDesignSettingsRepositoryInterface $pdfDesignSettings,
        private readonly PdfLayoutSettingsRepositoryInterface $pdfLayoutSettings,
        private readonly OrderConfirmationPdfGenerator $pdfGenerator,
        private readonly MailerInterface $mailer,
        private readonly EmailTemplateRenderer $templateRenderer,
        private readonly IntegrationBaseSettingsRepositoryInterface $baseSettings,
        private readonly ?OfferAcceptanceUrlBuilder $urls = null,
        // Migration 206: {{portal_link}} / {{portal_link_html}}
        private readonly ?\App\Application\CustomerPortal\CustomerPortalUrls $portalUrls = null,
    ) {
    }

    public function notify(OfferCustomerResponse $response, string $token, ?string $customerCopyAddress = null): void
    {
        if ($response->kind === OfferCustomerResponseKind::Accepted) {
            $this->guard(fn () => $this->sendOrderConfirmation($response, $token, $customerCopyAddress));
        }
        $this->guard(fn () => $this->sendInternal($response));
    }

    private function sendOrderConfirmation(OfferCustomerResponse $response, string $token, ?string $customerCopyAddress): void
    {
        if ($response->orderConfirmationId === null) {
            return;
        }

        $offer = $this->offers->handle(new GetOffer($response->offerId));
        $recipient = $offer->contact?->email;
        if ($recipient === null || trim($recipient) === '') {
            $recipient = $offer->customer?->email;
        }
        $recipients = array_values(array_unique(array_filter(
            [trim((string) $recipient), trim((string) $customerCopyAddress)],
            static fn (string $address) => $address !== '' && filter_var($address, FILTER_VALIDATE_EMAIL) !== false,
        )));
        if ($recipients === []) {
            return;
        }

        $detail = $this->orderConfirmations->handle(new GetOrderConfirmation($response->orderConfirmationId));
        $pdf = $this->pdfGenerator->generate(
            $detail,
            $this->companySettings->get(),
            $this->pdfDesignSettings->get(),
            $this->pdfLayoutSettings->getForDocumentType(PdfDocumentType::OrderConfirmation),
        );
        $filename = 'Auftragsbestaetigung-' . $detail->orderConfirmation->orderConfirmationNumber . '.pdf';

        $o = $offer->offer;
        $rendered = $this->templateRenderer->render(EmailTemplateKey::OrderConfirmationAccepted, [
            'customer_name' => $offer->customer !== null ? ', ' . e($offer->customer->displayName()) : '',
            'signer_name' => e((string) $response->signerName),
            'offer_number' => e($o->offerNumber),
            'order_confirmation_number' => e($detail->orderConfirmation->orderConfirmationNumber),
            'location_line' => $o->eventLocation !== null && trim($o->eventLocation) !== '' ? 'Ort: ' . e($o->eventLocation) . '<br>' : '',
            'date_range' => $o->startDate !== null && $o->endDate !== null
                ? $o->startDate->format('d.m.Y') . ' - ' . $o->endDate->format('d.m.Y')
                : 'nicht festgelegt',
            'link' => $this->urls !== null && $this->urls->isConfigured() ? e($this->urls->url($token)) : '',
            ...($this->portalUrls?->mailVariables() ?? ['portal_link' => '', 'portal_link_html' => '']),
        ]);

        $attachments = [new MailAttachment($filename, 'application/pdf', $pdf)];
        if ($rendered->logoAttachment !== null) {
            $attachments[] = $rendered->logoAttachment;
        }

        foreach ($recipients as $address) {
            $this->mailer->send($address, $rendered->subject, $rendered->textBody, $attachments, $rendered->htmlBody, MailCategory::OrderConfirmationAccepted);
        }
    }

    private function sendInternal(OfferCustomerResponse $response): void
    {
        $address = trim((string) $this->settings->get()->notificationEmail);
        if ($address === '' || filter_var($address, FILTER_VALIDATE_EMAIL) === false) {
            return;
        }

        $offer = $this->offers->handle(new GetOffer($response->offerId));
        $orderConfirmationNumber = null;
        if ($response->orderConfirmationId !== null) {
            $orderConfirmationNumber = $this->orderConfirmations->handle(new GetOrderConfirmation($response->orderConfirmationId))
                ->orderConfirmation->orderConfirmationNumber;
        }

        $message = trim((string) $response->message);
        $messageLabel = $response->kind === OfferCustomerResponseKind::Declined ? 'Begründung' : 'Nachricht';
        $baseUrl = rtrim((string) $this->baseSettings->get()->baseUrl, '/');

        $rendered = $this->templateRenderer->render(EmailTemplateKey::OfferCustomerResponse, [
            'offer_number' => e($offer->offer->offerNumber),
            'customer_name' => e($offer->customer?->displayName() ?? '–'),
            'response' => e($response->kind->label()),
            'signer_name_line' => $response->signerName !== null ? 'Angenommen von: ' . e($response->signerName) . '<br>' : '',
            'message_html' => $message !== '' ? '<p><strong>' . $messageLabel . ':</strong><br>' . nl2br(e($message)) . '</p>' : '',
            'order_confirmation_line' => $orderConfirmationNumber !== null ? 'Auftragsbestätigung: ' . e($orderConfirmationNumber) . '<br>' : '',
            'link' => e($baseUrl . '/angebote/' . $offer->offer->id),
        ]);

        $attachments = $rendered->logoAttachment !== null ? [$rendered->logoAttachment] : [];
        $this->mailer->send($address, $rendered->subject, $rendered->textBody, $attachments, $rendered->htmlBody, MailCategory::OfferCustomerResponse);
    }

    private function guard(callable $send): void
    {
        try {
            $send();
        } catch (Throwable $e) {
            error_log('[Materialverleih] Mail zur Angebotsrückmeldung konnte nicht verschickt werden: ' . $e->getMessage());
        }
    }
}
