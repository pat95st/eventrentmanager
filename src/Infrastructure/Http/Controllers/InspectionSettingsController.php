<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Controllers;

use App\Application\Inspection\InspectionConfigService;
use App\Domain\Exception\NotFoundException;
use App\Domain\Exception\ValidationException;
use App\Domain\Inspection\InspectionProviderRepositoryInterface;
use App\Domain\Inspection\InspectionRegulationRepositoryInterface;
use App\Domain\Inspection\InspectionRightRepositoryInterface;
use App\Domain\Inspection\InspectionSettingsRepositoryInterface;
use App\Domain\Inspection\InspectionTypeRepositoryInterface;
use App\Domain\User\UserRepositoryInterface;
use App\Infrastructure\Http\Flash;
use App\Infrastructure\Http\Request;
use App\Infrastructure\Http\Response;
use App\Infrastructure\Http\View;

/** Settings › Prüfungen (migration 190), administrators only. */
final class InspectionSettingsController
{
    private const BASE = '/einstellungen/pruefungen';

    public function __construct(
        private readonly InspectionConfigService $config,
        private readonly InspectionTypeRepositoryInterface $types,
        private readonly InspectionRegulationRepositoryInterface $regulations,
        private readonly InspectionRightRepositoryInterface $rights,
        private readonly InspectionProviderRepositoryInterface $providers,
        private readonly InspectionSettingsRepositoryInterface $settings,
        private readonly UserRepositoryInterface $users,
    ) {
    }

    // --- Types -------------------------------------------------------------

    public function types(Request $request): void
    {
        echo View::page('settings/inspections/types', [
            'types' => $this->types->findAll(),
            'regulations' => $this->regulations->findAll(),
            'rights' => $this->rights->findAll(),
            'errors' => [],
            'old' => [],
        ], activeNav: 'settings-pruefungstypen', title: 'Prüfungstypen');
    }

    public function createType(Request $request): void
    {
        try {
            $id = $this->config->saveType(null, $this->typeData($request));
            Flash::success('Der Prüfungstyp wurde angelegt. Lege jetzt die zu erfassenden Prüfwerte fest.');
            Response::redirect(self::BASE . '/typen/' . $id);
        } catch (ValidationException $e) {
            Flash::error(implode(' ', $e->errors()));
            Response::redirect(self::BASE);
        }
    }

    public function type(Request $request): void
    {
        $type = $this->types->findById($request->param('id'));
        if ($type === null) {
            Response::notFound('Prüfungstyp wurde nicht gefunden.');

            return;
        }
        echo View::page('settings/inspections/type', [
            'type' => $type,
            'regulations' => $this->regulations->findAll(),
            'rights' => $this->rights->findAll(),
            'editFieldId' => (string) ($request->query('wert') ?? ''),
        ], activeNav: 'settings-pruefungstypen', title: 'Prüfungstyp: ' . $type->name);
    }

    public function saveType(Request $request): void
    {
        $id = $request->param('id');
        try {
            $this->config->saveType($id, $this->typeData($request));
            Flash::success('Der Prüfungstyp wurde gespeichert.');
        } catch (ValidationException $e) {
            Flash::error(implode(' ', $e->errors()));
        } catch (NotFoundException $e) {
            Response::notFound($e->getMessage());

            return;
        }
        Response::redirect(self::BASE . '/typen/' . $id);
    }

    public function deleteType(Request $request): void
    {
        try {
            $deleted = $this->config->deleteType($request->param('id'));
            Flash::success($deleted ? 'Der Prüfungstyp wurde gelöscht.' : 'Der Prüfungstyp wird bereits verwendet und wurde deshalb deaktiviert.');
        } catch (NotFoundException $e) {
            Flash::error($e->getMessage());
        }
        Response::redirect(self::BASE);
    }

