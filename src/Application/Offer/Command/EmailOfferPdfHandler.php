<?php

declare(strict_types=1);

namespace App\Application\Offer\Command;

use App\Application\Command\CommandHandlerInterface;
use App\Application\Command\CommandInterface;
use App\Application\Mail\EmailTemplateRenderer;
use App\Application\Offer\Query\GetOffer;
use App\Application\Offer\Query\GetOfferHandler;
use App\Application\Offer\Query\OfferDetail;
use App\Domain\Exception\ValidationException;
use App\Domain\Mail\EmailTemplateKey;
use App\Domain\Mail\MailCategory;
use App\Domain\Settings\CompanySettingsRepositoryInterface;
use App\Domain\Settings\LegalSettingsRepositoryInterface;
use App\Domain\DocumentStorage\DocumentType;
use App\Domain\Offer\OfferStatus;
use App\Domain\Settings\OfferPdfSettingsRepositoryInterface;
use App\Domain\Settings\PdfDesignSettingsRepositoryInterface;
use App\Infrastructure\DocumentStorage\DocumentStoragePusher;
use App\Infrastructure\Mail\MailAttachment;
use App\Infrastructure\Mail\MailerInterface;
use App\Infrastructure\Pdf\OfferPdfGenerator;

use function App\Infrastructure\Http\e;

/**
 * Verschickt ein Angebot (siehe OfferPdfGenerator, auch für den Download
 * unter OfferController::exportPdf genutzt) als PDF-Anhang per E-Mail,
 * analog zu EmailPackingListPdfHandler (Vermietungen) — nutzt dieselbe
 * Mailer-Infrastruktur (MailerInterface/SmtpMailer).
 */
