<?php

declare(strict_types=1);

namespace App\Application\Damage\Command;

use App\Application\Command\CommandHandlerInterface;
use App\Application\Command\CommandInterface;
use App\Application\Damage\DamageLabels;
use App\Application\Mail\EmailTemplateRenderer;
use App\Domain\Damage\Damage;
use App\Domain\Damage\DamageRepositoryInterface;
use App\Domain\Deposit\Money;
use App\Domain\Exception\NotFoundException;
use App\Domain\Exception\ValidationException;
use App\Domain\Mail\EmailTemplateKey;
use App\Domain\Mail\MailCategory;
use App\Domain\Rental\RentalRepositoryInterface;
use App\Infrastructure\Mail\MailerInterface;

/**
 * Sends the template "Fehlendes Zubehör" (EmailTemplateKey::MissingAccessories)
 * with the open accessory damages of an event that are not billed yet:
 * material, missing pieces, replacement value and deadline. Sent manually
 * from the event page, so the staff can call the customer first.
 */
final class EmailMissingAccessoriesHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly RentalRepositoryInterface $rentals,
        private readonly DamageRepositoryInterface $damages,
        private readonly DamageLabels $labels,
        private readonly MailerInterface $mailer,
        private readonly EmailTemplateRenderer $templateRenderer,
    ) {
    }

    public function handle(CommandInterface $command): mixed
    {
        assert($command instanceof EmailMissingAccessories);

        $recipient = trim($command->recipientEmail);
        if ($recipient === '' || filter_var($recipient, FILTER_VALIDATE_EMAIL) === false) {
            throw new ValidationException(['recipient_email' => 'Bitte eine gültige E-Mail-Adresse angeben.']);
        }
        $rental = $this->rentals->findById($command->rentalId)
            ?? throw new NotFoundException('Die Veranstaltung wurde nicht gefunden.');

        $damages = self::openAccessoryDamages($this->damages->findByRental($rental->id));
        if ($damages === []) {
            throw new ValidationException(['recipient_email' => 'Für diese Veranstaltung fehlt kein Zubehör (mehr).']);
        }

        $rendered = $this->templateRenderer->render(EmailTemplateKey::MissingAccessories, $this->variables($damages, (string) $this->labels->customer($rental->customerId), $rental->eventName));
        $this->mailer->send(
            $recipient,
            $rendered->subject,
            $rendered->textBody,
            $rendered->logoAttachment !== null ? [$rendered->logoAttachment] : [],
            $rendered->htmlBody,
            MailCategory::MissingAccessories,
        );

        return null;
    }

    /**
     * Accessory damages the customer is asked about: open and not billed yet.
     *
     * @param Damage[] $damages
     * @return list<Damage>
     */
    public static function openAccessoryDamages(array $damages): array
    {
        return array_values(array_filter(
            $damages,
            static fn (Damage $d) => $d->acceptsAccessoryReturn() && $d->invoiceId === null,
        ));
    }

    private static function e(?string $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /**
     * @param list<Damage> $damages
     * @return array<string, string>
     */
    private function variables(array $damages, string $customerName, string $eventName): array
    {
        $rows = '';
        $totalCents = 0;
        $earliest = null;
        foreach ($damages as $damage) {
            $amount = $damage->billableAmount();
            $totalCents += Money::toCents($amount) ?? 0;
            $deadline = $damage->accessoryReturnDeadline;
            if ($deadline !== null && ($earliest === null || $deadline < $earliest)) {
                $earliest = $deadline;
            }
            $material = (string) ($this->labels->article($damage->articleId) ?? '');
            $unit = $this->labels->unitNumber($damage->inventoryNumberId);
            $rows .= '<tr>'
                . '<td>' . self::e($damage->accessoryQuantity . '× ' . $damage->accessoryDescription) . '</td>'
                . '<td>' . self::e($material . ($unit !== null ? ' (' . $unit . ')' : '')) . '</td>'
                . '<td style="text-align:right">' . self::e($amount !== null ? Money::format((int) Money::toCents($amount)) : '–') . '</td>'
                . '<td>' . self::e($deadline?->format('d.m.Y') ?? '–') . '</td>'
                . '</tr>';
        }
        $table = '<table cellpadding="4" style="border-collapse:collapse"><thead><tr>'
            . '<th align="left">Zubehör</th><th align="left">zu Material</th><th align="right">Ersatzwert</th><th align="left">Nachlieferung bis</th>'
            . '</tr></thead><tbody>' . $rows . '</tbody></table>';

        return [
            'customer_name' => self::e($customerName),
            'event_name' => self::e($eventName),
            'items_html' => $table,
            'total_amount' => Money::format($totalCents),
            'deadline_line' => $earliest !== null
                ? '<p>Falls das Zubehör noch bei Ihnen oder am Veranstaltungsort liegt, bringen Sie es bitte bis zum <strong>' . self::e($earliest->format('d.m.Y')) . '</strong> zurück.</p>'
                : '',
        ];
    }
}
