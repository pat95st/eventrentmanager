<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Controllers;

use App\Application\RoutineMaintenance\RoutineMaintenanceConfigService;
use App\Application\RoutineMaintenance\RoutineMaintenanceDigestSender;
use App\Application\RoutineMaintenance\RoutineMaintenanceIssueGate;
use App\Application\RoutineMaintenance\RoutineMaintenanceService;
use App\Domain\Article\ArticleRepositoryInterface;
use App\Domain\Exception\NotFoundException;
use App\Domain\Exception\ValidationException;
use App\Domain\InventoryNumber\InventoryNumber;
use App\Domain\InventoryNumber\InventoryNumberRepositoryInterface;
use App\Domain\Rental\RentalRepositoryInterface;
use App\Domain\RoutineMaintenance\RoutineMaintenanceConfigRepositoryInterface;
use App\Domain\RoutineMaintenance\RoutineMaintenanceSettingsRepositoryInterface;
use App\Domain\User\Permission;
use App\Domain\User\UserRepositoryInterface;
use App\Infrastructure\Http\Auth\CurrentUser;
use App\Infrastructure\Http\Flash;
use App\Infrastructure\Http\Request;
use App\Infrastructure\Http\Response;
use App\Infrastructure\Http\View;
use DateTimeImmutable;

/**
 * Routine maintenance (migration 208): overview of due maintenances,
 * templates (Settings › Routine-Wartungen), hour counters and assigned
 * templates of an article, counter readings and settings of a unit and the
 * confirmation of due maintenances at issue.
 */
final class RoutineMaintenanceController
{
    private const SETTINGS = '/einstellungen/routine-wartungen';

    public function __construct(
        private readonly RoutineMaintenanceService $service,
        private readonly RoutineMaintenanceConfigService $configService,
        private readonly RoutineMaintenanceConfigRepositoryInterface $config,
        private readonly RoutineMaintenanceSettingsRepositoryInterface $settings,
        private readonly RoutineMaintenanceIssueGate $issueGate,
        private readonly RoutineMaintenanceDigestSender $digestSender,
        private readonly InventoryNumberRepositoryInterface $inventoryNumbers,
        private readonly ArticleRepositoryInterface $articles,
        private readonly RentalRepositoryInterface $rentals,
        private readonly UserRepositoryInterface $users,
    ) {
    }

    // --- Overview --------------------------------------------------------------

    public function overview(Request $request): void
    {
        $all = $request->query('alle') === '1';
        echo View::page('routine-maintenance/overview', [
            'rows' => $this->service->overview(null, !$all),
            'showAll' => $all,
            'lastCheckAt' => $this->settings->get()->lastCheckAt,
        ], activeNav: 'routine-maintenance', title: 'Routine-Wartungen');
    }

    public function checkNow(Request $request): void
    {
        $result = $this->digestSender->run(new DateTimeImmutable('today'), false, false);
        Flash::success(sprintf('%d Exemplare geprüft, %d RMA-Vorgänge angelegt.', $result['units'], $result['created']));
        Response::redirect($request->input('zurueck') === 'einstellungen' ? self::SETTINGS : '/routine-wartungen');
    }

    // --- Settings: templates -----------------------------------------------------

    public function templates(Request $request): void
    {
        $templates = $this->config->findAllTemplates();
        $usage = [];
        foreach ($templates as $template) {
            $usage[$template->id] = $this->config->countArticlesWithTemplate($template->id);
        }
        echo View::page('settings/routine-maintenance/templates', [
            'templates' => $templates,
            'usage' => $usage,
            'lastCheckAt' => $this->settings->get()->lastCheckAt,
        ], activeNav: 'settings-routine-wartungen', title: 'Routine-Wartungen');
    }

