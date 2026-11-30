<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Controllers;

use App\Application\Article\Query\GetInventoryNumberContext;
use App\Application\Inspection\InspectionAccess;
use App\Application\Inspection\InspectionService;
use App\Application\Inspection\InspectionStatusService;
use App\Application\Inspection\RecordInspectionInput;
use App\Application\Inspection\RentalInspectionGate;
use App\Application\Query\QueryBus;
use App\Domain\Exception\NotFoundException;
use App\Domain\Exception\ValidationException;
use App\Domain\Inspection\InspectionProviderRepositoryInterface;
use App\Domain\Inspection\InspectionRegulationRepositoryInterface;
use App\Domain\Inspection\InspectionReleaseRepositoryInterface;
use App\Domain\Inspection\InspectionRepositoryInterface;
use App\Domain\Inspection\InspectionStatus;
use App\Domain\InventoryNumber\InventoryNumberRepositoryInterface;
use App\Domain\User\UserRepositoryInterface;
use App\Infrastructure\Http\Auth\CurrentUser;
use App\Infrastructure\Http\Flash;
use App\Infrastructure\Http\Request;
use App\Infrastructure\Http\Response;
use App\Infrastructure\Http\View;
use DateTimeImmutable;

/**
 * Inspections (migration 190, formerly "Elektroprüfung"): due list over all
 * types (/pruefungen), inspection page of a unit with recording, history,
 * attachments and the release of blocks by an administrator.
 */
final class InspectionController
{
    private const RECENT_LIMIT = 100;

    public function __construct(
        private readonly QueryBus $queries,
        private readonly InspectionService $service,
        private readonly InspectionStatusService $status,
        private readonly InspectionAccess $access,
        private readonly InspectionRepositoryInterface $inspections,
        private readonly InspectionProviderRepositoryInterface $providers,
        private readonly InspectionRegulationRepositoryInterface $regulations,
        private readonly InspectionReleaseRepositoryInterface $releases,
        private readonly InventoryNumberRepositoryInterface $inventoryNumbers,
        private readonly UserRepositoryInterface $users,
        private readonly RentalInspectionGate $gate,
        private readonly ?\App\Domain\Rma\RmaRepositoryInterface $rmas = null,
    ) {
    }

    /** GET /pruefungen: open a unit by number/barcode, due list with filters, recent inspections. */
    public function index(Request $request): void
    {
        $query = trim((string) ($request->query('nummer') ?? ''));
        $notFound = false;
        if ($query !== '') {
            $unit = $this->inventoryNumbers->findByNumber($query) ?? $this->inventoryNumbers->findByNumber(mb_strtoupper($query));
            if ($unit !== null) {
                Response::redirect('/inventurnummern/' . $unit->id . '/pruefungen');

                return;
            }
            $notFound = true;
        }

        $typeFilter = trim((string) ($request->query('typ') ?? ''));
        $statusFilter = trim((string) ($request->query('status') ?? 'offen'));
        $providerFilter = trim((string) ($request->query('dienstleister') ?? ''));
        $search = trim((string) ($request->query('suche') ?? ''));
        $today = new DateTimeImmutable('today');

        $rows = $this->status->overview($today, $typeFilter !== '' ? $typeFilter : null);
        $rows = array_values(array_filter($rows, static function (array $row) use ($statusFilter, $providerFilter, $search): bool {
            $state = $row['state'];
            if ($statusFilter === 'offen' && !$state->status->needsAttention()) {
                return false;
            }
            if ($statusFilter !== '' && $statusFilter !== 'offen' && $statusFilter !== 'alle' && $state->status->value !== $statusFilter) {
                return false;
            }
            if ($providerFilter !== '' && $state->latest?->providerId !== $providerFilter) {
                return false;
            }
            if ($search !== '') {
                $needle = mb_strtolower($search);
                if (!str_contains(mb_strtolower($row['number']), $needle) && !str_contains(mb_strtolower($row['articleLabel']), $needle)) {
                    return false;
                }
            }

            return true;
        }));
        usort($rows, static function (array $a, array $b): int {
            $rank = static fn ($s) => match ($s->status) {
                InspectionStatus::Failed => 0,
                InspectionStatus::Expired => 1,
                InspectionStatus::Missing => 2,
                InspectionStatus::DueSoon => 3,
                default => 4,
            };
            $byRank = $rank($a['state']) <=> $rank($b['state']);
            if ($byRank !== 0) {
                return $byRank;
            }
            $dueA = $a['state']->dueDate()?->format('Y-m-d') ?? '0000';
            $dueB = $b['state']->dueDate()?->format('Y-m-d') ?? '0000';

            return [$dueA, $a['number']] <=> [$dueB, $b['number']];
        });

        echo View::page('inspections/index', [
            'query' => $query,
            'notFound' => $notFound,
            'rows' => $rows,
            'types' => $this->status->typesById(),
            'providers' => $this->providers->findAll(),
            'typeFilter' => $typeFilter,
            'statusFilter' => $statusFilter,
            'providerFilter' => $providerFilter,
            'search' => $search,
            'recent' => $this->inspections->findRecent(self::RECENT_LIMIT, $typeFilter !== '' ? $typeFilter : null, $search !== '' ? $search : null),
        ], activeNav: 'electrical-inspection', title: 'Prüfungen');
    }

