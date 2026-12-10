<?php

declare(strict_types=1);

namespace App\Application\Subrental\Command;

use App\Application\Command\CommandHandlerInterface;
use App\Application\Command\CommandInterface;
use App\Application\Subrental\Query\GetSubrental;
use App\Application\Subrental\Query\GetSubrentalHandler;
use App\Domain\Customer\CustomerRepositoryInterface;
use App\Domain\Exception\ValidationException;
use App\Domain\Mail\MailCategory;
use App\Domain\Settings\CompanySettingsRepositoryInterface;
use App\Infrastructure\Mail\MailAttachment;
use App\Infrastructure\Mail\MailerInterface;
use App\Infrastructure\Pdf\SubrentalOrderPdfGenerator;

/**
 * Sends the order PDF of a subrental to the supplier (address editable in
 * the form, default: e-mail of the supplier). Uses GetSubrentalHandler
 * directly, like EmailPackingListPdfHandler does with GetRentalHandler.
 */
final class EmailSubrentalOrderHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly GetSubrentalHandler $getSubrental,
        private readonly CustomerRepositoryInterface $customers,
        private readonly CompanySettingsRepositoryInterface $companySettings,
        private readonly SubrentalOrderPdfGenerator $pdfGenerator,
        private readonly MailerInterface $mailer,
    ) {
    }

    public function handle(CommandInterface $command): mixed
    {
        assert($command instanceof EmailSubrentalOrder);

        $recipient = trim($command->recipient);
        if ($recipient === '' || filter_var($recipient, FILTER_VALIDATE_EMAIL) === false) {
            throw new ValidationException(['recipient' => 'Bitte eine gültige E-Mail-Adresse angeben.']);
        }

        $detail = $this->getSubrental->handle(new GetSubrental($command->id));
        $subrental = $detail->entry->subrental;
        $organizer = $detail->entry->rental !== null ? $this->customers->findById($detail->entry->rental->customerId) : null;
        $company = $this->companySettings->get();
        $pdf = $this->pdfGenerator->generate($detail, $company, $organizer);

        $lines = [
            'Guten Tag,',
            '',
            'anbei unsere Mietanfrage / Bestellung ' . $subrental->subrentalNumber
                . ' für den Zeitraum ' . $subrental->rentFrom->format('d.m.Y') . ' bis ' . $subrental->rentUntil->format('d.m.Y') . '.',
            'Rückgabe bis: ' . $subrental->returnDueAt->format('d.m.Y, H:i') . ' Uhr.',
        ];
        if ($subrental->directBilling) {
            $lines[] = 'Bitte stellen Sie die Rechnung direkt an den Veranstalter (Anschrift siehe PDF).';
        }
        $note = trim((string) $command->note);
        if ($note !== '') {
            $lines[] = '';
            $lines[] = $note;
        }
        $lines[] = '';
        $lines[] = 'Bitte bestätigen Sie uns die Verfügbarkeit.';
        $lines[] = '';
        $lines[] = 'Mit freundlichen Grüßen';
        $lines[] = (string) ($company->name ?? '');

        $this->mailer->send(
            $recipient,
            'Mietanfrage / Bestellung ' . $subrental->subrentalNumber . ($company->name !== null ? ' – ' . $company->name : ''),
            implode("\n", $lines),
            [new MailAttachment('Bestellung-' . $subrental->subrentalNumber . '.pdf', 'application/pdf', $pdf)],
            null,
            MailCategory::SubrentalOrder,
        );

        return null;
    }
}
