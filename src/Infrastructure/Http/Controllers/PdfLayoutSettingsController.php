<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Controllers;

use App\Application\Command\CommandBus;
use App\Application\Query\QueryBus;
use App\Application\Settings\Command\UpdateDocumentFooterSettings;
use App\Application\Settings\Command\UpdatePdfLayoutSettings;
use App\Application\Settings\Query\GetPdfDesignSettings;
use App\Application\Settings\Query\GetPdfLayoutSettings;
use App\Domain\Exception\ValidationException;
use App\Domain\Settings\DocumentFooterSettings;
use App\Domain\Settings\DocumentFooterSettingsRepositoryInterface;
use App\Domain\Settings\PdfDesignSettings;
use App\Domain\Settings\PdfLayout\PdfDocumentType;
use App\Domain\Settings\PdfLayout\PdfLayoutBlueprint;
use App\Infrastructure\Http\CompanyBranding;
use App\Infrastructure\Http\Flash;
use App\Infrastructure\Http\Pagination;
use App\Infrastructure\Pdf\DocumentFooter;
use App\Infrastructure\Http\Request;
use App\Infrastructure\Http\Response;
use App\Infrastructure\Http\View;
use function App\Infrastructure\Http\t;

/**
 * Visueller PDF-Vorlagen-Editor (ein Controller für alle sechs
 * Dokumenttypen, siehe PdfDocumentType) — der Dokumenttyp kommt als
 * Query-Parameter "?typ=rechnung" (Default: Rechnung), statt sechs
 * fast identische Controller/Views anzulegen. Analog zum bestehenden
 * Muster separater *PdfTemplateSettingsController für den reinen
 * Freitext-Teil (siehe InvoicePdfTemplateSettingsController), aber
 * bewusst EIN Controller, weil hier dieselbe Editor-Oberfläche nur mit
 * einem anderen Blueprint (siehe PdfLayoutBlueprint) befüllt wird.
 *
 * The page also holds the configurable document footer
 * (DocumentFooterSettings), which is shared by all document types that
 * print it.
 */
final class PdfLayoutSettingsController
{
    public function __construct(
        private readonly CommandBus $commands,
        private readonly QueryBus $queries,
        private readonly DocumentFooterSettingsRepositoryInterface $footerSettings,
        private readonly DocumentFooter $documentFooter,
    ) {
    }

    public function edit(Request $request): void
    {
        $this->render($this->documentTypeFromRequest($request));
    }

    /**
     * @param array<string, string> $errors
     * @param array{custom: bool, columns: list<string>}|null $footerOld submitted footer form after a validation error
     * @param array<string, string> $footerErrors
     */
    private function render(PdfDocumentType $documentType, array $errors = [], ?array $footerOld = null, array $footerErrors = []): void
    {
        $design = $this->queries->ask(new GetPdfDesignSettings());
        assert($design instanceof PdfDesignSettings);
        $footer = $this->footerSettings->get();

        $values = $this->documentFooter->placeholderValues();
        $join = static fn (array $parts, string $glue) => implode($glue, array_filter(array_map(static fn ($v) => trim((string) $v), $parts), static fn (string $v) => $v !== ''));

        echo View::page('settings/pdf-layout-editor', [
            'documentType' => $documentType,
            'marginMm' => PdfLayoutBlueprint::marginMmFor($documentType),
            // Content for the WYSIWYG preview of the blocks.
            'sample' => [
                'logoUrl' => CompanyBranding::logoUrl(),
                'logoLeft' => $design->logoPosition === PdfDesignSettings::LOGO_POSITION_LEFT,
                'accent' => sprintf('#%02x%02x%02x', $design->accentColorR, $design->accentColorG, $design->accentColorB),
                'returnLine' => $join([$values['firmenname'] ?? null, $values['strasse'] ?? null, $join([$values['plz'] ?? null, $values['ort'] ?? null], ' ')], ', '),
                'taxLine' => $join([
                    ($values['steuernummer'] ?? '') !== '' && $values['steuernummer'] !== null ? 'Steuernummer: ' . $values['steuernummer'] : null,
                    ($values['ust_id'] ?? '') !== '' && $values['ust_id'] !== null ? 'USt-IdNr.: ' . $values['ust_id'] : null,
                ], '   '),
            ],
            'elements' => PdfLayoutBlueprint::elementsFor($documentType, $design->logoPosition === PdfDesignSettings::LOGO_POSITION_LEFT),
            'settings' => $this->queries->ask(new GetPdfLayoutSettings($documentType)),
            'errors' => $errors,
            'footerCustom' => $footerOld['custom'] ?? $footer->custom,
            'footerColumns' => $footerOld['columns'] ?? $footer->columnsForForm(),
            'footerErrors' => $footerErrors,
            'footerValues' => $this->documentFooter->placeholderValues(),
        ], activeNav: 'settings-pdf-layout', title: t('settings.pdf_layout.title'));
    }

    public function updateFooter(Request $request): void
    {
        $documentType = $this->documentTypeFromRequest($request);
        $custom = $request->input('footer_mode') === 'custom';
        $columns = [];
        for ($i = 0; $i < DocumentFooterSettings::MAX_COLUMNS; $i++) {
            $columns[] = $request->input('footer_column_' . $i) ?? '';
        }

        try {
            $this->commands->dispatch(new UpdateDocumentFooterSettings($custom, $columns));
            Flash::success(t('settings.pdf_layout.footer.saved'));
            Response::redirect('/einstellungen/pdf-layout?typ=' . $documentType->value . '#fusszeile');
        } catch (ValidationException $e) {
            $this->render($documentType, footerOld: ['custom' => $custom, 'columns' => $columns], footerErrors: $e->errors());
        }
    }

    public function update(Request $request): void
    {
        $documentType = $this->documentTypeFromRequest($request);
        $positions = $request->post['positions'] ?? [];

        try {
            $this->commands->dispatch(new UpdatePdfLayoutSettings(
                documentType: $documentType,
                positions: is_array($positions) ? $positions : [],
            ));

            if (Pagination::isAjax($request)) {
                Response::json(['success' => true]);

                return;
            }

            Response::redirect('/einstellungen/pdf-layout?typ=' . $documentType->value);
        } catch (ValidationException $e) {
            if (Pagination::isAjax($request)) {
                Response::json(['errors' => $e->errors()], 422);

                return;
            }

            $this->render($documentType, $e->errors());
        }
    }

    private function documentTypeFromRequest(Request $request): PdfDocumentType
    {
        $raw = $request->query('typ') ?? $request->input('typ');

        return $raw !== null ? (PdfDocumentType::tryFrom($raw) ?? PdfDocumentType::Invoice) : PdfDocumentType::Invoice;
    }
}
