<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Controllers;

use App\Application\Command\CommandBus;
use App\Application\CustomerPortal\CustomerPortalLogin;
use App\Application\CustomerPortal\CustomerPortalReadModelInterface;
use App\Application\CustomerPortal\PublicFormThrottle;
use App\Application\Inquiry\SubmitInquiry;
use App\Application\Invoice\Query\GetInvoice;
use App\Application\InvoiceCorrection\Query\GetInvoiceCorrection;
use App\Application\Offer\OnlineAcceptance\OfferAcceptanceEligibility;
use App\Application\Offer\OnlineAcceptance\OfferAcceptanceTokenIssuer;
use App\Application\Offer\Query\GetOffer;
use App\Application\OrderConfirmation\Query\GetOrderConfirmation;
use App\Application\Query\QueryBus;
use App\Domain\Customer\Customer;
use App\Domain\Customer\CustomerContactRepositoryInterface;
use App\Domain\Customer\CustomerRepositoryInterface;
use App\Domain\CustomerPortal\CustomerPortalCatalogRepositoryInterface;
use App\Domain\CustomerPortal\CustomerPortalSession;
use App\Domain\CustomerPortal\CustomerPortalSettingsRepositoryInterface;
use App\Domain\Exception\ValidationException;
use App\Domain\Inquiry\InquiryRepositoryInterface;
use App\Domain\Inquiry\InquirySource;
use App\Domain\Offer\OfferRepositoryInterface;
use App\Domain\Offer\OfferStatus;
use App\Infrastructure\FileStorage\LocalFileStorage;
use App\Infrastructure\Http\Api\DocumentRenderer;
use App\Infrastructure\Http\Auth\CustomerPortalCookie;
use App\Infrastructure\Http\Request;
use App\Infrastructure\Http\Response;
use App\Infrastructure\Http\View;
use Closure;
use Throwable;

/**
 * Customer portal and public inquiry form (Migration 206), see
 * CustomerPortalLogin for the sign-in. All pages are scoped to the customer
 * of the portal session; documents are only delivered after
 * CustomerPortalReadModelInterface::ownsDocument().
 */
final class CustomerPortalController
{
    /** Inquiries per client and hour (public form) or per customer and hour (portal). */
    private const MAX_PUBLIC_INQUIRIES_PER_HOUR = 5;
    private const MAX_PORTAL_INQUIRIES_PER_HOUR = 20;
    /** Name of the honeypot field; real users never see or fill it. */
    private const HONEYPOT = 'website';

    /**
     * @param Closure(string): array{string, string} $depositReceipt PDF of a deposit transaction: [filename, bytes]
     */
    public function __construct(
        private readonly CommandBus $commands,
        private readonly QueryBus $queries,
        private readonly CustomerPortalLogin $login,
        private readonly CustomerPortalSettingsRepositoryInterface $settings,
        private readonly CustomerPortalReadModelInterface $readModel,
        private readonly CustomerPortalCatalogRepositoryInterface $catalog,
        private readonly CustomerRepositoryInterface $customers,
        private readonly InquiryRepositoryInterface $inquiries,
        private readonly OfferRepositoryInterface $offers,
        private readonly OfferAcceptanceTokenIssuer $acceptanceTokens,
        private readonly PublicFormThrottle $throttle,
        private readonly DocumentRenderer $documents,
        private readonly Closure $depositReceipt,
        private readonly LocalFileStorage $fileStorage,
        private readonly CustomerContactRepositoryInterface $contacts,
    ) {
    }

    // --- Sign-in -----------------------------------------------------------