    public function template(Request $request): void
    {
        $template = $this->config->findTemplate($request->param('id'));
        if ($template === null) {
            Response::notFound('Routine-Wartung wurde nicht gefunden.');

            return;
        }
        echo View::page('settings/routine-maintenance/template', [
            'template' => $template,
            'usage' => $this->config->countArticlesWithTemplate($template->id),
        ], activeNav: 'settings-routine-wartungen', title: 'Routine-Wartung: ' . $template->name);
    }

    public function saveTemplate(Request $request): void
    {
        $id = $request->param('id');
        try {
            $savedId = $this->configService->saveTemplate($id !== '' ? $id : null, [
                'name' => $request->input('name'),
                'instructions' => $request->input('instructions'),
                'interval_hours' => $request->input('interval_hours'),
                'interval_rentals' => $request->input('interval_rentals'),
                'interval_months' => $request->input('interval_months'),
                'rma_kind' => $request->input('rma_kind'),
                'reset_counter' => $request->input('reset_counter') !== null,
                'warn_percent' => $request->input('warn_percent'),
                'on_due' => $request->input('on_due'),
                'is_active' => $request->input('is_active') !== null,
                'sort_order' => $request->input('sort_order'),
            ]);
            Flash::success($id !== '' ? 'Die Routine-Wartung wurde gespeichert.' : 'Die Routine-Wartung wurde angelegt. Ordne sie jetzt im Artikel zu.');
            Response::redirect(self::SETTINGS . '/' . $savedId);
        } catch (ValidationException $e) {
            Flash::error(implode(' ', $e->errors()));
            Response::redirect($id !== '' ? self::SETTINGS . '/' . $id : self::SETTINGS);
        } catch (NotFoundException $e) {
            Response::notFound($e->getMessage());
        }
    }

    public function deleteTemplate(Request $request): void
    {
        try {
            $deleted = $this->configService->deleteTemplate($request->param('id'));
            Flash::success($deleted ? 'Die Routine-Wartung wurde gelöscht.' : 'Die Routine-Wartung wird bereits verwendet und wurde deshalb deaktiviert.');
        } catch (NotFoundException $e) {
            Flash::error($e->getMessage());
        }
        Response::redirect(self::SETTINGS);
    }

    // --- Settings: daily digest ----------------------------------------------------

    public function digest(Request $request): void
    {
        echo View::page('settings/routine-maintenance/digest', [
            'settings' => $this->settings->get(),
            'users' => $this->users->findAllActive(),
        ], activeNav: 'settings-routine-wartungen-uebersicht', title: 'Tägliche Übersicht Routine-Wartungen');
    }

    public function saveDigest(Request $request): void
    {
        try {
            $this->configService->saveDigest($request->input('digest_enabled') !== null, $request->inputArray('digest_user_ids'), (string) $request->input('digest_emails', ''));
            Flash::success('Die Einstellungen wurden gespeichert.');
        } catch (ValidationException $e) {
            Flash::error(implode(' ', $e->errors()));
        }
        Response::redirect(self::SETTINGS . '/uebersicht');
    }

    // --- Article: hour counters and assigned templates ---------------------------------

    public function article(Request $request): void
    {
        $article = $this->articles->findById($request->param('id'));
        if ($article === null) {
            Response::notFound('Artikel wurde nicht gefunden.');

            return;
        }
        $assignments = [];
        foreach ($this->config->assignmentsForArticle($article->id) as $assignment) {
            $assignments[$assignment->templateId] = $assignment;
        }
        echo View::page('routine-maintenance/article', [
            'article' => $article,
            'counters' => $this->config->countersForArticle($article->id),
            'templates' => $this->config->findAllTemplates(),
            'assignments' => $assignments,
            'units' => $this->inventoryNumbers->findActiveByArticle($article->id),
        ], activeNav: 'articles', title: 'Routine-Wartungen: ' . $article->name);
    }

