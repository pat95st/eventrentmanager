<?php

declare(strict_types=1);

namespace App\Application\Subrental;

use App\Application\Federation\LocalInstanceInterface;
use App\Domain\Mail\MailCategory;
use App\Domain\Push\PushSettingsRepositoryInterface;
use App\Domain\Push\PushSubscriptionRepositoryInterface;
use App\Domain\Subrental\Subrental;
use App\Domain\Subrental\SubrentalRepositoryInterface;
use App\Domain\Subrental\SubrentalSettingsRepositoryInterface;
use App\Domain\Supplier\SupplierRepositoryInterface;
use App\Domain\User\Permission;
use App\Domain\User\User;
use App\Domain\User\UserRepositoryInterface;
use App\Infrastructure\Mail\MailerInterface;
use App\Infrastructure\Push\WebPushSender;
use DateTimeImmutable;
use Throwable;

/**
 * Reminders for the return deadline to the supplier (cron script
 * bin/send-subrental-reminders.php): once when the deadline is within the
 * configured lead time and once when it has passed. Recipients are all
 * active users with the permission "Fremdanmietungen" (administrators
 * included), by e-mail and, if enabled, as web push.
 */
final class SubrentalReminderSender
{
    public function __construct(
        private readonly SubrentalRepositoryInterface $subrentals,
        private readonly SubrentalSettingsRepositoryInterface $settings,
        private readonly SupplierRepositoryInterface $suppliers,
        private readonly UserRepositoryInterface $users,
        private readonly MailerInterface $mailer,
        private readonly ?PushSettingsRepositoryInterface $pushSettings = null,
        private readonly ?PushSubscriptionRepositoryInterface $pushSubscriptions = null,
        private readonly ?LocalInstanceInterface $instance = null,
    ) {
    }

    /** @return array{sent: int, errors: list<string>} */
    public function run(DateTimeImmutable $now): array
    {
        $settings = $this->settings->get();
        $limit = $now->modify('+' . max(0, $settings->reminderDaysBefore) . ' days');
        $recipients = array_values(array_filter($this->users->findAllActive(), static fn (User $u) => $u->has(Permission::Fremdanmietungen)));
        $sent = 0;
        $errors = [];

        foreach ($this->subrentals->findAwaitingReturnDueBefore($limit) as $subrental) {
            $overdue = $subrental->returnDueAt < $now;
            if ($overdue ? $subrental->overdueReminderSentAt !== null : $subrental->dueReminderSentAt !== null) {
                continue;
            }
            [$subject, $body] = $this->message($subrental, $overdue);
            $url = $this->url('/fremdanmietungen/' . $subrental->id);
            foreach ($recipients as $user) {
                try {
                    $this->mailer->send($user->email, $subject, $body . "\n\n" . $url, [], null, MailCategory::SubrentalReminder);
                } catch (Throwable $e) {
                    $errors[] = $user->email . ': ' . $e->getMessage();
                }
            }
            if ($settings->pushEnabled) {
                $this->push($recipients, $subject, $body, $url);
            }
            if ($overdue) {
                $subrental->overdueReminderSentAt = $now;
                $subrental->dueReminderSentAt ??= $now;
            } else {
                $subrental->dueReminderSentAt = $now;
            }
            $this->subrentals->save($subrental);
            $sent++;
        }

        return ['sent' => $sent, 'errors' => $errors];
    }

    /** @return array{0: string, 1: string} */
    private function message(Subrental $subrental, bool $overdue): array
    {
        $supplier = $this->suppliers->findById($subrental->supplierId)?->name ?? 'Lieferant';
        $due = $subrental->returnDueAt->format('d.m.Y H:i');
        $subject = $overdue
            ? "Rückgabe überfällig: Fremdanmietung {$subrental->subrentalNumber} ({$supplier})"
            : "Rückgabe fällig: Fremdanmietung {$subrental->subrentalNumber} ({$supplier})";
        $body = $overdue
            ? "Die Rückgabefrist an {$supplier} ist am {$due} abgelaufen. Bitte das Material zurückgeben und die Rückgabe erfassen."
            : "Das fremd angemietete Material muss bis {$due} an {$supplier} zurückgegeben werden.";

        return [$subject, $body];
    }

    private function url(string $path): string
    {
        return $this->instance !== null && $this->instance->hasConfiguredBaseUrl() ? rtrim($this->instance->baseUrl(), '/') . $path : $path;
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
                        error_log('[Materialverleih] Push für Fremdanmietung fehlgeschlagen: ' . $e->getMessage());
                    }
                }
            }
        } catch (Throwable $e) {
            error_log('[Materialverleih] Push für Fremdanmietungen konnte nicht verarbeitet werden: ' . $e->getMessage());
        }
    }
}
