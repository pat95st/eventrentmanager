<?php

declare(strict_types=1);

namespace Tests\Unit\Infrastructure\Pdf;

use App\Application\Settings\Command\UpdateDocumentFooterSettings;
use App\Application\Settings\Command\UpdateDocumentFooterSettingsHandler;
use App\Domain\Exception\ValidationException;
use App\Domain\Settings\DocumentFooterSettings;
use App\Domain\Settings\DocumentFooterSettingsRepositoryInterface;
use App\Infrastructure\Pdf\DocumentFooter;
use Codeception\Test\Unit;

final class DocumentFooterTest extends Unit
{
    /** @return array<string, string|null> */
    private function values(): array
    {
        return [
            'firma' => 'Muster & Partner GbR',
            'strasse' => 'Winkel 16',
            'plz' => '91572',
            'ort' => 'Bechhofen',
            'telefon' => '09825/1234',
            'email' => null,
            'web' => '',
            'steuernummer' => '203/166/52809',
            'iban' => 'DE73 7659 1000 0002 5443 26',
            'bank' => 'VR-Bank',
            'bic' => null,
        ];
    }

    public function testAutomaticFooterUsesDefaultColumnsAndDropsEmptyLines(): void
    {
        $columns = DocumentFooter::columnLines(new DocumentFooterSettings(), $this->values());

        self::assertSame([
            ['Muster & Partner GbR', 'Winkel 16', '91572 Bechhofen'],
            ['Tel.: 09825/1234'],
            ['Steuernummer: 203/166/52809'],
            ['Bankverbindung:', 'DE73 7659 1000 0002 5443 26', 'VR-Bank'],
        ], $columns);
    }

    public function testCustomColumnsKeepFreeTextAndUnknownPlaceholders(): void
    {
        $settings = new DocumentFooterSettings(true, [
            "Muster &\nPartner GbR\n{strasse}",
            '',
            "IBAN: {iban}  BIC: {bic}\n{foo}",
        ]);

        self::assertSame([
            ['Muster &', 'Partner GbR', 'Winkel 16'],
            ['IBAN: DE73 7659 1000 0002 5443 26 BIC:', '{foo}'],
        ], DocumentFooter::columnLines($settings, $this->values()));
    }

    public function testColumnWithoutAnyDataDisappearsIncludingFixedLabels(): void
    {
        $settings = new DocumentFooterSettings(true, ["Kontakt:\nMail: {email}\nWeb: {web}", 'Nur Text']);

        self::assertSame([['Nur Text']], DocumentFooter::columnLines($settings, $this->values()));
    }

    public function testColumnsAreCutToMaxLines(): void
    {
        $settings = new DocumentFooterSettings(true, ["1\n2\n3\n4\n5\n6"]);

        self::assertSame([['1', '2', '3', '4', '5']], DocumentFooter::columnLines($settings, []));
    }

    public function testColumnWidthsAreEqualWhenEverythingFits(): void
    {
        self::assertSame([100.0, 100.0, 100.0], DocumentFooter::columnWidths([50.0, 80.0, 90.0], 300.0));
    }

    public function testWideColumnGetsMoreRoomInsteadOfBeingCut(): void
    {
        $widths = DocumentFooter::columnWidths([150.0, 60.0, 50.0], 300.0);

        self::assertEqualsWithDelta([163.33, 73.33, 63.33], $widths, 0.01);
        self::assertEqualsWithDelta(300.0, array_sum($widths), 0.001);
        self::assertGreaterThanOrEqual(150.0, $widths[0]);
    }

    public function testColumnWidthsAreScaledWhenFooterIsTooWide(): void
    {
        self::assertEqualsWithDelta([200.0, 100.0], DocumentFooter::columnWidths([400.0, 200.0], 300.0), 0.001);
    }

    public function testHandlerRejectsTooManyLinesAndUnknownPlaceholders(): void
    {
        $handler = new UpdateDocumentFooterSettingsHandler($this->repository());

        try {
            $handler->handle(new UpdateDocumentFooterSettings(true, ["1\n2\n3\n4\n5\n6", '{telefonnummer}']));
            self::fail('ValidationException expected');
        } catch (ValidationException $e) {
            self::assertArrayHasKey('column_0', $e->errors());
            self::assertArrayHasKey('column_1', $e->errors());
        }
    }

    public function testHandlerRequiresAColumnInCustomMode(): void
    {
        $this->expectException(ValidationException::class);
        (new UpdateDocumentFooterSettingsHandler($this->repository()))->handle(new UpdateDocumentFooterSettings(true, ['', '  ']));
    }

    public function testHandlerNormalizesAndStoresColumns(): void
    {
        $repository = $this->repository();
        (new UpdateDocumentFooterSettingsHandler($repository))->handle(new UpdateDocumentFooterSettings(true, ["A  \r\n\r\nB", '', 'C', '']));

        self::assertTrue($repository->get()->custom);
        self::assertSame(["A\nB", '', 'C'], $repository->get()->columns);
        self::assertSame(["A\nB", '', 'C', ''], $repository->get()->columnsForForm());
    }

    public function testFormShowsDefaultTemplateWhenNothingIsStored(): void
    {
        self::assertSame(DocumentFooterSettings::DEFAULT_COLUMNS, (new DocumentFooterSettings())->columnsForForm());
    }

    private function repository(): DocumentFooterSettingsRepositoryInterface
    {
        return new class () implements DocumentFooterSettingsRepositoryInterface {
            private DocumentFooterSettings $settings;

            public function __construct()
            {
                $this->settings = new DocumentFooterSettings();
            }

            public function get(): DocumentFooterSettings
            {
                return $this->settings;
            }

            public function save(DocumentFooterSettings $settings): void
            {
                $this->settings = $settings;
            }
        };
    }
}