    public function saveCounter(Request $request): void
    {
        $articleId = $request->param('id');
        try {
            $this->configService->saveCounter($articleId, $request->param('counterId') ?: null, $request->input('name'), $request->input('required_on_return') !== null);
            Flash::success('Der Stundenzähler wurde gespeichert.');
        } catch (ValidationException $e) {
            Flash::error(implode(' ', $e->errors()));
        } catch (NotFoundException $e) {
            Flash::error($e->getMessage());
        }
        Response::redirect('/artikel/' . $articleId . '/routine-wartungen');
    }

    public function deleteCounter(Request $request): void
    {
        $articleId = $request->param('id');
        try {
            $this->configService->deleteCounter($articleId, $request->param('counterId'));
            Flash::success('Der Stundenzähler und seine Zählerstände wurden gelöscht.');
        } catch (NotFoundException $e) {
            Flash::error($e->getMessage());
        }
        Response::redirect('/artikel/' . $articleId . '/routine-wartungen');
    }

    public function saveAssignments(Request $request): void
    {
        $articleId = $request->param('id');
        if ($this->articles->findById($articleId) === null) {
            Response::notFound('Artikel wurde nicht gefunden.');

            return;
        }
        $details = [];
        $hours = $request->inputMap('interval_hours');
        $rentals = $request->inputMap('interval_rentals');
        $months = $request->inputMap('interval_months');
        $counters = $request->inputMap('counter_id');
        foreach ($request->inputArray('template_ids') as $templateId) {
            $details[$templateId] = [
                'interval_hours' => $hours[$templateId] ?? '',
                'interval_rentals' => $rentals[$templateId] ?? '',
                'interval_months' => $months[$templateId] ?? '',
                'counter_id' => $counters[$templateId] ?? '',
            ];
        }
        try {
            $this->configService->saveAssignments($articleId, $request->inputArray('template_ids'), $details);
            Flash::success('Die Routine-Wartungen des Artikels wurden gespeichert.');
        } catch (ValidationException $e) {
            Flash::error(implode(' ', $e->errors()));
        }
        Response::redirect('/artikel/' . $articleId . '/routine-wartungen');
    }

    // --- Unit -----------------------------------------------------------------------

    public function unit(Request $request): void
    {
        $unit = $this->unitOrNotFound($request->param('inventoryNumberId'));
        if ($unit === null) {
            return;
        }
        $user = CurrentUser::get();
        echo View::page('routine-maintenance/unit', [
            'unit' => $unit,
            'article' => $this->articles->findById($unit->articleId),
            'states' => $this->service->statesForUnit($unit),
            'allCounters' => $this->config->countersForArticle($unit->articleId),
            'counters' => $this->service->countersForUnit($unit),
            'latest' => $this->service->latestReadings($unit),
            'history' => $this->service->history($unit),
            'unitSettings' => $this->service->settingsFor($unit),
            'rmaLinks' => $this->service->rmaLinks($unit),
            'templates' => $this->config->findAllTemplates(),
            'canManage' => $user?->has(Permission::Artikelverwaltung) ?? false,
        ], activeNav: 'articles', title: 'Routine-Wartungen ' . $unit->number);
    }

    public function recordReading(Request $request): void
    {
        $unit = $this->unitOrNotFound($request->param('inventoryNumberId'));
        if ($unit === null) {
            return;
        }
        $user = CurrentUser::get();
        try {
            $count = $this->service->recordManual(
                $unit,
                self::readingInput($request),
                $request->input('confirm_implausible') !== null,
                $user?->id,
                $user?->displayName(),
                $request->input('note'),
            );
            Flash::success($count === 1 ? 'Der Zählerstand wurde erfasst.' : $count . ' Zählerstände wurden erfasst.');
            foreach ($this->service->pullNotices() as $notice) {
                Flash::appendSuccess($notice);
            }
        } catch (ValidationException $e) {
            Flash::error(implode(' ', $e->errors()));
        }
        Response::redirect('/inventurnummern/' . $unit->id . '/routine-wartungen');
    }

