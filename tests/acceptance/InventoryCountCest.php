<?php

declare(strict_types=1);

namespace Tests\Acceptance;

use Tests\Support\AcceptanceTester;

/**
 * Inventory counts (migration 201) end to end: start a count for a
 * warehouse, send scans like the PWA does (JSON batch, idempotent), close,
 * write off the missing unit as lost and see the disposal in the
 * depreciation report.
 */
final class InventoryCountCest
{
    private const WAREHOUSE_ID = '11111111-1111-4111-8111-111111111111';
    private const OTHER_WAREHOUSE_ID = '22222222-2222-4222-8222-222222222222';
    private const MANUFACTURER_ID = '33333333-3333-4333-8333-333333333333';
    private const ARTICLE_ID = '44444444-4444-4444-8444-444444444444';
    private const FOUND_ID = '66666666-6666-4666-8666-666666666601';
    private const MISSING_ID = '66666666-6666-4666-8666-666666666602';
    private const ELSEWHERE_ID = '66666666-6666-4666-8666-666666666603';

    public function _before(AcceptanceTester $I): void
    {
        $I->haveInDatabase('warehouses', ['id' => self::WAREHOUSE_ID, 'name' => 'Hauptlager', 'street' => 'Lagerstr. 1', 'postal_code' => '12345', 'city' => 'Musterstadt']);
        $I->haveInDatabase('warehouses', ['id' => self::OTHER_WAREHOUSE_ID, 'name' => 'Außenlager', 'street' => 'Feldweg 2', 'postal_code' => '12345', 'city' => 'Musterstadt']);
        $I->haveInDatabase('manufacturers', ['id' => self::MANUFACTURER_ID, 'name' => 'Shure']);
        $I->haveInDatabase('articles', [
            'id' => self::ARTICLE_ID,
            'name' => 'Funkmikrofon',
            'manufacturer_id' => self::MANUFACTURER_ID,
            'prefix' => 'FUN',
            'is_active' => 1,
            'is_billable' => 1,
            'purchase_price' => '1200.00',
        ]);
        foreach ([self::FOUND_ID => 'SHU-FUN-0001', self::MISSING_ID => 'SHU-FUN-0002'] as $id => $number) {
            $I->haveInDatabase('inventory_numbers', ['id' => $id, 'article_id' => self::ARTICLE_ID, 'number' => $number, 'acquisition_date' => '2025-02-01', 'warehouse_id' => self::WAREHOUSE_ID]);
        }
        $I->haveInDatabase('inventory_numbers', ['id' => self::ELSEWHERE_ID, 'article_id' => self::ARTICLE_ID, 'number' => 'SHU-FUN-0003', 'acquisition_date' => '2025-02-01', 'warehouse_id' => self::OTHER_WAREHOUSE_ID]);
    }

