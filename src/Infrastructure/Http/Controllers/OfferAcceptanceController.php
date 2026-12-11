<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Controllers;

use App\Application\Command\CommandBus;
use App\Application\CustomerPortal\CustomerPortalLogin;
use App\Application\Offer\OnlineAcceptance\AcceptOfferOnline;
use App\Application\Offer\OnlineAcceptance\GetOfferAcceptancePage;
use App\Application\Offer\OnlineAcceptance\OfferAcceptancePage;
use App\Application\Offer\OnlineAcceptance\RespondToOfferOnline;
use App\Application\OrderConfirmation\Query\GetOrderConfirmation;
use App\Application\Query\QueryBus;
use App\Application\Settings\Query\GetCompanySettings;
use App\Application\Settings\Query\GetLegalSettings;
use App\Application\Settings\Query\GetOfferPdfSettings;
use App\Application\Settings\Query\GetPdfDesignSettings;
use App\Application\Settings\Query\GetPdfLayoutSettings;
use App\Domain\Exception\ConflictException;
use App\Domain\Exception\NotFoundException;
use App\Domain\Exception\ValidationException;
use App\Domain\Offer\OfferCustomerResponseKind;
use App\Domain\Settings\PdfLayout\PdfDocumentType;
use App\Infrastructure\Http\Auth\CustomerPortalCookie;
use App\Infrastructure\Http\Request;
use App\Infrastructure\Http\Response;
use App\Infrastructure\Http\View;
use App\Infrastructure\Pdf\OfferPdfGenerator;
use App\Infrastructure\Pdf\OrderConfirmationPdfGenerator;

/**
 * Public (not logged in!) offer page behind the token link (Migration 205):
 * the customer views the offer, downloads it as PDF, confirms the rental
 * terms and accepts it, or declines it / asks for changes. After the
 * acceptance the order confirmation can be downloaded on the same page.
 * Unknown tokens and draft offers show the same "not available" page, see
 * CustomerChecklistController.
 */
final class OfferAcceptanceController
{
    public function __construct(
        private readonly QueryBus $queries,
        private readonly CommandBus $commands,
        private readonly OfferPdfGenerator $offerPdfGenerator,
        private readonly OrderConfirmationPdfGenerator $orderConfirmationPdfGenerator,
        private readonly ?CustomerPortalLogin $portalLogin = null,
    ) {
    }

    public function show(Request $request): void
    {
        $page = $this->page($request->param('token'));
        if ($page === null) {
            return;
        }

        $this->render($page, notice: $request->query('status'));
    }

    public function accept(Request $request): void
    {
        $token = $request->param('token');

        try {
            $this->commands->dispatch(new AcceptOfferOnline(
                token: $token,
                signerName: (string) $request->input('signer_name', ''),
                termsAccepted: $request->input('terms_accepted') === '1',
                termsVersionId: $this->nullIfEmpty($request->input('terms_version_id')),
                ipAddress: self::clientIp(),
                userAgent: self::userAgent(),
                customerCopyAddress: $this->portalCopyAddress($token),
            ));
        } catch (ValidationException $e) {
            $this->rerender($token, $e->errors(), $request->post, 'accept');

            return;
        } catch (ConflictException $e) {
            $this->rerender($token, ['general' => $e->getMessage()], [], null);

            return;
        } catch (NotFoundException) {
            $this->unavailable();

            return;
        }

        Response::redirect('/angebot/' . rawurlencode($token) . '?status=angenommen');
    }

    public function decline(Request $request): void
    {
        $this->respond($request, OfferCustomerResponseKind::Declined, 'abgelehnt', 'decline');
    }

    public function requestChange(Request $request): void
    {
        $this->respond($request, OfferCustomerResponseKind::ChangeRequested, 'aenderung', 'change');
    }

    public function offerPdf(Request $request): void
    {
        $page = $this->page($request->param('token'));
        if ($page === null) {
            return;
        }

        $pdf = $this->offerPdfGenerator->generate(
            $page->detail,
            $this->queries->ask(new GetCompanySettings()),
            $this->queries->ask(new GetLegalSettings()),
            $this->queries->ask(new GetOfferPdfSettings()),
            $this->queries->ask(new GetPdfDesignSettings()),
            $this->queries->ask(new GetPdfLayoutSettings(PdfDocumentType::Offer)),
        );

        Response::inlinePdf($pdf, 'Angebot-' . $page->detail->offer->offerNumber . '.pdf');
    }