    public function index(Request $request): void
    {
        if (!$this->portalEnabled()) {
            return;
        }
        $session = $this->login->session(CustomerPortalCookie::read());
        if ($session === null) {
            echo View::render('portal/login', ['state' => null, 'email' => '']);

            return;
        }
        $customer = $this->customer($session);
        if ($customer === null) {
            return;
        }

        $offers = $this->readModel->offers($customer->id);
        $acceptanceLinks = [];
        foreach ($offers as $row) {
            $offer = $this->offers->findById($row['id']);
            if ($offer !== null && $offer->status !== OfferStatus::Draft && OfferAcceptanceEligibility::canHaveLink($offer)) {
                $acceptanceLinks[$offer->id] = '/angebot/' . $this->acceptanceTokens->issue($offer->id);
            }
        }

        echo View::render('portal/documents', [
            'session' => $session,
            'customer' => $customer,
            'offers' => $offers,
            'acceptanceLinks' => $acceptanceLinks,
            'orderConfirmations' => $this->readModel->orderConfirmations($customer->id),
            'invoices' => $this->readModel->invoices($customer->id),
            'corrections' => $this->readModel->corrections($customer->id),
            'deposits' => $this->readModel->depositTransactions($customer->id),
        ]);
    }

    public function requestLink(Request $request): void
    {
        if (!$this->portalEnabled()) {
            return;
        }
        $email = trim((string) $request->input('email', ''));
        $allowed = $this->login->requestLink($email, $this->client());
        echo View::render('portal/login', ['state' => $allowed ? 'sent' : 'limited', 'email' => $email]);
    }

    /**
     * Confirmation page of the sign-in link. Signing in needs a click (POST),
     * so link scanners of mail programs cannot use up the one-time link.
     */
    public function confirmLink(Request $request): void
    {
        if (!$this->portalEnabled()) {
            return;
        }
        $token = $request->param('token');
        echo View::render('portal/login-confirm', ['token' => $token, 'usable' => $this->login->linkUsable($token)]);
    }

    public function signIn(Request $request): void
    {
        if (!$this->portalEnabled()) {
            return;
        }
        $sessionToken = $this->login->signIn(
            $request->param('token'),
            $this->client(),
            isset($_SERVER['HTTP_USER_AGENT']) ? (string) $_SERVER['HTTP_USER_AGENT'] : null,
        );
        if ($sessionToken === null) {
            echo View::render('portal/login-confirm', ['token' => $request->param('token'), 'usable' => false]);

            return;
        }
        session_status() === PHP_SESSION_ACTIVE && session_regenerate_id(true);
        CustomerPortalCookie::write($sessionToken);
        Response::redirect('/portal');
    }

    public function signOut(Request $request): void
    {
        $this->login->signOut(CustomerPortalCookie::read());
        CustomerPortalCookie::clear();
        Response::redirect('/portal');
    }

    // --- Pages -------------------------------------------------------------

    public function rentals(Request $request): void
    {
        [$session, $customer] = $this->requireSession() ?? [null, null];
        if ($customer === null) {
            return;
        }
        echo View::render('portal/rentals', [
            'session' => $session,
            'customer' => $customer,
            'rentals' => $this->readModel->rentals($customer->id),
        ]);
    }

    public function rental(Request $request): void
    {
        [$session, $customer] = $this->requireSession() ?? [null, null];
        if ($customer === null) {
            return;
        }
        $rental = $this->readModel->rental($customer->id, $request->param('id'));
        if ($rental === null) {
            $this->notFound();

            return;
        }
        $ids = $this->readModel->rentalDocumentIds($rental['id']);
        $pick = static fn (array $rows, array $wanted): array => array_values(array_filter($rows, static fn (array $row): bool => in_array($row['id'], $wanted, true)));

        echo View::render('portal/rental', [
            'session' => $session,
            'customer' => $customer,
            'rental' => $rental,
            'items' => $this->readModel->rentalItems($rental['id']),
            'offers' => $pick($this->readModel->offers($customer->id), $ids['offers']),
            'orderConfirmations' => $pick($this->readModel->orderConfirmations($customer->id), $ids['orderConfirmations']),
            'invoices' => $pick($this->readModel->invoices($customer->id), $ids['invoices']),
            'deposits' => array_values(array_filter($this->readModel->depositTransactions($customer->id), static fn (array $row): bool => $row['rentalId'] === $rental['id'])),
        ]);
    }