    public function saveField(Request $request): void
    {
        $typeId = $request->param('id');
        $fieldId = $request->param('fieldId');
        try {
            $this->config->saveField($typeId, $fieldId !== '' ? $fieldId : null, [
                'label' => $request->input('label'),
                'field_type' => $request->input('field_type'),
                'unit' => $request->input('unit'),
                'min_value' => $request->input('min_value'),
                'max_value' => $request->input('max_value'),
                'expected_bool' => $request->input('expected_bool'),
                'protection_classes' => $request->inputArray('protection_classes'),
                'class_min' => $request->inputMap('class_min'),
                'class_max' => $request->inputMap('class_max'),
                'is_required' => $request->input('is_required') !== null,
                'is_active' => $request->input('is_active') !== null,
                'sort_order' => $request->input('sort_order'),
            ]);
            Flash::success('Der Prüfwert wurde gespeichert.');
        } catch (ValidationException $e) {
            Flash::error(implode(' ', $e->errors()));
            Response::redirect(self::BASE . '/typen/' . $typeId . ($fieldId !== '' ? '?wert=' . rawurlencode($fieldId) : '') . '#pruefwerte');

            return;
        } catch (NotFoundException $e) {
            Response::notFound($e->getMessage());

            return;
        }
        Response::redirect(self::BASE . '/typen/' . $typeId . '#pruefwerte');
    }

    public function deleteField(Request $request): void
    {
        $typeId = $request->param('id');
        try {
            $deleted = $this->config->deleteField($typeId, $request->param('fieldId'));
            Flash::success($deleted ? 'Der Prüfwert wurde gelöscht.' : 'Der Prüfwert wurde bereits erfasst und deshalb deaktiviert.');
        } catch (NotFoundException $e) {
            Flash::error($e->getMessage());
        }
        Response::redirect(self::BASE . '/typen/' . $typeId . '#pruefwerte');
    }

    /** @return array<string, mixed> */
    private function typeData(Request $request): array
    {
        return [
            'name' => $request->input('name'),
            'description' => $request->input('description'),
            'interval_months' => $request->input('interval_months'),
            'due_soon_days' => $request->input('due_soon_days'),
            'on_fail_block' => $request->input('on_fail_block') !== null,
            'on_fail_create_rma' => $request->input('on_fail_create_rma') !== null,
            'on_fail_rma_kind' => $request->input('on_fail_rma_kind'),
            'on_fail_notify' => $request->input('on_fail_notify') !== null,
            'notify_rights_holders' => $request->input('notify_rights_holders') !== null,
            'notify_admins' => $request->input('notify_admins') !== null,
            'notify_emails' => $request->input('notify_emails'),
            'on_expired' => $request->input('on_expired'),
            'is_active' => $request->input('is_active') !== null,
            'sort_order' => $request->input('sort_order'),
            'regulation_ids' => $request->inputArray('regulation_ids'),
            'right_ids' => $request->inputArray('right_ids'),
        ];
    }

    // --- Regulations -------------------------------------------------------

    public function regulations(Request $request): void
    {
        echo View::page('settings/inspections/regulations', [
            'regulations' => $this->regulations->findAll(),
        ], activeNav: 'settings-pruefregelungen', title: 'Prüfungsregelungen');
    }

    public function saveRegulation(Request $request): void
    {
        $this->run(fn () => $this->config->saveRegulation($request->param('id') ?: null, [
            'code' => $request->input('code'),
            'title' => $request->input('title'),
            'url' => $request->input('url'),
            'sort_order' => $request->input('sort_order'),
            'is_active' => $request->input('is_active') !== null,
        ]), 'Die Regelung wurde gespeichert.', self::BASE . '/regelungen');
    }

    public function deleteRegulation(Request $request): void
    {
        $this->runDelete(fn () => $this->config->deleteRegulation($request->param('id')), 'Die Regelung', self::BASE . '/regelungen');
    }

    // --- Rights ------------------------------------------------------------