    public function orderConfirmationPdf(Request $request): void
    {
        $page = $this->page($request->param('token'));
        if ($page === null) {
            return;
        }
        if ($page->orderConfirmation === null) {
            $this->unavailable();

            return;
        }

        $detail = $this->queries->ask(new GetOrderConfirmation($page->orderConfirmation->id));
        $pdf = $this->orderConfirmationPdfGenerator->generate(
            $detail,
            $this->queries->ask(new GetCompanySettings()),
            $this->queries->ask(new GetPdfDesignSettings()),
            $this->queries->ask(new GetPdfLayoutSettings(PdfDocumentType::OrderConfirmation)),
        );

        Response::inlinePdf($pdf, 'Auftragsbestaetigung-' . $detail->orderConfirmation->orderConfirmationNumber . '.pdf');
    }

    /** Full text of the rental terms version shown on (or accepted through) this page. */
    public function terms(Request $request): void
    {
        $page = $this->page($request->param('token'));
        if ($page === null) {
            return;
        }
        if ($page->termsVersion === null) {
            $this->unavailable();

            return;
        }

        echo View::render('public/offer-terms', ['page' => $page]);
    }

    private function respond(Request $request, OfferCustomerResponseKind $kind, string $status, string $form): void
    {
        $token = $request->param('token');

        try {
            $this->commands->dispatch(new RespondToOfferOnline(
                token: $token,
                kind: $kind,
                message: $request->input('message'),
                ipAddress: self::clientIp(),
                userAgent: self::userAgent(),
            ));
        } catch (ValidationException $e) {
            $this->rerender($token, $e->errors(), $request->post, $form);

            return;
        } catch (ConflictException $e) {
            $this->rerender($token, ['general' => $e->getMessage()], [], null);

            return;
        } catch (NotFoundException) {
            $this->unavailable();

            return;
        }

        Response::redirect('/angebot/' . rawurlencode($token) . '?status=' . $status);
    }

    /** @param array<string, string> $errors @param array<string, mixed> $old */
    private function rerender(string $token, array $errors, array $old, ?string $openForm): void
    {
        $page = $this->page($token);
        if ($page === null) {
            return;
        }

        http_response_code(422);
        $this->render($page, $errors, $old, $openForm);
    }

    /** @param array<string, string> $errors @param array<string, mixed> $old */
    private function render(OfferAcceptancePage $page, array $errors = [], array $old = [], ?string $openForm = null, ?string $notice = null): void
    {
        echo View::render('public/offer-acceptance', [
            'page' => $page,
            'errors' => $errors,
            'old' => $old,
            'openForm' => $openForm,
            'notice' => $notice,
        ]);
    }

    /**
     * Address of the signed-in portal user, if they belong to the offer's customer.
     * The confirmation mail is copied there when it differs from the offer contact.
     */
    private function portalCopyAddress(string $token): ?string
    {
        if ($this->portalLogin === null) {
            return null;
        }
        $session = $this->portalLogin->session(CustomerPortalCookie::read());
        if ($session === null) {
            return null;
        }
        try {
            $page = $this->queries->ask(new GetOfferAcceptancePage($token));
        } catch (NotFoundException) {
            return null;
        }

        return $page->detail->offer->customerId === $session->customerId ? $session->email : null;
    }

    private function page(string $token): ?OfferAcceptancePage
    {
        try {
            return $this->queries->ask(new GetOfferAcceptancePage($token));
        } catch (NotFoundException) {
            $this->unavailable();

            return null;
        }
    }

    private function unavailable(): void
    {
        http_response_code(404);
        echo View::render('public/offer-acceptance-unavailable');
    }

    private static function clientIp(): ?string
    {
        $ip = $_SERVER['REMOTE_ADDR'] ?? null;

        return is_string($ip) && $ip !== '' ? $ip : null;
    }

    private static function userAgent(): ?string
    {
        $agent = $_SERVER['HTTP_USER_AGENT'] ?? null;

        return is_string($agent) && $agent !== '' ? $agent : null;
    }

    private function nullIfEmpty(?string $value): ?string
    {
        return $value === null || trim($value) === '' ? null : trim($value);
    }
}
