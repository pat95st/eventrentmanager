<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Controllers;

use App\Application\CustomerPortal\CustomerPortalUrls;
use App\Domain\Article\ArticleRepositoryInterface;
use App\Domain\Customer\CustomerRepositoryInterface;
use App\Domain\CustomerPortal\CustomerPortalAccessRepositoryInterface;
use App\Domain\CustomerPortal\CustomerPortalCatalogRepositoryInterface;
use App\Domain\CustomerPortal\CustomerPortalSettings;
use App\Domain\CustomerPortal\CustomerPortalSettingsRepositoryInterface;
use App\Infrastructure\Http\Flash;
use App\Infrastructure\Http\Request;
use App\Infrastructure\Http\Response;
use App\Infrastructure\Http\View;

use function App\Infrastructure\Http\t;

/**
 * Settings of the customer portal (Migration 206) plus the two switches on
 * the article page (catalog) and the customer form (access block).
 */
final class CustomerPortalSettingsController
{
    public function __construct(
        private readonly CustomerPortalSettingsRepositoryInterface $settings,
        private readonly CustomerPortalCatalogRepositoryInterface $catalog,
        private readonly CustomerPortalAccessRepositoryInterface $access,
        private readonly ArticleRepositoryInterface $articles,
        private readonly CustomerRepositoryInterface $customers,
        private readonly CustomerPortalUrls $urls,
    ) {
    }

    public function edit(Request $request): void
    {
        echo View::page('settings/customer-portal', [
            'settings' => $this->settings->get(),
            'catalog' => $this->catalog->listedArticles(),
            'portalUrl' => $this->urls->url('/portal'),
            'inquiryUrl' => $this->urls->url('/anfrage'),
        ], activeNav: 'settings-kundenportal', title: t('settings.customer_portal.title'));
    }

    public function update(Request $request): void
    {
        $this->settings->save(new CustomerPortalSettings(
            enabled: $request->input('enabled') === '1',
            publicInquiryEnabled: $request->input('public_inquiry_enabled') === '1',
        ));
        Flash::success(t('settings.customer_portal.flash.saved'));
        Response::redirect('/einstellungen/kundenportal');
    }

    public function removeCatalogArticle(Request $request): void
    {
        $this->catalog->setListed($request->param('id'), false);
        Flash::success(t('settings.customer_portal.flash.article_removed'));
        Response::redirect('/einstellungen/kundenportal');
    }

    public function setArticleListed(Request $request): void
    {
        $id = $request->param('id');
        if ($this->articles->findById($id) === null) {
            Response::notFound();

            return;
        }
        $listed = $request->input('listed') === '1';
        $this->catalog->setListed($id, $listed);
        Flash::success(t($listed ? 'articles.customer_portal.flash.added' : 'articles.customer_portal.flash.removed'));
        Response::redirect('/artikel/' . rawurlencode($id) . '#kundenportal');
    }

    public function setCustomerBlocked(Request $request): void
    {
        $id = $request->param('id');
        if ($this->customers->findById($id) === null) {
            Response::notFound();

            return;
        }
        $blocked = $request->input('blocked') === '1';
        $this->access->setBlocked($id, $blocked);
        if ($blocked) {
            $this->access->deleteSessionsOfCustomer($id);
        }
        Flash::success(t($blocked ? 'customers.customer_portal.flash.blocked' : 'customers.customer_portal.flash.allowed'));
        Response::redirect('/kunden/' . rawurlencode($id) . '/bearbeiten');
    }
}
