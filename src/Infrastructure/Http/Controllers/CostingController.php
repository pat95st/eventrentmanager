<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Controllers;

use App\Application\Command\CommandBus;
use App\Application\Costing\Command\AddRentalExtraCost;
use App\Application\Costing\Command\DeleteRentalExtraCost;
use App\Application\Costing\Command\DeleteWorkTime;
use App\Application\Costing\Command\RecordWorkTime;
use App\Application\Costing\Command\SaveCostingSettings;
use App\Application\Costing\ContributionMarginOverview;
use App\Application\Costing\CostCategory;
use App\Application\Costing\Query\GetContributionMarginOverview;
use App\Application\Costing\Query\GetCostingSettings;
use App\Application\Costing\Query\GetRentalCostInputs;
use App\Application\Query\QueryBus;
use App\Domain\Costing\RentalExtraCostRepositoryInterface;
use App\Domain\Costing\WorkTimeEntryRepositoryInterface;
use App\Domain\Customer\CustomerRepositoryInterface;
use App\Domain\Exception\NotFoundException;
use App\Domain\Exception\ValidationException;
use App\Infrastructure\Http\Auth\CurrentUser;
use App\Infrastructure\Http\Flash;
use App\Infrastructure\Http\Request;
use App\Infrastructure\Http\Response;
use App\Infrastructure\Http\View;
use DateTimeImmutable;

/**
 * Contribution margin per event (migration 203): settings of the internal
 * cost rates, work times of technicians and manual extra costs on the event
 * page, and the overview of all events of a period.
 *
 * Administrators may do everything; a technician may record and delete only
 * their own work time at events they are confirmed/assigned for and never
 * sees rates or amounts.
 */
final class CostingController
{
    public function __construct(
        private readonly CommandBus $commands,
        private readonly QueryBus $queries,
        private readonly CustomerRepositoryInterface $customers,
        private readonly ?WorkTimeEntryRepositoryInterface $workTimes = null,
        private readonly ?RentalExtraCostRepositoryInterface $extraCosts = null,
    ) {
    }

    // --- settings -----------------------------------------------------------

    public function editSettings(Request $request): void
    {
        $this->renderSettings([], []);
    }

    public function updateSettings(Request $request): void
    {
        try {
            $this->commands->dispatch(new SaveCostingSettings(
                $request->input('default_hourly_rate', '') ?? '',
                $request->input('default_daily_rate', '') ?? '',
                $request->input('standard_hours_per_day', '') ?? '',
                $request->input('profitability_months', '') ?? '',
                $request->input('sell_threshold_percent', '') ?? '',
                $request->input('buy_threshold_percent', '') ?? '',
                $request->input('buy_payback_months', '') ?? '',
            ));
            Flash::success('Die Einstellungen der Auswertungen wurden gespeichert.');
            Response::redirect('/einstellungen/auswertungen');
        } catch (ValidationException $e) {
            $this->renderSettings($e->errors(), $request->post);
        }
    }

    /**
     * @param array<string, string> $errors
     * @param array<string, mixed> $old
     */
    private function renderSettings(array $errors, array $old): void
    {
        echo View::page('settings/costing', [
            'settings' => $this->queries->ask(new GetCostingSettings()),
            'errors' => $errors,
            'old' => $old,
        ], activeNav: 'settings-auswertungen', title: 'Auswertungen');
    }

    // --- work times -----------------------------------------------------------

    public function recordWorkTime(Request $request): void
    {
        $rentalId = $request->param('id');
        $user = CurrentUser::get();
        if ($user === null) {
            Response::notFound();

            return;
        }
        $userId = $user->isAdministrator() ? (string) ($request->input('user_id', '') ?? '') : $user->id;

        try {
            if (!$user->isAdministrator() && !$this->queries->ask(new GetRentalCostInputs($rentalId))->isTechnician($user->id)) {
                Response::notFound('Die Veranstaltung wurde nicht gefunden.');

                return;
            }
            $this->commands->dispatch(new RecordWorkTime(
                $rentalId,
                $userId,
                $request->input('work_date', '') ?? '',
                $request->input('unit', '') ?? '',
                $request->input('quantity', '') ?? '',
                $request->input('note', '') ?? '',
                $user->id,
            ));
            Flash::success('Die Arbeitszeit wurde erfasst.');
        } catch (ValidationException $e) {
            Flash::error(implode(' ', $e->errors()));
        } catch (NotFoundException $e) {
            Response::notFound($e->getMessage());

            return;
        }

        Response::redirect('/veranstaltungen/' . rawurlencode($rentalId) . '#arbeitszeiten');
    }

    public function deleteWorkTime(Request $request): void
    {
        $user = CurrentUser::get();
        $entry = $this->workTimes?->findById($request->param('id'));
        if ($user === null || $entry === null || (!$user->isAdministrator() && $entry->userId !== $user->id)) {
            Response::notFound('Der Zeiteintrag wurde nicht gefunden.');

            return;
        }
        $this->commands->dispatch(new DeleteWorkTime($entry->id));
        Flash::success('Der Zeiteintrag wurde gelöscht.');
        Response::redirect('/veranstaltungen/' . rawurlencode($entry->rentalId) . '#arbeitszeiten');
    }

