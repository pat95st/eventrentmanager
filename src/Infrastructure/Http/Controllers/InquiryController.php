<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Controllers;

use App\Application\Command\CommandBus;
use App\Application\Inquiry\AssignInquiryCustomer;
use App\Application\Inquiry\ChangeInquiryStatus;
use App\Application\Inquiry\CreateOfferFromInquiry;
use App\Domain\Customer\CustomerRepositoryInterface;
use App\Domain\CustomerPortal\CustomerPortalAccessRepositoryInterface;
use App\Domain\Exception\ConflictException;
use App\Domain\Exception\NotFoundException;
use App\Domain\Exception\ValidationException;
use App\Domain\Inquiry\InquiryRepositoryInterface;
use App\Domain\Inquiry\InquiryStatus;
use App\Infrastructure\Http\Flash;
use App\Infrastructure\Http\Request;
use App\Infrastructure\Http\Response;
use App\Infrastructure\Http\View;

use function App\Infrastructure\Http\t;

/** Internal list of inquiries from the customer portal and the public form (Migration 206). */
final class InquiryController
{
    private const PAGE_SIZE = 50;

    public function __construct(
        private readonly CommandBus $commands,
        private readonly InquiryRepositoryInterface $inquiries,
        private readonly CustomerRepositoryInterface $customers,
        private readonly CustomerPortalAccessRepositoryInterface $portalAccess,
    ) {
    }

    public function index(Request $request): void
    {
        $status = InquiryStatus::tryFrom((string) $request->query('status', ''));
        $page = max(1, (int) $request->query('seite', '1'));
        $total = $this->inquiries->count($status);

        echo View::page('inquiries/index', [
            'inquiries' => $this->inquiries->search($status, self::PAGE_SIZE, ($page - 1) * self::PAGE_SIZE),
            'selectedStatus' => $status,
            'page' => $page,
            'totalPages' => max(1, (int) ceil($total / self::PAGE_SIZE)),
            'newCount' => $this->inquiries->count(InquiryStatus::New),
        ], activeNav: 'inquiries', title: t('inquiries.title'));
    }

    public function show(Request $request): void
    {
        $inquiry = $this->inquiries->findById($request->param('id'));
        if ($inquiry === null) {
            Response::notFound('Die Anfrage wurde nicht gefunden.');

            return;
        }

        $matches = [];
        if ($inquiry->customerId === null) {
            foreach ($this->portalAccess->customerIdsByEmail($inquiry->email) as $customerId) {
                $customer = $this->customers->findById($customerId);
                if ($customer !== null) {
                    $matches[] = $customer;
                }
            }
        }

        echo View::page('inquiries/show', [
            'inquiry' => $inquiry,
            'items' => $this->inquiries->findItems($inquiry->id),
            'customer' => $inquiry->customerId !== null ? $this->customers->findById($inquiry->customerId) : null,
            'matches' => $matches,
        ], activeNav: 'inquiries', title: t('inquiries.show.title'));
    }

    public function changeStatus(Request $request): void
    {
        $id = $request->param('id');
        $status = InquiryStatus::tryFrom((string) $request->input('status', ''));
        try {
            if ($status === null) {
                throw new ValidationException(['status' => t('inquiries.flash.invalid_status')]);
            }
            $this->commands->dispatch(new ChangeInquiryStatus($id, $status));
            Flash::success(t('inquiries.flash.status_changed'));
        } catch (NotFoundException $e) {
            Response::notFound($e->getMessage());

            return;
        } catch (ValidationException $e) {
            Flash::error(implode(' ', $e->errors()));
        }
        Response::redirect('/anfragen/' . rawurlencode($id));
    }

    public function assignCustomer(Request $request): void
    {
        $id = $request->param('id');
        $create = $request->input('create') === '1';
        $customerId = trim((string) $request->input('customer_id', ''));
        if (!$create && $customerId === '') {
            Flash::error(t('inquiries.flash.choose_customer'));
            Response::redirect('/anfragen/' . rawurlencode($id));

            return;
        }
        try {
            $this->commands->dispatch(new AssignInquiryCustomer($id, $create ? null : $customerId));
            Flash::success(t($create ? 'inquiries.flash.customer_created' : 'inquiries.flash.customer_assigned'));
        } catch (NotFoundException $e) {
            Response::notFound($e->getMessage());

            return;
        } catch (ValidationException $e) {
            Flash::error(t('inquiries.flash.customer_invalid') . ' ' . implode(' ', $e->errors()));
        }
        Response::redirect('/anfragen/' . rawurlencode($id));
    }

    public function createOffer(Request $request): void
    {
        $id = $request->param('id');
        try {
            $offerId = (string) $this->commands->dispatch(new CreateOfferFromInquiry($id));
            Flash::success(t('inquiries.flash.offer_created'));
            Response::redirect('/angebote/' . rawurlencode($offerId) . '/bearbeiten');

            return;
        } catch (NotFoundException $e) {
            Response::notFound($e->getMessage());

            return;
        } catch (ConflictException $e) {
            Flash::error($e->getMessage());
        } catch (ValidationException $e) {
            Flash::error(t('inquiries.flash.offer_failed') . ' ' . implode(' ', $e->errors()));
        }
        Response::redirect('/anfragen/' . rawurlencode($id));
    }
}
