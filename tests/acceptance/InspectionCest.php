<?php

declare(strict_types=1);

namespace Tests\Acceptance;

use Tests\Support\AcceptanceTester;

/**
 * Inspections (migration 190) end to end: shipped configuration, recording
 * with limit check, failure block and release by an administrator, the issue
 * gate on the checklist and the REST API.
 */
final class InspectionCest
{
    private const ELECTRICAL = 'a1e1c7a0-0000-4000-8000-000000000001';
    private const TRUSS_LIFT = 'a1e1c7a0-0000-4000-8000-000000000002';
    private const FIELD_VISUAL = 'a1e1c7a0-0000-4000-8000-000000000301';
    private const FIELD_INSULATION = 'a1e1c7a0-0000-4000-8000-000000000303';
    private const FIELD_FUNCTION = 'a1e1c7a0-0000-4000-8000-000000000306';
    private const MANUFACTURER_ID = '33333333-3333-4333-8333-333333333333';
    private const ARTICLE_ID = '44444444-4444-4444-8444-444444444444';
    private const UNIT_ID = '66666666-6666-4666-8666-666666666666';
    private const CUSTOMER_ID = '77777777-7777-4777-8777-777777777777';
    private const RENTAL_ID = '88888888-8888-4888-8888-888888888888';

    public function _before(AcceptanceTester $I): void
    {
        $I->haveInDatabase('manufacturers', ['id' => self::MANUFACTURER_ID, 'name' => 'Bosch']);
        $I->haveInDatabase('articles', [
            'id' => self::ARTICLE_ID,
            'name' => 'Scheinwerfer LED 500W',
            'manufacturer_id' => self::MANUFACTURER_ID,
            'prefix' => 'SCH',
            'protection_class' => 'II',
            'is_active' => 1,
            'is_billable' => 1,
            'daily_rental_price' => '25.00',
        ]);
        $I->haveInDatabase('inventory_numbers', ['id' => self::UNIT_ID, 'article_id' => self::ARTICLE_ID, 'number' => 'BOS-SCH-0001']);
        $I->haveInDatabase('article_inspection_types', ['article_id' => self::ARTICLE_ID, 'inspection_type_id' => self::ELECTRICAL]);
    }

    public function settingsListTheShippedInspectionTypes(AcceptanceTester $I): void
    {
        $I->loginAsAdmin();
        $I->amOnPage('/einstellungen/pruefungen');
        $I->seeResponseCodeIsSuccessful();
        $I->see('Elektroprüfung');
        $I->see('TÜV-Prüfung Traversenlift');

        $I->amOnPage('/einstellungen/pruefungen/typen/' . self::TRUSS_LIFT);
        $I->see('Drahtseil i. O.');
        $I->see('Prüfbericht-/Plakettennummer');

        // Names are shown as editable form values.
        $I->amOnPage('/einstellungen/pruefungen/regelungen');
        $I->seeInSource('value="DGUV Vorschrift 3"');
        $I->seeInSource('value="DGUV Vorschrift 54"');

        $I->amOnPage('/einstellungen/pruefungen/pruefrechte');
        $I->seeInSource('value="Elektrofachkraft"');
        $I->seeInSource('value="Sachkundiger Hebezeuge"');
    }

    public function aServiceProviderCanBeCreated(AcceptanceTester $I): void
    {
        $I->loginAsAdmin();
        $I->amOnPage('/einstellungen/pruefungen/dienstleister');
        $I->submitForm('form[action="/einstellungen/pruefungen/dienstleister"]', [
            'name' => 'TÜV Musterstadt',
            'city' => 'Musterstadt',
            'type_ids' => [self::TRUSS_LIFT],
        ]);
        $I->see('Der Prüfdienstleister wurde gespeichert.');
        $I->see('TÜV Musterstadt');
        $I->seeInDatabase('inspection_providers', ['name' => 'TÜV Musterstadt']);
    }

