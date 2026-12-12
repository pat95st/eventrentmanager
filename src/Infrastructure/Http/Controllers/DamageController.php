<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Controllers;

use App\Application\Command\CommandBus;
use App\Application\Damage\Command\AttachDamageFile;
use App\Application\Damage\Command\ChangeDamageStatus;
use App\Application\Damage\Command\CreateDamageInvoice;
use App\Application\Damage\Command\CreateRmaForDamage;
use App\Application\Damage\Command\DeleteDamage;
use App\Application\Damage\Command\DeleteDamageFile;
use App\Application\Damage\Command\ReleaseDamageBlock;
use App\Application\Damage\Command\ReportDamage;
use App\Application\Damage\Command\RetireInventoryNumber;
use App\Application\Damage\Command\UnretireInventoryNumber;
use App\Application\Damage\Command\UpdateDamage;
use App\Application\Damage\DamageLabels;
use App\Application\Damage\Query\DamageDetail;
use App\Application\Damage\Query\DamageListResult;
use App\Application\Damage\Query\GetDamage;
use App\Application\Damage\Query\ListDamages;
use App\Application\Query\QueryBus;
use App\Domain\Damage\DamageFilter;
use App\Domain\Damage\DamageLiability;
use App\Domain\Damage\DamageRepositoryInterface;
use App\Domain\Damage\DamageSettingsRepositoryInterface;
use App\Domain\Damage\DamageStatus;
use App\Domain\Exception\NotFoundException;
use App\Domain\Exception\ValidationException;
use App\Domain\InventoryNumber\InventoryNumberRepositoryInterface;
use App\Domain\Rental\RentalIssuedItemRepositoryInterface;
use App\Domain\Rental\RentalRepositoryInterface;
use App\Domain\User\Permission;
use App\Infrastructure\FileStorage\LocalFileStorage;
use App\Infrastructure\Http\Auth\CurrentUser;
use App\Infrastructure\Http\Flash;
use App\Infrastructure\Http\Pagination;
use App\Infrastructure\Http\Request;
use App\Infrastructure\Http\Response;
use App\Infrastructure\Http\View;
use App\Shared\Prefix;

/**
 * Damages (migration 192): list, report, assess, status, files, RMA, damage
 * invoice per event and retirement of units. Reporting needs "Ausgabe und
 * Rücknahme"; assessing, billing and retiring "Kautionen und Schäden"
 * (checked here in addition to the route guards, see canManage()).
 */
final class DamageController
{
    public function __construct(
        private readonly CommandBus $commands,
        private readonly QueryBus $queries,
        private readonly DamageRepositoryInterface $damages,
        private readonly DamageSettingsRepositoryInterface $settings,
        private readonly RentalRepositoryInterface $rentals,
        private readonly RentalIssuedItemRepositoryInterface $issuedItems,
        private readonly InventoryNumberRepositoryInterface $inventoryNumbers,
        private readonly DamageLabels $labels,
        private readonly LocalFileStorage $fileStorage,
    ) {
    }

    public function index(Request $request): void
    {
        $statusRaw = (string) $request->query('status', 'offen');
        $status = DamageStatus::tryFrom($statusRaw);
        $liability = DamageLiability::tryFrom((string) $request->query('haftung', ''));
        $search = trim((string) $request->query('q', ''));
        $filter = new DamageFilter(
            status: $status,
            openOnly: $statusRaw === 'offen',
            liability: $liability,
            searchTerm: $search !== '' ? $search : null,
            // Missing accessories (migration 209): provisional damages past their deadline.
            returnOverdueOn: $statusRaw === 'nachlieferung-ueberfaellig' ? new \DateTimeImmutable('today') : null,
        );
        $page = Pagination::page($request);
        $pageSize = Pagination::pageSize($request, CurrentUser::get());
        $result = $this->queries->ask(new ListDamages($filter, $page, $pageSize));
        assert($result instanceof DamageListResult);

        $viewData = [
            'result' => $result,
            'selectedStatus' => $statusRaw,
            'selectedLiability' => $liability,
            'search' => $search,
            'page' => $result->page,
            'pageSize' => $result->pageSize,
            'totalCount' => $result->total,
            'totalPages' => max(1, (int) ceil($result->total / $result->pageSize)),
            'paginationBaseUrl' => '/schaeden',
            'paginationQuery' => array_filter(['status' => $statusRaw, 'haftung' => $liability?->value ?? '', 'q' => $search], static fn ($v) => $v !== ''),
            'canManage' => $this->canManage(),
            'overdueAccessoryReturns' => \App\Infrastructure\Http\DamageLookup::overdueAccessoryReturns(),
        ];
        if (Pagination::isAjax($request)) {
            echo View::render('damages/_table', $viewData);

            return;
        }
        echo View::page('damages/index', $viewData, activeNav: 'damages', title: 'Schäden');
    }

