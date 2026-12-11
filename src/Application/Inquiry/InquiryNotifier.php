<?php

declare(strict_types=1);

namespace App\Application\Inquiry;

use App\Application\Mail\EmailTemplateRenderer;
use App\Domain\Inquiry\Inquiry;
use App\Domain\Inquiry\InquiryItem;
use App\Domain\Mail\EmailTemplateKey;
use App\Domain\Mail\MailCategory;
use App\Domain\Offer\OfferAcceptanceSettingsRepositoryInterface;
use App\Domain\Settings\IntegrationBaseSettingsRepositoryInterface;
use App\Infrastructure\Mail\MailerInterface;
use Throwable;

use function App\Infrastructure\Http\e;

/**
 * Internal mail about a new inquiry (Migration 206), to the same address as
 * the customer responses to offers (Einstellungen › Online-Annahme). Mail
 * errors are logged; the inquiry is stored either way.
 */
class InquiryNotifier
{
    public function __construct(
        private readonly OfferAcceptanceSettingsRepositoryInterface $settings,
        private readonly MailerInterface $mailer,
        private readonly EmailTemplateRenderer $templates,
        private readonly IntegrationBaseSettingsRepositoryInterface $baseSettings,
    ) {
    }

    /** @param InquiryItem[] $items */
    public function notify(Inquiry $inquiry, array $items): void
    {
        $address = trim((string) $this->settings->get()->notificationEmail);
        if ($address === '' || filter_var($address, FILTER_VALIDATE_EMAIL) === false) {
            return;
        }

        try {
            $details = [];
            if ($inquiry->startDate !== null && $inquiry->endDate !== null) {
                $details[] = 'Zeitraum: ' . $inquiry->startDate->format('d.m.Y') . ' - ' . $inquiry->endDate->format('d.m.Y');
            }
            if ($inquiry->eventLocation !== null) {
                $details[] = 'Ort: ' . e($inquiry->eventLocation);
            }
            if ($inquiry->eventType !== null) {
                $details[] = 'Art: ' . e($inquiry->eventType);
            }
            $details[] = 'E-Mail: ' . e($inquiry->email) . ($inquiry->phone !== null ? ', Telefon: ' . e($inquiry->phone) : '');

            $itemsHtml = '';
            if ($items !== []) {
                $itemsHtml = '<ul>' . implode('', array_map(
                    static fn (InquiryItem $item): string => '<li>' . $item->quantity . ' × ' . e($item->articleName) . '</li>',
                    $items,
                )) . '</ul>';
            }

            $baseUrl = rtrim(trim((string) $this->baseSettings->get()->baseUrl), '/');
            $rendered = $this->templates->render(EmailTemplateKey::InquiryReceived, [
                'name' => e($inquiry->displayName()),
                'source' => e($inquiry->source->label()),
                'details_html' => '<p>' . implode('<br>', $details) . '</p>',
                'items_html' => $itemsHtml,
                'message_html' => $inquiry->message !== null ? '<p>' . nl2br(e($inquiry->message)) . '</p>' : '',
                'link' => $baseUrl !== '' ? e($baseUrl . '/anfragen/' . $inquiry->id) : '',
            ]);
            $attachments = $rendered->logoAttachment !== null ? [$rendered->logoAttachment] : [];
            $this->mailer->send($address, $rendered->subject, $rendered->textBody, $attachments, $rendered->htmlBody, MailCategory::InquiryReceived);
        } catch (Throwable $e) {
            error_log('Inquiry notification failed: ' . $e->getMessage());
        }
    }
}
