<?php

declare(strict_types=1);

namespace Tests\Unit\Application\Settings;

use App\Application\Settings\Command\CopyPdfLayout;
use App\Application\Settings\Command\CopyPdfLayoutHandler;
use App\Application\Settings\Command\UpdatePdfLayoutSettings;
use App\Application\Settings\Command\UpdatePdfLayoutSettingsHandler;
use App\Domain\Exception\ValidationException;
use App\Domain\Settings\PdfLayout\InfoBlockSettings;
use App\Domain\Settings\PdfLayout\PdfDocumentType;
use App\Domain\Settings\PdfLayout\PdfLayoutElementPosition;
use Codeception\Test\Unit;
use Tests\Support\Fixtures\InMemoryPdfLayoutSettingsRepository;

final class PdfLayoutCommandsTest extends Unit
{
    public function testSavesInfoBlockAndHiddenBlocks(): void
    {
        $repository = new InMemoryPdfLayoutSettingsRepository();
        (new UpdatePdfLayoutSettingsHandler($repository))->handle(new UpdatePdfLayoutSettings(
            PdfDocumentType::Invoice,
            ['page_number' => ['hidden' => '1'], 'title' => ['x' => '20', 'y' => '100', 'fontSize' => '20']],
            ['custom' => '1', 'lines' => "Nr.: {nummer}\n\n  Fällig: {faellig_am}  ", 'style' => 'table', 'heading' => ' Rechnungsdaten ', 'numberInTitle' => '1'],
        ));

        $layout = $repository->getForDocumentType(PdfDocumentType::Invoice);
        self::assertTrue($layout->isHidden('page_number'));
        self::assertNull($layout->get('page_number'));
        self::assertSame(20.0, $layout->get('title')?->fontSize);
        self::assertSame(['Nr.: {nummer}', 'Fällig: {faellig_am}'], $layout->infoBlock->lines);
        self::assertTrue($layout->infoBlock->isTable());
        self::assertSame('Rechnungsdaten', $layout->infoBlock->heading);
        self::assertTrue($layout->infoBlock->numberInTitle);
    }

    public function testRejectsUnknownPlaceholders(): void
    {
        $repository = new InMemoryPdfLayoutSettingsRepository();
        try {
            (new UpdatePdfLayoutSettingsHandler($repository))->handle(new UpdatePdfLayoutSettings(
                PdfDocumentType::Offer,
                [],
                ['custom' => '1', 'lines' => 'Fällig: {faellig_am}'], // invoice only
            ));
            self::fail('ValidationException expected');
        } catch (ValidationException $e) {
            self::assertStringContainsString('{faellig_am}', $e->errors()['info_lines_text']);
        }
        self::assertSame([], $repository->infoBlocks);
    }

    public function testContinuationPageIsSavedSeparately(): void
    {
        $repository = new InMemoryPdfLayoutSettingsRepository();
        $handler = new UpdatePdfLayoutSettingsHandler($repository);
        $handler->handle(new UpdatePdfLayoutSettings(PdfDocumentType::Invoice, ['title' => ['x' => '30', 'y' => '100']]));
        $handler->handle(new UpdatePdfLayoutSettings(PdfDocumentType::Invoice, ['logo' => ['hidden' => '0'], 'title' => ['x' => '14.1', 'y' => '20']], continuation: true));

        $layout = $repository->getForDocumentType(PdfDocumentType::Invoice);
        self::assertSame(30.0, $layout->get('title')?->xMm, 'first page untouched');
        self::assertSame(20.0, $layout->continuation()->get('title')?->yMm);
        self::assertFalse($layout->continuation()->isHidden('logo', true));
        self::assertTrue((new \App\Domain\Settings\PdfLayout\PdfLayoutSettings())->continuation()->isHidden('logo', true));
    }

    public function testCopiesDesignButKeepsContentPerDocument(): void
    {
        $repository = new InMemoryPdfLayoutSettingsRepository();
        $repository->positions['rechnung'] = ['info_lines' => new PdfLayoutElementPosition(145.0, 40.0, 50.0), 'closing_text' => new PdfLayoutElementPosition(14.0, 200.0)];
        $repository->hidden['rechnung'] = ['page_number' => true];
        $repository->infoBlocks['rechnung'] = new InfoBlockSettings(['Nr.: {nummer}'], InfoBlockSettings::STYLE_TABLE, 'Rechnungsdaten', true);
        $repository->positions['auftragsbestaetigung'] = ['title' => new PdfLayoutElementPosition(20.0, 120.0)];
        $repository->infoBlocks['auftragsbestaetigung'] = new InfoBlockSettings(['Datum: {datum}'], InfoBlockSettings::STYLE_LINES, 'Auftrag');

        (new CopyPdfLayoutHandler($repository))->handle(new CopyPdfLayout(PdfDocumentType::Invoice, [PdfDocumentType::OrderConfirmation, PdfDocumentType::PriceList]));

        $target = $repository->getForDocumentType(PdfDocumentType::OrderConfirmation);
        self::assertSame(145.0, $target->get('info_lines')?->xMm);
        self::assertNull($target->get('title'), 'automatic in the source');
        self::assertNull($target->get('closing_text'), 'the order confirmation has no closing text block');
        self::assertTrue($target->isHidden('page_number'));
        self::assertTrue($target->infoBlock->isTable());
        self::assertTrue($target->infoBlock->numberInTitle);
        self::assertSame(['Datum: {datum}'], $target->infoBlock->lines);
        self::assertSame('Auftrag', $target->infoBlock->heading);
        self::assertArrayNotHasKey('preisliste', $repository->infoBlocks);
    }
}