    /** Form "Schaden melden", prefilled from ?veranstaltung=, ?ausgabe= or ?inventurnummer=. */
    public function create(Request $request): void
    {
        $this->renderForm([
            'rental_id' => (string) $request->query('veranstaltung', ''),
            'issued_item_id' => (string) $request->query('ausgabe', ''),
            'inventory_number' => (string) $request->query('inventurnummer', ''),
            'blocks_unit' => $this->settings->get()->blockUnitDefault ? '1' : '0',
        ], []);
    }

    public function store(Request $request): void
    {
        $old = $this->formInput($request);
        $inventoryNumberId = null;
        if ($old['issued_item_id'] === '' && $old['inventory_number'] !== '') {
            $unit = $this->inventoryNumbers->findByNumber(Prefix::normalize($old['inventory_number']))
                ?? $this->inventoryNumbers->findById($old['inventory_number']);
            if ($unit === null) {
                $this->renderForm($old, ['inventory_number' => 'Diese Inventarnummer gibt es nicht.']);

                return;
            }
            $inventoryNumberId = $unit->id;
        }

        $user = CurrentUser::get();
        try {
            $damageId = (string) $this->commands->dispatch(new ReportDamage(
                rentalId: $old['rental_id'] !== '' ? $old['rental_id'] : null,
                inventoryNumberId: $inventoryNumberId,
                issuedItemId: $old['issued_item_id'] !== '' ? $old['issued_item_id'] : null,
                title: $old['title'],
                description: $old['description'],
                liability: $old['liability'] !== '' ? $old['liability'] : null,
                isTotalLoss: $old['is_total_loss'] === '1',
                estimatedAmount: $old['estimated_amount'],
                blocksUnit: $old['blocks_unit'] === '1',
                reportedByUserId: $user?->id,
                reportedByName: $user?->displayName(),
            ));
        } catch (ValidationException $e) {
            $this->renderForm($old, $e->errors());

            return;
        } catch (NotFoundException $e) {
            Response::notFound($e->getMessage());

            return;
        }

        $this->attachFiles($request, $damageId);
        Flash::success('Der Schaden wurde gemeldet.');
        $back = (string) $request->input('back', '');
        Response::redirect(str_starts_with($back, '/veranstaltungen/') ? $back : '/schaeden/' . $damageId);
    }

    public function show(Request $request): void
    {
        $this->renderDetail($request->param('id'), [], []);
    }

    public function update(Request $request): void
    {
        if (!$this->requireManage()) {
            return;
        }
        $id = $request->param('id');
        $old = [
            'title' => (string) $request->input('title', ''),
            'description' => (string) $request->input('description', ''),
            'liability' => (string) $request->input('liability', ''),
            'is_total_loss' => $request->input('is_total_loss') === '1' ? '1' : '0',
            'estimated_amount' => (string) $request->input('estimated_amount', ''),
            'final_amount' => (string) $request->input('final_amount', ''),
            'blocks_unit' => $request->input('blocks_unit') === '1' ? '1' : '0',
            'accessory_return_deadline' => (string) $request->input('accessory_return_deadline', ''),
        ];
        try {
            $this->commands->dispatch(new UpdateDamage(
                damageId: $id,
                title: $old['title'],
                description: $old['description'],
                liability: $old['liability'],
                isTotalLoss: $old['is_total_loss'] === '1',
                estimatedAmount: $old['estimated_amount'],
                finalAmount: $old['final_amount'],
                blocksUnit: $old['blocks_unit'] === '1',
                // Missing accessories (migration 209): only sent for accessory damages.
                accessoryReturnDeadline: $request->input('accessory_return_deadline') !== null ? $old['accessory_return_deadline'] : null,
            ));
            if ($request->input('assess') === '1') {
                $this->commands->dispatch(new ChangeDamageStatus($id, DamageStatus::Bewertet->value));
            }
        } catch (ValidationException $e) {
            $this->renderDetail($id, $e->errors(), $old);

            return;
        } catch (NotFoundException $e) {
            Response::notFound($e->getMessage());

            return;
        }

        Flash::success($request->input('assess') === '1' ? 'Der Schaden wurde bewertet.' : 'Der Schaden wurde gespeichert.');
        Response::redirect('/schaeden/' . $id);
    }