    public function theFormerUrlsRedirect(AcceptanceTester $I): void
    {
        $I->loginAsAdmin();
        $I->amOnPage('/inventurnummern/' . self::UNIT_ID . '/elektropruefungen');
        $I->seeCurrentUrlEquals('/inventurnummern/' . self::UNIT_ID . '/pruefungen');
        $I->see('Noch nicht geprüft');
    }

    public function passingDespiteAViolatedLimitNeedsAReason(AcceptanceTester $I): void
    {
        $I->loginAsAdmin();
        $I->amOnPage('/inventurnummern/' . self::UNIT_ID . '/pruefungen');
        // Protection class II: insulation resistance at least 2 MΩ.
        $I->submitForm('#inspection-form', $this->electricalForm('1,5', 'passed'));
        $I->see('bitte eine Begründung angeben');
        $I->dontSeeInDatabase('inspections', ['inventory_number_id' => self::UNIT_ID]);

        $I->submitForm('#inspection-form', $this->electricalForm('1,5', 'passed') + ['override_reason' => 'Messfehler, Nachmessung 2,4 MΩ']);
        $I->see('Die Prüfung wurde erfasst.');
        $I->seeInDatabase('inspections', ['inventory_number_id' => self::UNIT_ID, 'passed' => 1, 'override_reason' => 'Messfehler, Nachmessung 2,4 MΩ']);
        $I->seeInDatabase('inspection_values', ['field_id' => self::FIELD_INSULATION, 'value' => '1.5', 'min_value' => '2.0000']);
    }

    public function aFailedInspectionBlocksUntilAnAdministratorReleasesIt(AcceptanceTester $I): void
    {
        $I->loginAsAdmin();
        $I->amOnPage('/inventurnummern/' . self::UNIT_ID . '/pruefungen');
        $I->submitForm('#inspection-form', $this->electricalForm('0,5', 'failed'));
        $I->see('Die Prüfung wurde als „nicht bestanden“ erfasst.');
        $I->see('Für die Ausgabe gesperrt');

        $I->submitForm('form[action="/inventurnummern/' . self::UNIT_ID . '/pruefungen/freigabe"]', [
            'scope' => 'until_next_inspection',
            'reason' => 'Gerät wird nur als Deko ohne Strom verwendet',
        ]);
        $I->see('Die Sperre wurde aufgehoben und protokolliert.');
        $I->see('Gerät wird nur als Deko ohne Strom verwendet');
        $I->seeInDatabase('inspection_releases', ['inventory_number_id' => self::UNIT_ID, 'scope' => 'until_next_inspection']);
    }

    public function theChecklistAsksForConfirmationOfMissingInspections(AcceptanceTester $I): void
    {
        $this->haveSignedRental($I);
        $I->loginAsAdmin();

        $I->amOnPage('/veranstaltungen/' . self::RENTAL_ID . '/ausgabe');
        $I->see('1 Geräte ohne gültige Prüfung');
        $I->see('Elektroprüfung: noch nicht geprüft');

        // Issuing without confirmation is refused and opens the single dialog.
        $I->submitForm('form[action="/veranstaltungen/' . self::RENTAL_ID . '/ausgabe"]', ['number' => 'BOS-SCH-0001']);
        $I->see('Bitte die Ausgabe zuerst bestätigen');
        $I->see('Bestätigen und ausgeben');
        $I->dontSeeInDatabase('rental_issued_items', ['inventory_number_id' => self::UNIT_ID]);

        $I->submitForm('#inspection-focus-dialog form', []);
        $I->seeInDatabase('rental_inspection_confirmations', ['rental_id' => self::RENTAL_ID, 'inventory_number_id' => self::UNIT_ID, 'issue' => 'missing']);
        $I->seeInDatabase('rental_issued_items', ['rental_id' => self::RENTAL_ID, 'inventory_number_id' => self::UNIT_ID]);
    }