    /** GET /inventurnummern/{inventoryNumberId}/pruefungen (optional ?typ=<id> preselects the type to record). */
    public function unit(Request $request): void
    {
        $this->renderUnit($request->param('inventoryNumberId'), null, (string) ($request->query('typ') ?? ''), [], []);
    }

    public function edit(Request $request): void
    {
        $inspection = $this->inspections->findById($request->param('id'));
        if ($inspection === null || $inspection->inventoryNumberId !== $request->param('inventoryNumberId')) {
            Response::notFound('Prüfung wurde nicht gefunden.');

            return;
        }
        $this->renderUnit($inspection->inventoryNumberId, $inspection, $inspection->inspectionTypeId, [], []);
    }

    public function store(Request $request): void
    {
        $unitId = $request->param('inventoryNumberId');
        $typeId = (string) ($request->input('inspection_type_id') ?? '');
        try {
            $id = $this->service->record($this->input($request, $unitId, $typeId), CurrentUser::get());
        } catch (ValidationException $e) {
            Flash::error('Die Prüfung wurde nicht gespeichert – bitte die markierten Angaben prüfen.');
            $this->renderUnit($unitId, null, $typeId, $e->errors(), $request->post);

            return;
        } catch (NotFoundException $e) {
            Response::notFound($e->getMessage());

            return;
        }
        $attachmentErrors = $this->storeAttachments($request, $id);
        $inspection = $this->inspections->findById($id);
        $message = $inspection !== null && !$inspection->passed ? 'Die Prüfung wurde als „nicht bestanden“ erfasst.' : 'Die Prüfung wurde erfasst.';
        Flash::success($message);
        if ($attachmentErrors !== []) {
            Flash::error(implode(' ', $attachmentErrors));
        }
        Response::redirect('/inventurnummern/' . $unitId . '/pruefungen');
    }

    public function update(Request $request): void
    {
        $unitId = $request->param('inventoryNumberId');
        $id = $request->param('id');
        $inspection = $this->inspections->findById($id);
        if ($inspection === null || $inspection->inventoryNumberId !== $unitId) {
            Response::notFound('Prüfung wurde nicht gefunden.');

            return;
        }
        try {
            $this->service->update($id, $this->input($request, $unitId, $inspection->inspectionTypeId), CurrentUser::get());
        } catch (ValidationException $e) {
            Flash::error(implode(' ', $e->errors()));
            $this->renderUnit($unitId, $inspection, $inspection->inspectionTypeId, $e->errors(), $request->post);

            return;
        }
        $attachmentErrors = $this->storeAttachments($request, $id);
        Flash::success('Die Prüfung wurde aktualisiert.');
        if ($attachmentErrors !== []) {
            Flash::error(implode(' ', $attachmentErrors));
        }
        Response::redirect('/inventurnummern/' . $unitId . '/pruefungen');
    }