    // --- extra costs ------------------------------------------------------------

    public function addExtraCost(Request $request): void
    {
        $rentalId = $request->param('id');
        try {
            $this->commands->dispatch(new AddRentalExtraCost(
                $rentalId,
                $request->input('category', '') ?? '',
                $request->input('label', '') ?? '',
                $request->input('amount', '') ?? '',
                $request->input('receipt_id', '') ?? '',
            ));
            Flash::success('Die Kosten wurden hinzugefügt.');
        } catch (ValidationException $e) {
            Flash::error(implode(' ', $e->errors()));
        } catch (NotFoundException $e) {
            Response::notFound($e->getMessage());

            return;
        }

        Response::redirect('/veranstaltungen/' . rawurlencode($rentalId) . '#kalkulation');
    }

    public function deleteExtraCost(Request $request): void
    {
        $cost = $this->extraCosts?->findById($request->param('id'));
        if ($cost === null) {
            Response::notFound('Die Kosten wurden nicht gefunden.');

            return;
        }
        $this->commands->dispatch(new DeleteRentalExtraCost($cost->id));
        Flash::success('Die Kosten wurden gelöscht.');
        Response::redirect('/veranstaltungen/' . rawurlencode($cost->rentalId) . '#kalkulation');
    }

    // --- overview ----------------------------------------------------------------

    public function overview(Request $request): void
    {
        [$overview, $filter] = $this->buildOverview($request);

        echo View::page('reporting/contribution-margin', [
            'overview' => $overview,
            'filter' => $filter,
            'customers' => $this->customers->findAll(),
        ], activeNav: 'contribution-margin', title: 'Deckungsbeitrag je Veranstaltung');
    }

    public function overviewCsv(Request $request): void
    {
        [$overview] = $this->buildOverview($request);

        $handle = fopen('php://temp', 'r+');
        if ($handle === false) {
            Response::serverError();

            return;
        }
        fwrite($handle, "\xEF\xBB\xBF");
        $number = static fn (?float $value, int $decimals = 2): string => $value === null ? '' : number_format($value, $decimals, ',', '');
        $header = ['Veranstaltung', 'Kunde', 'Beginn', 'Ende', 'Umsatz (netto)', 'Umsatzbasis'];
        foreach (CostCategory::cases() as $category) {
            $header[] = $category->label();
        }
        array_push($header, 'Kosten gesamt', 'Deckungsbeitrag', 'DB %', 'Vorläufig');
        fputcsv($handle, $header, ';', '"', '');
        foreach ($overview->rows as $row) {
            $calculation = $row->calculation;
            $line = [
                $row->rental->eventName,
                $row->customerName ?? '',
                $row->rental->startDate->format('d.m.Y'),
                $row->rental->endDate->format('d.m.Y'),
                $number($calculation->revenue->net),
                match ($calculation->revenue->source) {
                    'invoices' => 'Rechnungen',
                    'offer' => 'Angebot',
                    default => 'keine',
                },
            ];
            foreach ($row->costsByCategory() as $amount) {
                $line[] = $number($amount);
            }
            array_push($line, $number($calculation->totalCosts()), $number($calculation->margin()), $number($calculation->marginPercent(), 1), $calculation->isPreliminary() ? 'ja' : 'nein');
            fputcsv($handle, $line, ';', '"', '');
        }
        rewind($handle);
        $csv = (string) stream_get_contents($handle);
        fclose($handle);

        Response::download($csv, 'Deckungsbeitrag-' . $overview->from->format('Y-m-d') . '-' . $overview->to->format('Y-m-d') . '.csv', 'text/csv; charset=UTF-8');
    }

    /** @return array{0: ContributionMarginOverview, 1: array{from: string, to: string, customerId: string, onlyFinished: bool}} */
    private function buildOverview(Request $request): array
    {
        $year = (int) date('Y');
        $from = self::date($request->query('von')) ?? new DateTimeImmutable($year . '-01-01');
        $to = self::date($request->query('bis')) ?? new DateTimeImmutable($year . '-12-31');
        if ($to < $from) {
            [$from, $to] = [$to, $from];
        }
        // Keep the report reasonably fast: at most ten years at once.
        if ($from->diff($to)->days > 3660) {
            $to = $from->modify('+10 years -1 day');
        }
        $customerId = trim((string) ($request->query('kunde') ?? ''));
        $onlyFinished = $request->query('abgeschlossen') === '1';

        $overview = $this->queries->ask(new GetContributionMarginOverview($from, $to, $customerId !== '' ? $customerId : null, $onlyFinished));

        return [$overview, [
            'from' => $from->format('Y-m-d'),
            'to' => $to->format('Y-m-d'),
            'customerId' => $customerId,
            'onlyFinished' => $onlyFinished,
        ]];
    }

    private static function date(?string $value): ?DateTimeImmutable
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date !== false && $date->format('Y-m-d') === $value ? $date : null;
    }
}