    public function aBlockedUnitCannotBeIssued(AcceptanceTester $I): void
    {
        $this->haveSignedRental($I);
        $I->updateInDatabase('inspection_types', ['on_expired' => 'block'], ['id' => self::ELECTRICAL]);
        $I->loginAsAdmin();

        $I->amOnPage('/veranstaltungen/' . self::RENTAL_ID . '/ausgabe');
        $I->see('Gesperrt');
        $I->submitForm('form[action="/veranstaltungen/' . self::RENTAL_ID . '/ausgabe"]', ['number' => 'BOS-SCH-0001']);
        $I->see('ist gesperrt');
        $I->dontSeeInDatabase('rental_issued_items', ['inventory_number_id' => self::UNIT_ID]);

        // Administrator: release for this rental only, then the unit can be issued.
        $I->submitForm('form[action="/veranstaltungen/' . self::RENTAL_ID . '/pruefungen-freigeben"]', [
            'scope' => 'rental',
            'reason' => 'Prüftermin morgen, Einsatz nur Vorführung',
        ]);
        $I->see('1 Sperre(n) aufgehoben');
        $I->seeInDatabase('inspection_releases', ['rental_id' => self::RENTAL_ID, 'scope' => 'rental']);
        $I->submitForm('form[action="/veranstaltungen/' . self::RENTAL_ID . '/ausgabe"]', ['number' => 'BOS-SCH-0001']);
        $I->seeInDatabase('rental_issued_items', ['rental_id' => self::RENTAL_ID, 'inventory_number_id' => self::UNIT_ID]);
    }

    public function theApiListsTypesAndRecordsInspections(AcceptanceTester $I): void
    {
        $token = $I->haveApiToken(['inventory:read', 'inventory:write']);

        [$status, $body] = $I->sendApiRequest('GET', '/inspection-types', $token);
        $I->assertSame(200, $status);
        $I->assertContains('Elektroprüfung', array_column($body['data'], 'name'));

        [$status, $body] = $I->sendApiRequest('POST', '/inventory-numbers/' . self::UNIT_ID . '/inspections', $token, [
            'inspection_type_id' => self::ELECTRICAL,
            'values' => [self::FIELD_VISUAL => true, self::FIELD_FUNCTION => true, self::FIELD_INSULATION => '3.2'],
        ]);
        $I->assertSame(201, $status, json_encode($body, JSON_THROW_ON_ERROR));
        $I->assertTrue($body['data']['passed']);
        $I->assertSame(12, $body['data']['interval_months']);

        [$status, $body] = $I->sendApiRequest('GET', '/inventory-numbers/' . self::UNIT_ID . '/inspections', $token);
        $I->assertSame(200, $status);
        $I->assertSame('gueltig', $body['meta']['status'][0]['status']);

        // Deprecated alias still delivers the former format.
        [$status, $body] = $I->sendApiRequest('GET', '/inventory-numbers/' . self::UNIT_ID . '/electrical-inspections', $token);
        $I->assertSame(200, $status);
        $I->assertSame('3.2', $body['data'][0]['insulation_resistance_mohm']);
        $I->assertSame(1, $body['data'][0]['validity_years']);
    }

