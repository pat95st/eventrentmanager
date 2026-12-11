<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Controllers;

use App\Application\Command\CommandBus;
use App\Application\Federation\PartnerPoolSearch;
use App\Application\Overbooking\Command\SwapRentalArticle;
use App\Application\Overbooking\OverbookedRental;
use App\Application\Overbooking\OverbookingOverviewService;
use App\Domain\Article\ArticleRepositoryInterface;
use App\Domain\Exception\NotFoundException;
use App\Domain\Exception\ValidationException;
use App\Domain\User\Permission;
use App\Infrastructure\Http\Auth\CurrentUser;
use App\Infrastructure\Http\Flash;
use App\Infrastructure\Http\Request;
use App\Infrastructure\Http\Response;
use App\Infrastructure\Http\View;
use DateTimeImmutable;

/**
 * Procurement › Überbuchungen: events whose material is short in a period,
 * with suggestions (alternatives, partners, subrental). Visible with the
 * permissions "Fremdanmietungen", "Artikelverwaltung" or "Ausgabe &
 * Rücknahme"; every action checks its own existing permission.
 */
final class OverbookingController
{
    private const string NAV = 'overbookings';
    private const string SESSION_PARTNER_CACHE = 'overbooking_partner_search';
    private const int PARTNER_CACHE_SECONDS = 900;
    private const int MAX_PERIOD_DAYS = 366;

    public function __construct(
        private readonly CommandBus $commands,
        private readonly OverbookingOverviewService $overview,
        private readonly PartnerPoolSearch $partnerSearch,
        private readonly ArticleRepositoryInterface $articles,
    ) {
    }

    public function index(Request $request): void
    {
        [$from, $to, $periodError] = $this->period($request);
        $search = trim((string) $request->query('q'));
        $overview = $this->overview->overview($from, $to, $search !== '' ? $search : null);

        $partnerRentalId = trim((string) $request->query('partner'));
        $partnerResults = null;
        if ($partnerRentalId !== '') {
            foreach ($overview->rentals as $entry) {
                if ($entry->rental->id === $partnerRentalId) {
                    $partnerResults = $this->partnerResults($entry, $request->query('neu') === '1');
                }
            }
        }

        $user = CurrentUser::get();
        echo View::page('overbookings/index', [
            'overview' => $overview,
            'search' => $search,
            'periodError' => $periodError,
            'partnerRentalId' => $partnerResults !== null ? $partnerRentalId : null,
            'partnerResults' => $partnerResults,
            'filterQuery' => ['von' => $from->format('Y-m-d'), 'bis' => $to->format('Y-m-d'), 'q' => $search],
            'canPlan' => $user?->has(Permission::AusgabeRuecknahme) ?? false,
            'canSubrent' => $user?->has(Permission::Fremdanmietungen) ?? false,
        ], activeNav: self::NAV, title: 'Überbuchungen');
    }

    /** Moves planned pieces of a short article to an alternative (permission "Ausgabe & Rücknahme"). */
    public function swap(Request $request): void
    {
        $rentalId = (string) $request->input('rental_id', '');
        try {
            $moved = $this->commands->dispatch(new SwapRentalArticle(
                rentalId: $rentalId,
                articleId: (string) $request->input('article_id', ''),
                alternativeId: (string) $request->input('alternative_id', ''),
                quantity: (string) $request->input('quantity', ''),
            ));
            $name = $this->articles->findById((string) $request->input('alternative_id', ''))?->name ?? 'die Alternative';
            Flash::success(sprintf('%d Exemplar%s auf „%s“ umgebucht.', $moved, $moved === 1 ? '' : 'e', $name));
        } catch (ValidationException $e) {
            Flash::error(implode(' ', $e->errors()));
        } catch (NotFoundException $e) {
            Flash::error($e->getMessage());
        }

        $query = array_filter([
            'von' => $request->input('von'),
            'bis' => $request->input('bis'),
            'q' => $request->input('q'),
        ], static fn ($v) => $v !== null && $v !== '');
        Response::redirect('/ueberbuchungen' . ($query !== [] ? '?' . http_build_query($query) : '') . ($rentalId !== '' ? '#rental-' . rawurlencode($rentalId) : ''));
    }

    /**
     * Live search in the partner pools for the short articles of one event,
     * kept in the session for 15 minutes.
     *
     * @return array{fetchedAt: int, results: list<array<string, mixed>>}
     */
    private function partnerResults(OverbookedRental $entry, bool $refresh): array
    {
        $terms = [];
        foreach ($entry->articles as $article) {
            $terms[$article->shortage->articleId] = $this->articles->findById($article->shortage->articleId)?->name ?? $article->shortage->articleName;
        }
        $from = $entry->rental->occupiedFrom();
        $to = $entry->rental->occupiedUntil();
        $key = hash('sha256', json_encode([$entry->rental->id, $from->format('Y-m-d'), $to->format('Y-m-d'), $terms], JSON_THROW_ON_ERROR));

        $cache = is_array($_SESSION[self::SESSION_PARTNER_CACHE] ?? null) ? $_SESSION[self::SESSION_PARTNER_CACHE] : [];
        $now = time();
        $cache = array_filter($cache, static fn ($row) => is_array($row) && ($row['fetchedAt'] ?? 0) > $now - self::PARTNER_CACHE_SECONDS);
        if (!$refresh && isset($cache[$key])) {
            return $cache[$key];
        }
        $result = ['fetchedAt' => $now, 'results' => $this->partnerSearch->search($from, $to, $terms)];
        $cache[$key] = $result;
        $_SESSION[self::SESSION_PARTNER_CACHE] = $cache;

        return $result;
    }

    /** @return array{0: DateTimeImmutable, 1: DateTimeImmutable, 2: ?string} */
    private function period(Request $request): array
    {
        $today = new DateTimeImmutable('today');
        $defaultTo = $today->modify('+' . (OverbookingOverviewService::DEFAULT_HORIZON_DAYS - 1) . ' days');
        $from = $this->date($request->query('von')) ?? $today;
        $to = $this->date($request->query('bis')) ?? $defaultTo;
        $error = null;
        if ($to < $from) {
            $error = 'Das Ende des Zeitraums liegt vor dem Beginn; es wird der Standardzeitraum angezeigt.';
            [$from, $to] = [$today, $defaultTo];
        } elseif ($from->diff($to)->days >= self::MAX_PERIOD_DAYS) {
            $error = 'Der Zeitraum ist auf ein Jahr begrenzt.';
            $to = $from->modify('+' . (self::MAX_PERIOD_DAYS - 1) . ' days');
        }

        return [$from, $to, $error];
    }

    private function date(?string $value): ?DateTimeImmutable
    {
        if ($value === null || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return null;
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date !== false && $date->format('Y-m-d') === $value ? $date : null;
    }
}