    public function destroy(Request $request): void
    {
        $unitId = $request->param('inventoryNumberId');
        try {
            $this->service->delete($request->param('id'), CurrentUser::get());
            Flash::success('Die Prüfung wurde gelöscht.');
        } catch (ValidationException | NotFoundException $e) {
            Flash::error($e instanceof ValidationException ? implode(' ', $e->errors()) : $e->getMessage());
        }
        Response::redirect('/inventurnummern/' . $unitId . '/pruefungen');
    }

    /** POST /pruefungen/{id}/anhaenge */
    public function attach(Request $request): void
    {
        $inspection = $this->inspections->findById($request->param('id'));
        if ($inspection === null) {
            Response::notFound('Prüfung wurde nicht gefunden.');

            return;
        }
        $errors = $this->storeAttachments($request, $inspection->id);
        if ($errors !== []) {
            Flash::error(implode(' ', $errors));
        } else {
            Flash::success('Der Anhang wurde hochgeladen.');
        }
        Response::redirect('/inventurnummern/' . $inspection->inventoryNumberId . '/pruefungen#pruefung-' . $inspection->id);
    }

    /** GET /pruefungen/anhaenge/{id} */
    public function downloadAttachment(Request $request): void
    {
        $found = $this->service->attachmentPath($request->param('id'));
        if ($found === null || !is_file($found['path'])) {
            Response::notFound('Anhang wurde nicht gefunden.');

            return;
        }
        Response::file($found['path'], $found['attachment']->originalFilename, $found['attachment']->mimeType);
    }

    /** POST /pruefungen/anhaenge/{id}/loeschen (Artikelverwaltung) */
    public function deleteAttachment(Request $request): void
    {
        $attachment = $this->inspections->findAttachment($request->param('id'));
        $inspection = $attachment !== null ? $this->inspections->findById($attachment->inspectionId) : null;
        if ($attachment === null || $inspection === null) {
            Response::notFound('Anhang wurde nicht gefunden.');

            return;
        }
        $this->service->deleteAttachment($attachment->id);
        Flash::success('Der Anhang wurde gelöscht.');
        Response::redirect('/inventurnummern/' . $inspection->inventoryNumberId . '/pruefungen#pruefung-' . $inspection->id);
    }

    /** POST /inventurnummern/{inventoryNumberId}/pruefungen/freigabe (administrators) */
    public function release(Request $request): void
    {
        $unitId = $request->param('inventoryNumberId');
        $unit = $this->inventoryNumbers->findById($unitId);
        if ($unit === null) {
            Response::notFound('Inventurnummer wurde nicht gefunden.');

            return;
        }
        try {
            $this->gate->releaseUnit(
                $unit,
                (string) ($request->input('inspection_type_id') ?? ''),
                CurrentUser::get(),
                (string) ($request->input('scope') ?? ''),
                $request->input('valid_until'),
                $request->input('reason'),
            );
            Flash::success('Die Sperre wurde aufgehoben und protokolliert.');
        } catch (ValidationException $e) {
            Flash::error(implode(' ', $e->errors()));
        }
        Response::redirect('/inventurnummern/' . $unitId . '/pruefungen');
    }

    /** Former URLs of the electrical inspection. */
    public function legacyIndex(Request $request): void
    {
        Response::redirect('/pruefungen' . (($n = $request->query('nummer')) !== null && $n !== '' ? '?nummer=' . rawurlencode($n) : ''));
    }

    public function legacyUnit(Request $request): void
    {
        Response::redirect('/inventurnummern/' . rawurlencode($request->param('inventoryNumberId')) . '/pruefungen');
    }