    public function document(Request $request): void
    {
        [, $customer] = $this->requireSession() ?? [null, null];
        if ($customer === null) {
            return;
        }
        $type = $request->param('type');
        $id = $request->param('id');
        if (!$this->readModel->ownsDocument($customer->id, $type, $id)) {
            $this->notFound();

            return;
        }

        [$filename, $pdf] = match ($type) {
            'offer' => $this->documents->offerPdf($this->queries->ask(new GetOffer($id))),
            'order_confirmation' => $this->documents->orderConfirmationPdf($this->queries->ask(new GetOrderConfirmation($id))),
            'invoice' => $this->documents->invoicePdf($this->queries->ask(new GetInvoice($id))),
            'correction' => $this->documents->correctionPdf($this->queries->ask(new GetInvoiceCorrection($id))),
            default => ($this->depositReceipt)($id),
        };
        Response::inlinePdf($pdf, $filename);
    }

    public function inquiries(Request $request): void
    {
        [$session, $customer] = $this->requireSession() ?? [null, null];
        if ($customer === null) {
            return;
        }
        echo View::render('portal/inquiries', [
            'session' => $session,
            'customer' => $customer,
            'inquiries' => $this->inquiries->findByCustomer($customer->id),
            'sent' => $request->query('gesendet') === '1',
        ]);
    }

    public function newInquiry(Request $request): void
    {
        [$session, $customer] = $this->requireSession() ?? [null, null];
        if ($customer === null) {
            return;
        }
        $this->renderInquiryForm($session, $customer, [], []);
    }

    public function submitInquiry(Request $request): void
    {
        [$session, $customer] = $this->requireSession() ?? [null, null];
        if ($customer === null) {
            return;
        }
        if (!$this->throttle->allow('inquiry_customer', $customer->id, self::MAX_PORTAL_INQUIRIES_PER_HOUR, 60)) {
            $this->renderInquiryForm($session, $customer, ['general' => 'Sie haben in kurzer Zeit sehr viele Anfragen gestellt. Bitte versuchen Sie es später erneut.'], $request->post, 429);

            return;
        }
        try {
            $this->commands->dispatch($this->inquiryCommand($request, InquirySource::Portal, $customer->id));
        } catch (ValidationException $e) {
            $this->renderInquiryForm($session, $customer, $e->errors(), $request->post, 422);

            return;
        }
        Response::redirect('/portal/anfragen?gesendet=1');
    }

    // --- Public inquiry form -----------------------------------------------

    public function publicInquiryForm(Request $request): void
    {
        if (!$this->settings->get()->publicInquiryAvailable()) {
            $this->notFound();

            return;
        }
        echo View::render('portal/inquiry-form', [
            'session' => null,
            'customer' => null,
            'catalog' => $this->catalog->visibleEntries(),
            'errors' => [],
            'old' => [],
            'action' => '/anfrage',
            'sent' => $request->query('gesendet') === '1',
        ]);
    }

    public function submitPublicInquiry(Request $request): void
    {
        if (!$this->settings->get()->publicInquiryAvailable()) {
            $this->notFound();

            return;
        }
        // Bots fill every field: pretend success without storing anything.
        if (trim((string) $request->input(self::HONEYPOT, '')) !== '') {
            Response::redirect('/anfrage?gesendet=1');

            return;
        }
        $render = function (array $errors, int $status) use ($request): void {
            http_response_code($status);
            echo View::render('portal/inquiry-form', [
                'session' => null,
                'customer' => null,
                'catalog' => $this->catalog->visibleEntries(),
                'errors' => $errors,
                'old' => $request->post,
                'action' => '/anfrage',
                'sent' => false,
            ]);
        };
        if (!$this->throttle->allow('inquiry_client', $this->client(), self::MAX_PUBLIC_INQUIRIES_PER_HOUR, 60)) {
            $render(['general' => 'Von Ihrem Anschluss wurden in kurzer Zeit sehr viele Anfragen gesendet. Bitte versuchen Sie es später erneut oder rufen Sie uns an.'], 429);

            return;
        }
        try {
            $this->commands->dispatch($this->inquiryCommand($request, InquirySource::Public, null));
        } catch (ValidationException $e) {
            $render($e->errors(), 422);

            return;
        }
        Response::redirect('/anfrage?gesendet=1');
    }