    public function deleteReading(Request $request): void
    {
        $unit = $this->unitOrNotFound($request->param('inventoryNumberId'));
        if ($unit === null) {
            return;
        }
        try {
            $this->service->deleteReading($unit, $request->param('readingId'));
            Flash::success('Der Zählerstand wurde gelöscht.');
        } catch (ValidationException $e) {
            Flash::error(implode(' ', $e->errors()));
        } catch (NotFoundException $e) {
            Flash::error($e->getMessage());
        }
        Response::redirect('/inventurnummern/' . $unit->id . '/routine-wartungen');
    }

    public function saveUnitSettings(Request $request): void
    {
        $unit = $this->unitOrNotFound($request->param('inventoryNumberId'));
        if ($unit === null) {
            return;
        }
        try {
            $this->service->saveUnitSettings($unit, $request->input('no_hour_meter') !== null, $request->input('fallback_rentals'), $request->input('fallback_months'));
            Flash::success('Die Einstellungen des Exemplars wurden gespeichert.');
            foreach ($this->service->pullNotices() as $notice) {
                Flash::appendSuccess($notice);
            }
        } catch (ValidationException $e) {
            Flash::error(implode(' ', $e->errors()));
        }
        Response::redirect('/inventurnummern/' . $unit->id . '/routine-wartungen');
    }

    public function recordLastMaintenance(Request $request): void
    {
        $unit = $this->unitOrNotFound($request->param('inventoryNumberId'));
        if ($unit === null) {
            return;
        }
        try {
            $this->service->recordLastMaintenance($unit, (string) $request->input('template_id', ''), $request->input('date'), $request->input('reading'));
            Flash::success('Die letzte Wartung wurde eingetragen.');
            foreach ($this->service->pullNotices() as $notice) {
                Flash::appendSuccess($notice);
            }
        } catch (ValidationException $e) {
            Flash::error(implode(' ', $e->errors()));
        } catch (NotFoundException $e) {
            Flash::error($e->getMessage());
        }
        Response::redirect('/inventurnummern/' . $unit->id . '/routine-wartungen');
    }

    // --- Issue ------------------------------------------------------------------------

    /** Confirms due maintenances (policy "warn") of the selected units for the rental. */
    public function confirmAtIssue(Request $request): void
    {
        $rentalId = $request->param('id');
        $rental = $this->rentals->findById($rentalId);
        if ($rental === null) {
            Response::notFound('Veranstaltung wurde nicht gefunden.');

            return;
        }
        $units = [];
        foreach ($request->inputArray('unit_ids') as $unitId) {
            $unit = $this->inventoryNumbers->findById($unitId);
            if ($unit !== null) {
                $units[] = $unit;
            }
        }
        $count = $this->issueGate->confirm($rental, $units, CurrentUser::get()?->id);
        Flash::success($count === 1 ? 'Eine fällige Routine-Wartung wurde für diese Ausgabe bestätigt.' : $count . ' fällige Routine-Wartungen wurden für diese Ausgabe bestätigt.');
        Response::redirect('/veranstaltungen/' . $rentalId . '/ausgabe');
    }

    /**
     * Counter readings of a form: counter[<id>] and counter_reset[<id>].
     *
     * @return array<string, array{value: string, reset: bool}>
     */
    public static function readingInput(Request $request): array
    {
        $resets = $request->inputMap('counter_reset');
        $input = [];
        foreach ($request->inputMap('counter') as $counterId => $value) {
            $input[$counterId] = ['value' => $value, 'reset' => ($resets[$counterId] ?? '') === '1'];
        }

        return $input;
    }

    private function unitOrNotFound(string $id): ?InventoryNumber
    {
        $unit = $this->inventoryNumbers->findById($id);
        if ($unit === null) {
            Response::notFound('Inventurnummer wurde nicht gefunden.');
        }

        return $unit;
    }
}