    public function countScanCloseAndWriteOff(AcceptanceTester $I): void
    {
        $I->loginAsAdmin();
        $I->amOnPage('/inventuren');
        $I->see('Neue Inventur starten');
        $I->submitForm('form[action="/inventuren"]', ['warehouse_id' => self::WAREHOUSE_ID, 'not_seen_months' => '6']);

        $I->seeCurrentUrlMatches('~^/inventuren/[0-9a-f-]{36}/erfassen$~');
        $I->see('Erfassen: Hauptlager');
        $I->see('SHU-FUN-0001');
        $I->see('SHU-FUN-0002');
        $countId = $I->grabFromDatabase('inventory_counts', 'id', ['warehouse_id' => self::WAREHOUSE_ID, 'status' => 'offen']);
        $I->seeInDatabase('users', ['email' => 'admin@materialverleih.local']);

        // A second open count for the same warehouse is refused.
        $I->amOnPage('/inventuren');
        $I->submitForm('form[action="/inventuren"]', ['warehouse_id' => self::WAREHOUSE_ID]);
        $I->see('Für dieses Lager läuft bereits eine Inventur');

        // Scans as the PWA sends them: the queue as one JSON batch.
        $csrf = $I->grabValueFrom('form[action="/logout"] input[name="csrf_token"]');
        $batch = json_encode([
            ['code' => 'shu-fun-0001', 'client_id' => 'aaaaaaaa-0000-4000-8000-000000000001', 'scanned_at' => date('c')],
            ['code' => 'SHU-FUN-0003', 'client_id' => 'aaaaaaaa-0000-4000-8000-000000000002'],
            ['code' => 'FREMD-42', 'client_id' => 'aaaaaaaa-0000-4000-8000-000000000003'],
        ], JSON_THROW_ON_ERROR);
        $I->sendAjaxPostRequest('/inventuren/' . $countId . '/scans', ['csrf_token' => $csrf, 'scans' => $batch]);
        $I->seeResponseCodeIs(200);
        $I->seeInSource('"category":"gefunden"');
        $I->seeInSource('"category":"falscher_ort"');
        $I->seeInSource('"category":"unbekannt"');
        // Resubmitting the same queue does not count anything twice.
        $I->sendAjaxPostRequest('/inventuren/' . $countId . '/scans', ['csrf_token' => $csrf, 'scans' => $batch]);
        $I->seeInSource('"duplicate":true');
        $I->seeNumRecords(3, 'inventory_count_scans', ['inventory_count_id' => $countId]);

        $I->amOnPage('/inventuren/' . $countId . '/stand');
        $I->seeInSource('"status":"offen"');

        // Live reconciliation and closing.
        $I->amOnPage('/inventuren/' . $countId);
        $I->see('Zwischenstand');
        $I->submitForm('form[action$="/abschliessen"]', []);
        $I->see('Die Inventur wurde abgeschlossen.');
        $I->see('Fehlend (1)');
        $I->see('Falscher Ort (1)');
        $I->see('Unbekannte Codes (1)');
        $I->seeInDatabase('inventory_counts', ['id' => $countId, 'status' => 'abgeschlossen']);

        // Scans after closing are refused (409) instead of being dropped silently.
        $I->sendAjaxPostRequest('/inventuren/' . $countId . '/scans', ['csrf_token' => $csrf, 'scans' => json_encode([['code' => 'SHU-FUN-0002']])]);
        $I->seeResponseCodeIs(409);

        // Write off the missing unit as lost.
        $I->amOnPage('/inventuren/' . $countId);
        $missingItem = $I->grabFromDatabase('inventory_count_items', 'id', ['inventory_count_id' => $countId, 'category' => 'fehlend']);
        $I->submitForm('#kat-fehlend form', ['action' => 'write_off', 'item_ids' => [$missingItem], 'write_off_date' => date('Y') . '-06-30']);
        $I->see('1 Exemplar(e) als verloren ausgebucht.');
        $I->seeInDatabase('inventory_numbers', ['id' => self::MISSING_ID, 'retired_at' => date('Y') . '-06-30', 'retirement_type' => 'verloren', 'retired_inventory_count_id' => $countId]);
        $I->seeInDatabase('inventory_count_items', ['id' => $missingItem, 'resolution' => 'ausgebucht']);
        $I->seeInDatabase('audit_log', ['entity_type' => 'inventory_number', 'entity_id' => self::MISSING_ID, 'action' => 'retired']);

        // Relocate the unit found in the wrong warehouse.
        $wrongItem = $I->grabFromDatabase('inventory_count_items', 'id', ['inventory_count_id' => $countId, 'category' => 'falscher_ort']);
        $I->submitForm('#kat-falscher_ort form', ['action' => 'relocate', 'item_ids' => [$wrongItem]]);
        $I->see('1 Exemplar(e) diesem Lager zugeordnet.');
        $I->seeInDatabase('inventory_numbers', ['id' => self::ELSEWHERE_ID, 'warehouse_id' => self::WAREHOUSE_ID]);

        // The loss is a disposal in the depreciation report.
        $I->amOnPage('/berichte/abschreibungen?jahr=' . date('Y'));
        $I->see('Abgang (Ausgemustert: Verloren) am 30.06.' . date('Y'));

        $I->amOnPage('/inventuren/' . $countId . '/protokoll.csv');
        $I->seeInSource('SHU-FUN-0002');
        $I->amOnPage('/inventuren/' . $countId . '/drucken');
        $I->see('Inventurprotokoll: Hauptlager');
    }

    public function notSeenReportListsUnitsWithoutRecentSightings(AcceptanceTester $I): void
    {
        $I->updateInDatabase('inventory_numbers', ['created_at' => '2024-01-01 10:00:00'], ['id' => self::MISSING_ID]);
        $I->loginAsAdmin();
        $I->amOnPage('/inventuren/lange-nicht-gesehen?monate=12');
        $I->seeResponseCodeIsSuccessful();
        $I->see('SHU-FUN-0002');
        $I->dontSee('SHU-FUN-0001');
    }

    public function unitFormStoresTheHomeWarehouse(AcceptanceTester $I): void
    {
        $I->loginAsAdmin();
        $I->amOnPage('/inventurnummern/' . self::FOUND_ID);
        $I->see('Soll-Lager');
        $I->see('Hauptlager');
    }
}