    public function changeStatus(Request $request): void
    {
        if (!$this->requireManage()) {
            return;
        }
        $id = $request->param('id');
        try {
            $this->commands->dispatch(new ChangeDamageStatus($id, (string) $request->input('status', ''), $request->input('reason')));
            Flash::success('Der Status wurde geändert.');
        } catch (ValidationException $e) {
            Flash::error(implode(' ', $e->errors()));
        } catch (NotFoundException $e) {
            Response::notFound($e->getMessage());

            return;
        }
        Response::redirect('/schaeden/' . $id);
    }

    /** Missing accessories (migration 209): the customer delivered missing pieces later. */
    public function recordAccessoryReturn(Request $request): void
    {
        if (!$this->requireManage()) {
            return;
        }
        $id = $request->param('id');
        try {
            $notices = $this->commands->dispatch(new \App\Application\Damage\Command\RecordAccessoryReturn(
                $id,
                (string) $request->input('quantity', ''),
                CurrentUser::get()?->displayName(),
            ));
            Flash::success('Die Nachlieferung wurde erfasst.');
            foreach (is_array($notices) ? $notices : [] as $notice) {
                Flash::appendSuccess((string) $notice);
            }
        } catch (ValidationException $e) {
            Flash::error(implode(' ', $e->errors()));
        } catch (NotFoundException $e) {
            Response::notFound($e->getMessage());

            return;
        }
        $back = (string) $request->input('back', '');
        Response::redirect(str_starts_with($back, '/veranstaltungen/') ? $back : '/schaeden/' . $id);
    }

    public function releaseBlock(Request $request): void
    {
        if (!$this->requireManage(Permission::Artikelverwaltung)) {
            return;
        }
        $id = $request->param('id');
        try {
            $this->commands->dispatch(new ReleaseDamageBlock($id));
            Flash::success('Die Sperre des Exemplars wurde aufgehoben.');
        } catch (NotFoundException $e) {
            Response::notFound($e->getMessage());

            return;
        }
        Response::redirect('/schaeden/' . $id);
    }

    public function createRma(Request $request): void
    {
        if (!$this->requireManage(Permission::Artikelverwaltung)) {
            return;
        }
        $id = $request->param('id');
        try {
            $this->commands->dispatch(new CreateRmaForDamage($id, (string) $request->input('kind', 'extern')));
            Flash::success('Ein RMA-Vorgang wurde angelegt. Wird er abgeschlossen, ist das Exemplar wieder frei.');
        } catch (ValidationException $e) {
            Flash::error(implode(' ', $e->errors()));
        } catch (NotFoundException $e) {
            Response::notFound($e->getMessage());

            return;
        }
        Response::redirect('/schaeden/' . $id);
    }

    public function uploadFiles(Request $request): void
    {
        $id = $request->param('id');
        if ($this->damages->findById($id) === null) {
            Response::notFound('Schaden wurde nicht gefunden.');

            return;
        }
        $count = $this->attachFiles($request, $id);
        if ($count > 0) {
            Flash::success($count === 1 ? 'Die Datei wurde hochgeladen.' : $count . ' Dateien wurden hochgeladen.');
        }
        Response::redirect('/schaeden/' . $id);
    }

    public function viewFile(Request $request): void
    {
        try {
            $detail = $this->queries->ask(new GetDamage($request->param('id')));
        } catch (NotFoundException $e) {
            Response::notFound($e->getMessage());

            return;
        }
        assert($detail instanceof DamageDetail);
        foreach ($detail->files as $file) {
            if ($file->id === $request->param('fileId')) {
                Response::file($this->fileStorage->absolutePath($file->subDirectory(), $file->storedFilename), $file->originalFilename, $file->mimeType);

                return;
            }
        }
        Response::notFound('Datei wurde nicht gefunden.');
    }