    /** Image of a catalog article (portal and public form). */
    public function catalogImage(Request $request): void
    {
        if (!$this->settings->get()->enabled) {
            $this->notFound();

            return;
        }
        foreach ($this->catalog->visibleEntries() as $entry) {
            if ($entry['id'] === $request->param('id') && $entry['imagePath'] !== null) {
                $path = $this->fileStorage->absolutePath('articles', $entry['imagePath']);
                if (is_file($path)) {
                    $mime = function_exists('mime_content_type') ? (mime_content_type($path) ?: 'application/octet-stream') : 'application/octet-stream';
                    Response::cachedFile($path, basename($path), $mime, false);

                    return;
                }
            }
        }
        $this->notFound();
    }

    // --- Helpers -----------------------------------------------------------

    private function inquiryCommand(Request $request, InquirySource $source, ?string $customerId): SubmitInquiry
    {
        $field = static fn (string $key): string => (string) $request->input($key, '');

        return new SubmitInquiry(
            source: $source,
            customerId: $customerId,
            companyName: $field('company_name'),
            firstName: $field('first_name'),
            lastName: $field('last_name'),
            email: $field('email'),
            phone: $field('phone'),
            street: $field('street'),
            postalCode: $field('postal_code'),
            city: $field('city'),
            eventType: $field('event_type'),
            eventLocation: $field('event_location'),
            startDate: $field('start_date'),
            endDate: $field('end_date'),
            message: $field('message'),
            items: $request->inputMap('items'),
            privacyAccepted: $request->input('privacy') === '1',
            ipAddress: $this->client(),
        );
    }

    /** @param array<string, string> $errors */
    private function renderInquiryForm(CustomerPortalSession $session, Customer $customer, array $errors, array $old, int $status = 200): void
    {
        if ($old === []) {
            // Prefilled with the customer; the contact person is the signed-in address.
            $old = [
                'company_name' => (string) $customer->companyName,
                'first_name' => $customer->firstName,
                'last_name' => $customer->lastName,
                'email' => $session->email,
                'phone' => (string) $customer->phone,
            ];
            foreach ($this->contacts->findByCustomerId($customer->id) as $contact) {
                if ($contact->email !== null && mb_strtolower(trim($contact->email)) === mb_strtolower($session->email)) {
                    $parts = preg_split('/\s+/', trim($contact->name), 2) ?: [''];
                    $old['first_name'] = $parts[0];
                    $old['last_name'] = $parts[1] ?? '';
                    $old['phone'] = (string) ($contact->phone ?? $customer->phone);
                }
            }
        }
        http_response_code($status);
        echo View::render('portal/inquiry-form', [
            'session' => $session,
            'customer' => $customer,
            'catalog' => $this->catalog->visibleEntries(),
            'errors' => $errors,
            'old' => $old,
            'action' => '/portal/anfragen/neu',
            'sent' => false,
        ]);
    }

    /** @return array{CustomerPortalSession, Customer}|null */
    private function requireSession(): ?array
    {
        if (!$this->portalEnabled()) {
            return null;
        }
        $session = $this->login->session(CustomerPortalCookie::read());
        if ($session === null) {
            Response::redirect('/portal');

            return null;
        }
        $customer = $this->customer($session);

        return $customer !== null ? [$session, $customer] : null;
    }

    private function customer(CustomerPortalSession $session): ?Customer
    {
        $customer = $this->customers->findById($session->customerId);
        if ($customer === null) {
            CustomerPortalCookie::clear();
            Response::redirect('/portal');
        }

        return $customer;
    }

    private function portalEnabled(): bool
    {
        if ($this->settings->get()->enabled) {
            return true;
        }
        $this->notFound();

        return false;
    }

    private function notFound(): void
    {
        http_response_code(404);
        try {
            echo View::render('portal/unavailable');
        } catch (Throwable) {
            echo 'Nicht gefunden.';
        }
    }

    private function client(): string
    {
        return (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown');
    }
}