    public function relatedPagesRenderWithoutErrors(AcceptanceTester $I): void
    {
        $I->haveInDatabase('inspection_providers', ['id' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa', 'name' => 'Elektro Schmidt']);
        $I->loginAsAdmin();
        $pages = [
            '/pruefungen',
            '/pruefungen?status=alle',
            '/inventurnummern/' . self::UNIT_ID . '/pruefungen?typ=' . self::TRUSS_LIFT,
            '/inventurnummern/' . self::UNIT_ID,
            '/artikel',
            '/artikel/' . self::ARTICLE_ID,
            '/artikel/' . self::ARTICLE_ID . '/bearbeiten',
            '/einstellungen/pruefungen/typen/' . self::ELECTRICAL . '?wert=' . self::FIELD_INSULATION,
            '/einstellungen/pruefungen/dienstleister?bearbeiten=aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
            '/einstellungen/pruefungen/wochenuebersicht',
            '/einstellungen/leitungen',
            '/einstellungen',
            '/benutzer/neu',
            '/statistiken/elektropruefungen',
        ];
        foreach ($pages as $page) {
            $I->amOnPage($page);
            $I->seeResponseCodeIsSuccessful();
            $I->dontSeeInSource('Warning:');
            $I->dontSeeInSource('Deprecated:');
            $I->dontSeeInSource('Fatal error');
        }
        $I->amOnPage('/artikel/' . self::ARTICLE_ID);
        $I->see('Prüfung: Elektroprüfung');
    }

    public function inspectionTypesAreAssignedInTheArticleForm(AcceptanceTester $I): void
    {
        $I->loginAsAdmin();
        $I->amOnPage('/artikel/' . self::ARTICLE_ID . '/bearbeiten');
        $I->submitForm('form[action="/artikel/' . self::ARTICLE_ID . '"]', [
            'inspection_type_ids' => [self::ELECTRICAL, self::TRUSS_LIFT],
            'inspection_intervals' => [self::TRUSS_LIFT => '6'],
            'protection_class' => 'I',
        ]);
        $I->seeInDatabase('article_inspection_types', ['article_id' => self::ARTICLE_ID, 'inspection_type_id' => self::TRUSS_LIFT, 'interval_months' => 6]);
        $I->seeInDatabase('article_inspection_types', ['article_id' => self::ARTICLE_ID, 'inspection_type_id' => self::ELECTRICAL]);
        $I->seeInDatabase('articles', ['id' => self::ARTICLE_ID, 'protection_class' => 'I']);

        $I->amOnPage('/inventurnummern/' . self::UNIT_ID . '/pruefungen');
        $I->see('TÜV-Prüfung Traversenlift');
        $I->see('6 Monate');
    }

    public function inspectionRightsAreAssignedToUsers(AcceptanceTester $I): void
    {
        $I->loginAsAdmin();
        $I->amOnPage('/benutzer/neu');
        $I->submitForm('form[action="/benutzer"]', [
            'email' => 'pruefer@example.test',
            'first_name' => 'Paul',
            'last_name' => 'Prüfer',
            'password' => 'GeheimesPasswort2026!',
            'permissions' => ['pruefungen'],
            'inspection_rights' => ['a1e1c7a0-0000-4000-8000-000000000102'],
            'inspection_right_until' => ['a1e1c7a0-0000-4000-8000-000000000102' => '2027-12-31'],
        ]);
        $userId = $I->grabFromDatabase('users', 'id', ['email' => 'pruefer@example.test']);
        $I->seeInDatabase('user_inspection_rights', ['user_id' => $userId, 'inspection_right_id' => 'a1e1c7a0-0000-4000-8000-000000000102', 'valid_until' => '2027-12-31']);
    }

    /** @return array<string, mixed> */
    private function electricalForm(string $insulation, string $result): array
    {
        return [
            'inspection_type_id' => self::ELECTRICAL,
            'inspector_mode' => 'internal',
            'values' => [
                self::FIELD_VISUAL => '1',
                self::FIELD_FUNCTION => '1',
                self::FIELD_INSULATION => $insulation,
            ],
            'result' => $result,
        ];
    }

    private function haveSignedRental(AcceptanceTester $I): void
    {
        $I->haveInDatabase('customers', [
            'id' => self::CUSTOMER_ID,
            'customer_number' => 'K-0001',
            'type' => 'privat',
            'first_name' => 'Erika',
            'last_name' => 'Muster',
            'street' => 'Hauptstraße 1',
            'postal_code' => '12345',
            'city' => 'Musterstadt',
            'id_checked_at' => '2026-01-01 10:00:00',
        ]);
        $start = (new \DateTimeImmutable('today'))->format('Y-m-d');
        $end = (new \DateTimeImmutable('+2 days'))->format('Y-m-d');
        $I->haveInDatabase('rentals', [
            'id' => self::RENTAL_ID,
            'customer_id' => self::CUSTOMER_ID,
            'event_name' => 'Sommerfest',
            'start_date' => $start,
            'end_date' => $end,
            'deployment_days' => 3,
            'terms_signed_at' => $start . ' 09:00:00',
        ]);
        $I->haveInDatabase('rental_items', [
            'id' => '99999999-9999-4999-8999-999999999999',
            'rental_id' => self::RENTAL_ID,
            'article_id' => self::ARTICLE_ID,
            'quantity' => 1,
        ]);
    }
}