    public function deleteFile(Request $request): void
    {
        $id = $request->param('id');
        try {
            $this->commands->dispatch(new DeleteDamageFile($request->param('fileId')));
            Flash::success('Die Datei wurde gelöscht.');
        } catch (NotFoundException $e) {
            Flash::error($e->getMessage());
        }
        Response::redirect('/schaeden/' . $id);
    }

    public function destroy(Request $request): void
    {
        if (!$this->requireManage()) {
            return;
        }
        $id = $request->param('id');
        $damage = $this->damages->findById($id);
        try {
            $this->commands->dispatch(new DeleteDamage($id));
            Flash::success('Der Schaden wurde gelöscht.');
        } catch (ValidationException $e) {
            Flash::error(implode(' ', $e->errors()));
            Response::redirect('/schaeden/' . $id);

            return;
        } catch (NotFoundException $e) {
            Response::notFound($e->getMessage());

            return;
        }
        Response::redirect($damage?->rentalId !== null ? '/veranstaltungen/' . $damage->rentalId . '/schaeden' : '/schaeden');
    }

    /** Damages of one event with the selection for the damage invoice. */
    public function rentalDamages(Request $request): void
    {
        $rental = $this->rentals->findById($request->param('id'));
        if ($rental === null) {
            Response::notFound('Die Veranstaltung wurde nicht gefunden.');

            return;
        }
        echo View::page('damages/rental', [
            'rental' => $rental,
            'customerName' => $this->labels->customer($rental->customerId),
            'damages' => $this->damages->findByRental($rental->id),
            'labels' => $this->labels,
            'issuedItems' => $this->issuedItems->findByRental($rental->id),
            'canManage' => $this->canManage(),
        ], activeNav: 'rentals', title: 'Schäden · ' . $rental->eventName);
    }

    /** Missing accessories (migration 209): sends the list of missing accessories to the customer. */
    public function emailMissingAccessories(Request $request): void
    {
        $rentalId = $request->param('id');
        $recipient = trim((string) $request->input('recipient_email', ''));
        try {
            $this->commands->dispatch(new \App\Application\Damage\Command\EmailMissingAccessories($rentalId, $recipient));
            Flash::success('Die Liste des fehlenden Zubehörs wurde an ' . $recipient . ' gesendet.');
        } catch (ValidationException $e) {
            Flash::error(implode(' ', $e->errors()));
        } catch (\App\Infrastructure\Mail\MailerException $e) {
            Flash::error('Die E-Mail konnte nicht gesendet werden: ' . $e->getMessage());
        } catch (NotFoundException $e) {
            Response::notFound($e->getMessage());

            return;
        }
        Response::redirect('/veranstaltungen/' . $rentalId);
    }

    public function createInvoice(Request $request): void
    {
        if (!$this->requireManage()) {
            return;
        }
        $rentalId = $request->param('id');
        try {
            $invoiceId = (string) $this->commands->dispatch(new CreateDamageInvoice($rentalId, $request->inputArray('damage_ids')));
        } catch (ValidationException $e) {
            Flash::error(implode(' ', $e->errors()));
            Response::redirect('/veranstaltungen/' . $rentalId . '/schaeden');

            return;
        } catch (NotFoundException $e) {
            Response::notFound($e->getMessage());

            return;
        }
        Flash::success('Die Schadensabrechnung wurde als Entwurf angelegt. Prüfen und versenden Sie sie wie eine Rechnung.');
        Response::redirect('/rechnungen/' . $invoiceId);
    }

    public function retire(Request $request): void
    {
        if (!$this->requireManage(Permission::Artikelverwaltung)) {
            return;
        }
        $id = $request->param('id');
        try {
            $this->commands->dispatch(new RetireInventoryNumber($id, $request->input('retired_at'), $request->input('retired_reason'), $request->input('retirement_type')));
            Flash::success('Das Exemplar wurde ausgemustert.');
        } catch (ValidationException $e) {
            Flash::error(implode(' ', $e->errors()));
        } catch (NotFoundException $e) {
            Response::notFound($e->getMessage());

            return;
        }
        $back = (string) $request->input('back', '');
        Response::redirect(str_starts_with($back, '/schaeden/') ? $back : '/inventurnummern/' . $id);
    }

