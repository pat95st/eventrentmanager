<?php

declare(strict_types=1);

namespace App\Application\Inspection;

use App\Domain\Inspection\InspectionRightRepositoryInterface;
use App\Domain\Inspection\InspectionType;
use App\Domain\Mail\MailCategory;
use App\Domain\Push\PushSettingsRepositoryInterface;
use App\Domain\Push\PushSubscriptionRepositoryInterface;
use App\Domain\User\User;
use App\Domain\User\UserRepositoryInterface;
use App\Infrastructure\Mail\MailerInterface;
use App\Infrastructure\Push\WebPushSender;
use DateTimeImmutable;
use Throwable;

/**
 * Sends inspection notifications by e-mail and (if the user subscribed) as
 * web push. Errors of single recipients are logged and do not abort the rest.
 */
final class InspectionNotifier
{
    public function __construct(
        private readonly UserRepositoryInterface $users,
        private readonly InspectionRightRepositoryInterface $rights,
        private readonly MailerInterface $mailer,
        private readonly ?PushSettingsRepositoryInterface $pushSettings = null,
        private readonly ?PushSubscriptionRepositoryInterface $pushSubscriptions = null,
    ) {
    }

    /**
     * Recipients for failures of a type: holders of its rights and/or
     * administrators (active users only).
     *
     * @return User[]
     */
    public function failureRecipients(InspectionType $type): array
    {
        $recipients = [];
        $today = new DateTimeImmutable('today');
        if ($type->notifyRightsHolders && $type->rightIds !== []) {
            foreach ($this->rights->holdersOf($type->rightIds) as $userId => $userRights) {
                if (!InspectionAccess::holdsAnyRight($userRights, $type->rightIds, $today)) {
                    continue;
                }
                $user = $this->users->findById($userId);
                if ($user !== null && $user->isActive) {
                    $recipients[$user->id] = $user;
                }
            }
        }
        if ($type->notifyAdmins) {
            foreach ($this->users->findAllActive() as $user) {
                if ($user->isAdministrator()) {
                    $recipients[$user->id] = $user;
                }
            }
        }

        return array_values($recipients);
    }

    /**
     * @param User[] $users
     * @param string[] $extraEmails
     * @return string[] errors
     */
    public function send(array $users, array $extraEmails, string $subject, string $body, string $url): array
    {
        $errors = [];
        $addresses = [];
        foreach ($users as $user) {
            $addresses[strtolower($user->email)] = $user->email;
        }
        foreach ($extraEmails as $email) {
            if (filter_var($email, FILTER_VALIDATE_EMAIL) !== false) {
                $addresses[strtolower($email)] = $email;
            }
        }
        foreach ($addresses as $address) {
            try {
                $this->mailer->send($address, $subject, $body . "\n\n" . $url, [], null, MailCategory::InspectionNotification);
            } catch (Throwable $e) {
                $errors[] = $address . ': ' . $e->getMessage();
                error_log('[Materialverleih] Prüfungs-Benachrichtigung an ' . $address . ' fehlgeschlagen: ' . $e->getMessage());
            }
        }
        $this->push($users, $subject, $body, $url);

        return $errors;
    }

    /** @param User[] $users */
    private function push(array $users, string $title, string $body, string $url): void
    {
        if ($this->pushSettings === null || $this->pushSubscriptions === null || $users === []) {
            return;
        }
        try {
            $settings = $this->pushSettings->get();
            if (!$settings->isConfigured()) {
                return;
            }
            $sender = new WebPushSender((string) $settings->vapidPrivateKeyPem, (string) $settings->vapidPublicKey, (string) $settings->subjectEmail);
            $payload = json_encode(['title' => $title, 'body' => mb_substr($body, 0, 200), 'url' => $url], JSON_THROW_ON_ERROR);
            foreach ($users as $user) {
                foreach ($this->pushSubscriptions->findAllForUser($user->id) as $subscription) {
                    try {
                        if ($sender->send($subscription, $payload)->isGone()) {
                            $this->pushSubscriptions->delete($subscription->id);
                        }
                    } catch (Throwable $e) {
                        error_log('[Materialverleih] Push für Prüfung fehlgeschlagen: ' . $e->getMessage());
                    }
                }
            }
        } catch (Throwable $e) {
            error_log('[Materialverleih] Push für Prüfungen konnte nicht verarbeitet werden: ' . $e->getMessage());
        }
    }
}
