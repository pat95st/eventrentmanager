<?php

declare(strict_types=1);

namespace App\Application\Inquiry;

use App\Application\Command\CommandHandlerInterface;
use App\Application\Command\CommandInterface;
use App\Domain\CustomerPortal\CustomerPortalCatalogRepositoryInterface;
use App\Domain\Exception\ValidationException;
use App\Domain\Inquiry\Inquiry;
use App\Domain\Inquiry\InquiryItem;
use App\Domain\Inquiry\InquiryRepositoryInterface;
use App\Domain\Inquiry\InquirySource;
use App\Domain\Inquiry\InquiryStatus;
use App\Shared\Uuid;
use DateTimeImmutable;

/**
 * Stores an inquiry from the customer portal or the public form
 * (Migration 206) and reports it to the internal address. Requested
 * articles must be visible in the portal catalog.
 */
final class SubmitInquiryHandler implements CommandHandlerInterface
{
    public const MAX_MESSAGE_LENGTH = 5000;
    public const MAX_ITEMS = 50;
    public const MAX_QUANTITY = 999;

    public function __construct(
        private readonly InquiryRepositoryInterface $inquiries,
        private readonly CustomerPortalCatalogRepositoryInterface $catalog,
        private readonly ?InquiryNotifier $notifier = null,
    ) {
    }

    public function handle(CommandInterface $command): string
    {
        assert($command instanceof SubmitInquiry);

        $errors = [];
        $text = static fn (string $value, int $max): string => mb_substr(trim($value), 0, $max);
        $firstName = $text($command->firstName, 150);
        $lastName = $text($command->lastName, 150);
        $email = $text($command->email, 255);
        $phone = $text($command->phone, 50);
        $message = trim($command->message);

        if ($firstName === '') {
            $errors['first_name'] = 'Bitte einen Vornamen angeben.';
        }
        if ($lastName === '') {
            $errors['last_name'] = 'Bitte einen Nachnamen angeben.';
        }
        if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $errors['email'] = 'Bitte eine gültige E-Mail-Adresse angeben.';
        }
        if ($phone === '' && $command->source === InquirySource::Public) {
            $errors['phone'] = 'Bitte eine Telefonnummer angeben.';
        }
        if ($command->source === InquirySource::Public && !$command->privacyAccepted) {
            $errors['privacy'] = 'Bitte bestätigen Sie, dass Sie die Datenschutzerklärung gelesen haben.';
        }
        if (mb_strlen($message) > self::MAX_MESSAGE_LENGTH) {
            $errors['message'] = 'Die Nachricht darf höchstens ' . self::MAX_MESSAGE_LENGTH . ' Zeichen lang sein.';
        }

        $start = $this->date($command->startDate);
        $end = $this->date($command->endDate);
        if ($start === null) {
            $errors['start_date'] = 'Bitte ein gültiges Startdatum angeben.';
        } elseif ($start < new DateTimeImmutable('today')) {
            $errors['start_date'] = 'Das Startdatum darf nicht in der Vergangenheit liegen.';
        }
        if ($end === null) {
            $errors['end_date'] = 'Bitte ein gültiges Enddatum angeben.';
        } elseif ($start !== null && $end < $start) {
            $errors['end_date'] = 'Das Enddatum darf nicht vor dem Startdatum liegen.';
        }

        $catalog = [];
        foreach ($this->catalog->visibleEntries() as $entry) {
            $catalog[$entry['id']] = $entry['name'];
        }
        $requested = [];
        foreach ($command->items as $articleId => $quantity) {
            $quantity = trim((string) $quantity);
            if ($quantity === '' || $quantity === '0') {
                continue;
            }
            if (!isset($catalog[(string) $articleId]) || !ctype_digit($quantity) || (int) $quantity > self::MAX_QUANTITY) {
                $errors['items'] = 'Bitte für die gewünschten Artikel eine Menge zwischen 1 und ' . self::MAX_QUANTITY . ' angeben.';
                continue;
            }
            $requested[(string) $articleId] = (int) $quantity;
        }
        if (count($requested) > self::MAX_ITEMS) {
            $errors['items'] = 'Bitte höchstens ' . self::MAX_ITEMS . ' verschiedene Artikel anfragen.';
        }

        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        $optional = static fn (string $value, int $max): ?string => trim($value) !== '' ? mb_substr(trim($value), 0, $max) : null;
        $inquiry = new Inquiry(
            id: Uuid::v4(),
            customerId: $command->customerId,
            source: $command->source,
            status: InquiryStatus::New,
            companyName: $optional($command->companyName, 255),
            firstName: $firstName,
            lastName: $lastName,
            email: $email,
            phone: $phone !== '' ? $phone : null,
            street: $optional($command->street, 255),
            postalCode: $optional($command->postalCode, 20),
            city: $optional($command->city, 150),
            eventType: $optional($command->eventType, 255),
            eventLocation: $optional($command->eventLocation, 255),
            startDate: $start,
            endDate: $end,
            message: $message !== '' ? $message : null,
            offerId: null,
            ipAddress: $command->ipAddress,
            createdAt: new DateTimeImmutable(),
        );
        $this->inquiries->save($inquiry);

        $items = [];
        $sort = 0;
        foreach ($requested as $articleId => $quantity) {
            $items[] = new InquiryItem(Uuid::v4(), $inquiry->id, $articleId, $catalog[$articleId], $quantity, $sort++);
        }
        if ($items !== []) {
            $this->inquiries->replaceItems($inquiry->id, $items);
        }

        $this->notifier?->notify($inquiry, $items);

        return $inquiry->id;
    }

    private function date(string $value): ?DateTimeImmutable
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', trim($value));

        return $date !== false && $date->format('Y-m-d') === trim($value) ? $date : null;
    }
}