    public function unretire(Request $request): void
    {
        if (!$this->requireManage(Permission::Artikelverwaltung)) {
            return;
        }
        $id = $request->param('id');
        try {
            $this->commands->dispatch(new UnretireInventoryNumber($id));
            Flash::success('Die Ausmusterung wurde aufgehoben.');
        } catch (NotFoundException $e) {
            Response::notFound($e->getMessage());

            return;
        }
        Response::redirect('/inventurnummern/' . $id);
    }

    /** Assess, bill, discard and delete damages. */
    private function canManage(?Permission $alternative = null): bool
    {
        $user = CurrentUser::get();

        return $user !== null && ($user->has(Permission::KautionenSchaeden) || ($alternative !== null && $user->has($alternative)));
    }

    private function requireManage(?Permission $alternative = null): bool
    {
        if ($this->canManage($alternative)) {
            return true;
        }
        http_response_code(403);
        echo View::page('errors/403', [], title: 'Keine Berechtigung');

        return false;
    }

    /** @return array<string, string> */
    private function formInput(Request $request): array
    {
        return [
            'rental_id' => trim((string) $request->input('rental_id', '')),
            'issued_item_id' => trim((string) $request->input('issued_item_id', '')),
            'inventory_number' => trim((string) $request->input('inventory_number', '')),
            'title' => (string) $request->input('title', ''),
            'description' => (string) $request->input('description', ''),
            'liability' => (string) $request->input('liability', ''),
            'is_total_loss' => $request->input('is_total_loss') === '1' ? '1' : '0',
            'estimated_amount' => (string) $request->input('estimated_amount', ''),
            'blocks_unit' => $request->input('blocks_unit') === '1' ? '1' : '0',
            'back' => (string) $request->input('back', ''),
        ];
    }

    /**
     * @param array<string, string> $old
     * @param array<string, string> $errors
     */
    private function renderForm(array $old, array $errors): void
    {
        $rental = ($old['rental_id'] ?? '') !== '' ? $this->rentals->findById($old['rental_id']) : null;
        $issuedItem = ($old['issued_item_id'] ?? '') !== '' ? $this->issuedItems->findById($old['issued_item_id']) : null;
        if ($issuedItem !== null && $rental === null) {
            $rental = $this->rentals->findById($issuedItem->rentalId);
        }
        $unit = null;
        if ($issuedItem !== null) {
            $unit = $this->inventoryNumbers->findById($issuedItem->inventoryNumberId);
        } elseif (($old['inventory_number'] ?? '') !== '') {
            $unit = $this->inventoryNumbers->findById($old['inventory_number'])
                ?? $this->inventoryNumbers->findByNumber(Prefix::normalize($old['inventory_number']));
            if ($unit !== null) {
                $old['inventory_number'] = $unit->number;
            }
        }

        echo View::page('damages/form', [
            'old' => $old,
            'errors' => $errors,
            'rental' => $rental,
            'issuedItem' => $issuedItem,
            'unit' => $unit,
            'unitLabel' => $unit !== null ? $this->labels->article($unit->articleId) : null,
            'issuedItems' => $rental !== null && $issuedItem === null ? $this->issuedItems->findByRental($rental->id) : [],
            'labels' => $this->labels,
        ], activeNav: 'damages', title: 'Schaden melden');
    }

    /**
     * @param array<string, string> $errors
     * @param array<string, string> $old
     */
    private function renderDetail(string $id, array $errors, array $old): void
    {
        try {
            $detail = $this->queries->ask(new GetDamage($id));
        } catch (NotFoundException $e) {
            Response::notFound($e->getMessage());

            return;
        }
        assert($detail instanceof DamageDetail);

        echo View::page('damages/show', [
            'detail' => $detail,
            'errors' => $errors,
            'old' => $old,
            'canManage' => $this->canManage(),
            'canManageUnit' => $this->canManage(Permission::Artikelverwaltung),
        ], activeNav: 'damages', title: 'Schaden · ' . $detail->damage->title);
    }

    private function attachFiles(Request $request, string $damageId): int
    {
        $files = $request->fileList('files');
        $count = 0;
        foreach ($files as $file) {
            if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            try {
                $this->commands->dispatch(new AttachDamageFile($damageId, $file));
                $count++;
            } catch (ValidationException $e) {
                Flash::error(implode(' ', $e->errors()));
            }
        }

        return $count;
    }
}