    public function rights(Request $request): void
    {
        $rights = $this->rights->findAll();
        $holders = $this->rights->holdersOf(array_map(static fn ($r) => $r->id, $rights));
        $holderNames = [];
        foreach ($holders as $userId => $userRights) {
            $user = $this->users->findById($userId);
            if ($user === null) {
                continue;
            }
            foreach ($userRights as $rightId => $validUntil) {
                $holderNames[$rightId][] = ['name' => $user->displayName(), 'validUntil' => $validUntil, 'active' => $user->isActive];
            }
        }
        echo View::page('settings/inspections/rights', [
            'rights' => $rights,
            'holders' => $holderNames,
            'types' => $this->types->findAll(),
        ], activeNav: 'settings-pruefrechte', title: 'Prüfrechte');
    }

    public function saveRight(Request $request): void
    {
        $this->run(fn () => $this->config->saveRight($request->param('id') ?: null, [
            'name' => $request->input('name'),
            'description' => $request->input('description'),
            'is_active' => $request->input('is_active') !== null,
        ]), 'Das Prüfrecht wurde gespeichert.', self::BASE . '/pruefrechte');
    }

    public function deleteRight(Request $request): void
    {
        $this->runDelete(fn () => $this->config->deleteRight($request->param('id')), 'Das Prüfrecht', self::BASE . '/pruefrechte');
    }

    // --- Providers ---------------------------------------------------------

    public function providers(Request $request): void
    {
        echo View::page('settings/inspections/providers', [
            'providers' => $this->providers->findAll(),
            'types' => $this->types->findAll(),
            'editId' => (string) ($request->query('bearbeiten') ?? ''),
        ], activeNav: 'settings-pruefdienstleister', title: 'Prüfdienstleister');
    }

    public function saveProvider(Request $request): void
    {
        $this->run(fn () => $this->config->saveProvider($request->param('id') ?: null, [
            'name' => $request->input('name'),
            'contact_person' => $request->input('contact_person'),
            'street' => $request->input('street'),
            'postal_code' => $request->input('postal_code'),
            'city' => $request->input('city'),
            'phone' => $request->input('phone'),
            'email' => $request->input('email'),
            'notes' => $request->input('notes'),
            'is_active' => $request->input('is_active') !== null,
            'type_ids' => $request->inputArray('type_ids'),
        ]), 'Der Prüfdienstleister wurde gespeichert.', self::BASE . '/dienstleister');
    }

    public function deleteProvider(Request $request): void
    {
        $this->runDelete(fn () => $this->config->deleteProvider($request->param('id')), 'Der Prüfdienstleister', self::BASE . '/dienstleister');
    }

    // --- Digest ------------------------------------------------------------

    public function digest(Request $request): void
    {
        echo View::page('settings/inspections/digest', [
            'settings' => $this->settings->get(),
            'users' => $this->users->findAllActive(),
        ], activeNav: 'settings-pruefungen-wochenuebersicht', title: 'Wochenübersicht Prüfungen');
    }

    public function saveDigest(Request $request): void
    {
        $this->run(fn () => $this->config->saveDigestSettings([
            'digest_enabled' => $request->input('digest_enabled') !== null,
            'digest_weekday' => $request->input('digest_weekday'),
            'digest_user_ids' => $request->inputArray('digest_user_ids'),
            'digest_emails' => $request->input('digest_emails'),
        ]), 'Die Einstellungen der Wochenübersicht wurden gespeichert.', self::BASE . '/wochenuebersicht');
    }

    // --- Helpers -----------------------------------------------------------

    private function run(callable $action, string $success, string $redirect): void
    {
        try {
            $action();
            Flash::success($success);
        } catch (ValidationException $e) {
            Flash::error(implode(' ', $e->errors()));
        } catch (NotFoundException $e) {
            Flash::error($e->getMessage());
        }
        Response::redirect($redirect);
    }

    private function runDelete(callable $action, string $subject, string $redirect): void
    {
        try {
            $deleted = $action();
            Flash::success($deleted ? $subject . ' wurde gelöscht.' : $subject . ' wird bereits verwendet und wurde deshalb deaktiviert.');
        } catch (NotFoundException $e) {
            Flash::error($e->getMessage());
        }
        Response::redirect($redirect);
    }
}