    private function input(Request $request, string $unitId, string $typeId): RecordInspectionInput
    {
        $passed = $request->input('result');

        return new RecordInspectionInput(
            inventoryNumberId: $unitId,
            inspectionTypeId: $typeId,
            inspectedAt: $request->input('inspected_at'),
            intervalMonths: $request->input('interval_months'),
            passed: $passed === 'passed' ? true : ($passed === 'failed' ? false : null),
            overrideReason: $request->input('override_reason'),
            providerId: $request->input('inspector_mode') === 'provider' ? $request->input('provider_id') : null,
            inspectorName: $request->input('inspector_name'),
            notes: $request->input('notes'),
            values: $request->inputMap('values'),
        );
    }

    /** @return string[] errors */
    private function storeAttachments(Request $request, string $inspectionId): array
    {
        $errors = [];
        foreach ($request->fileList('attachments') as $file) {
            if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            try {
                $this->service->attach($inspectionId, $file);
            } catch (ValidationException $e) {
                $errors[] = ($file['name'] ?? 'Datei') . ': ' . implode(' ', $e->errors());
            }
        }

        return $errors;
    }

    /**
     * @param array<string, string> $errors
     * @param array<string, mixed> $old
     */
    private function renderUnit(string $unitId, ?\App\Domain\Inspection\Inspection $editing, string $selectedTypeId, array $errors, array $old): void
    {
        try {
            $context = $this->queries->ask(new GetInventoryNumberContext($unitId));
        } catch (NotFoundException $e) {
            Response::notFound($e->getMessage());

            return;
        }
        $user = CurrentUser::get();
        $today = new DateTimeImmutable('today');
        $types = $this->status->typesById();
        $states = $this->status->statesForUnits([$unitId => $context->article->id], $today)[$unitId] ?? [];
        $history = $this->inspections->findByInventoryNumber($unitId);

        // Types the user may record: assigned ones first, then all other active types.
        $recordable = [];
        foreach ($states as $state) {
            if ($this->access->canRecord($user, $state->type, $today)) {
                $recordable[$state->type->id] = $state->type;
            }
        }
        foreach ($types as $type) {
            if ($type->isActive && !isset($recordable[$type->id]) && $this->access->canRecord($user, $type, $today)) {
                $recordable[$type->id] = $type;
            }
        }
        if ($editing !== null) {
            $recordable[$editing->inspectionTypeId] ??= $types[$editing->inspectionTypeId] ?? null;
            $recordable = array_filter($recordable);
        }
        if ($selectedTypeId === '' || !isset($recordable[$selectedTypeId])) {
            $selectedTypeId = (string) array_key_first($recordable);
        }

        $attachments = [];
        foreach ($history as $inspection) {
            $attachments[$inspection->id] = $this->inspections->findAttachments($inspection->id);
        }
        $userNames = [];
        foreach ($this->releases->findByInventoryNumber($unitId) as $release) {
            if ($release->releasedByUserId !== null) {
                $userNames[$release->releasedByUserId] ??= $this->users->findById($release->releasedByUserId)?->displayName() ?? '–';
            }
        }

        $selectedType = $recordable[$selectedTypeId] ?? null;
        echo View::page('inspections/unit', [
            'context' => $context,
            'states' => $states,
            'types' => $types,
            'history' => $history,
            'attachments' => $attachments,
            'recordable' => $recordable,
            'selectedType' => $selectedType,
            'defaultInterval' => $selectedType !== null ? $this->service->defaultIntervalFor($context->article->id, $selectedType) : null,
            'editing' => $editing,
            'errors' => $errors,
            'old' => $old,
            'providers' => $this->providers->findAll(),
            'regulations' => $this->regulations->findAll(),
            'releases' => $this->releases->findByInventoryNumber($unitId),
            'releaseUserNames' => $userNames,
            'rmas' => $this->rmas?->findByInventoryNumber($unitId) ?? [],
            'canManage' => $this->access->canManage($user),
            'canRelease' => $this->access->canRelease($user),
            'currentUserName' => $user?->displayName() ?? '',
        ], activeNav: 'electrical-inspection', title: 'Prüfungen: ' . $context->inventoryNumber->number);
    }
}