final class EmailOfferPdfHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly GetOfferHandler $getOfferHandler,
        private readonly CompanySettingsRepositoryInterface $companySettings,
        private readonly LegalSettingsRepositoryInterface $legalSettings,
        private readonly OfferPdfSettingsRepositoryInterface $offerPdfSettings,
        private readonly PdfDesignSettingsRepositoryInterface $pdfDesignSettings,
        private readonly \App\Domain\Settings\PdfLayout\PdfLayoutSettingsRepositoryInterface $pdfLayoutSettings,
        private readonly OfferPdfGenerator $pdfGenerator,
        private readonly MailerInterface $mailer,
        private readonly EmailTemplateRenderer $templateRenderer,
        private readonly DocumentStoragePusher $documentStoragePusher,
        // Migration 205: link to the online acceptance in the offer email.
        private readonly ?\App\Application\Offer\OnlineAcceptance\OfferAcceptanceTokenIssuer $acceptanceTokens = null,
        private readonly ?\App\Application\Offer\OnlineAcceptance\OfferAcceptanceUrlBuilder $acceptanceUrls = null,
        // Migration 206: {{portal_link}} / {{portal_link_html}}
        private readonly ?\App\Application\CustomerPortal\CustomerPortalUrls $portalUrls = null,
    ) {
    }

    public function handle(CommandInterface $command): mixed
    {
        assert($command instanceof EmailOfferPdf);

        $recipient = trim($command->recipientEmail);
        if ($recipient === '' || filter_var($recipient, FILTER_VALIDATE_EMAIL) === false) {
            throw new ValidationException(['recipient_email' => 'Bitte eine gültige E-Mail-Adresse angeben.']);
        }

        $detail = $this->getOfferHandler->handle(new GetOffer($command->offerId));
        $companySettings = $this->companySettings->get();
        $legalSettings = $this->legalSettings->get();
        $offerPdfSettings = $this->offerPdfSettings->get();
        $pdfDesignSettings = $this->pdfDesignSettings->get();
        $layout = $this->pdfLayoutSettings->getForDocumentType(\App\Domain\Settings\PdfLayout\PdfDocumentType::Offer);

        $pdf = $this->pdfGenerator->generate($detail, $companySettings, $legalSettings, $offerPdfSettings, $pdfDesignSettings, $layout);
        $filename = 'Angebot-' . strtoupper(substr($detail->offer->id, 0, 8)) . '.pdf';

        // Synchroner Push auf konfigurierte Ziellaufwerke (siehe
        // DocumentStoragePusher) — nur bei bereits versendeten Angeboten,
        // Entwürfe werden bewusst nicht gepusht (siehe Projektdokumentation).
        if ($detail->offer->status === OfferStatus::Sent) {
            $this->documentStoragePusher->push(
                DocumentType::Offer,
                $detail->offer->id,
                $pdf,
                $filename,
                ['{number}' => $detail->offer->id],
            );
        }

        $variables = $this->buildTemplateVariables($command, $detail);
        $rendered = $this->templateRenderer->render(EmailTemplateKey::OfferPdf, $variables);

        $attachments = [new MailAttachment($filename, 'application/pdf', $pdf)];
        if ($rendered->logoAttachment !== null) {
            $attachments[] = $rendered->logoAttachment;
        }

        $this->mailer->send(
            $recipient,
            $rendered->subject,
            $rendered->textBody,
            $attachments,
            $rendered->htmlBody,
            MailCategory::OfferPdf,
        );

        return null;
    }

    /** @return array<string, string> */
    private function buildTemplateVariables(EmailOfferPdf $command, OfferDetail $detail): array
    {
        $offer = $detail->offer;

        // Führendes ", " statt eines eigenen Platzhalters für den Namen
        // allein, damit "Guten Tag{{customer_name}}," (siehe Vorlage) sowohl
        // ohne Kunde ("Guten Tag,") als auch mit Kunde ("Guten Tag, Max
        // Mustermann,") grammatikalisch korrekt bleibt.
        $customerName = $detail->customer !== null ? ', ' . e($detail->customer->displayName()) : '';

        $locationLine = $offer->eventLocation !== null && trim($offer->eventLocation) !== ''
            ? 'Ort: ' . e($offer->eventLocation) . '<br>'
            : '';

        $validUntilLine = $offer->validUntil !== null
            ? 'Gültig bis: ' . e($offer->validUntil->format('d.m.Y'))
            : '';

        $note = $command->note !== null ? trim($command->note) : '';
        $noteHtml = $note !== ''
            ? '<p><strong>Anmerkung:</strong><br>' . nl2br(e($note)) . '</p>'
            : '';

        $acceptLink = $this->acceptLink($detail);

        return [
            'accept_link' => $acceptLink !== null ? e($acceptLink) : '',
            'accept_link_html' => $acceptLink !== null
                ? '<p>Sie können das Angebot auch online ansehen und mit wenigen Klicks annehmen:<br><a href="' . e($acceptLink) . '">' . e($acceptLink) . '</a></p>'
                : '',
            ...($this->portalUrls?->mailVariables() ?? ['portal_link' => '', 'portal_link_html' => '']),
            'customer_name' => $customerName,
            'location_line' => $locationLine,
            // Zeitraum optional (siehe Migration 102) — ohne Zeitraum bleibt
            // die im Vorlagentext fest enthaltene Beschriftung "Zeitraum:"
            // stehen, der Wert wird dann als "nicht festgelegt" ausgegeben.
            'date_range' => $offer->startDate !== null && $offer->endDate !== null
                ? $offer->startDate->format('d.m.Y') . ' - ' . $offer->endDate->format('d.m.Y')
                : 'nicht festgelegt',
            'valid_until_line' => $validUntilLine,
            'note_html' => $noteHtml,
        ];
    }

    /** Public link to view and accept the offer, null if online acceptance is not possible for it (Migration 205). */
    private function acceptLink(OfferDetail $detail): ?string
    {
        if ($this->acceptanceTokens === null || $this->acceptanceUrls === null || !$this->acceptanceUrls->isConfigured()) {
            return null;
        }
        if (!\App\Application\Offer\OnlineAcceptance\OfferAcceptanceEligibility::canOfferLink($detail->offer)) {
            return null;
        }

        return $this->acceptanceUrls->url($this->acceptanceTokens->issue($detail->offer->id));
    }
}
