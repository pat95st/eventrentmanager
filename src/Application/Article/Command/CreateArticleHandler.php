<?php

declare(strict_types=1);

namespace App\Application\Article\Command;

use App\Application\Command\CommandHandlerInterface;
use App\Application\Command\CommandInterface;
use App\Domain\Article\Article;
use App\Domain\Article\ArticleBundleComponentRepositoryInterface;
use App\Domain\Article\ArticleRepositoryInterface;
use App\Domain\Rental\RentalBundleRepositoryInterface;
use App\Domain\Article\ProtectionClass;
use App\Domain\Category\CategoryRepositoryInterface;
use App\Domain\Exception\ValidationException;
use App\Domain\Manufacturer\ManufacturerRepositoryInterface;
use App\Application\Article\BundleWeightCalculator;
use App\Domain\InventoryNumber\InventoryNumberRepositoryInterface;
use App\Shared\Money;
use App\Shared\Prefix;
use App\Shared\Uuid;
use DateTimeImmutable;

final class CreateArticleHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly ArticleRepositoryInterface $articles,
        private readonly ManufacturerRepositoryInterface $manufacturers,
        private readonly CategoryRepositoryInterface $categories,
        private readonly ?ArticleBundleComponentRepositoryInterface $bundleComponents = null,
        private readonly ?RentalBundleRepositoryInterface $rentalBundles = null,
        private readonly ?InventoryNumberRepositoryInterface $inventoryNumbers = null,
        // Stromverteiler (Migration 117)
        private readonly ?\App\Domain\PowerDistributor\PowerDistributorRepositoryInterface $powerDistributors = null,
        private readonly ?\App\Domain\Cable\CableRepositoryInterface $cables = null,
        // Digitale Stageboxen (Migration 152)
        private readonly ?\App\Domain\DigitalStagebox\DigitalStageboxRepositoryInterface $digitalStageboxes = null,
        // Mixing consoles (migration 154)
        private readonly ?\App\Domain\MixingConsole\MixingConsoleRepositoryInterface $mixingConsoles = null,
        // Inspection types (migration 190)
        private readonly ?\App\Application\Inspection\ArticleInspectionAssignment $inspectionAssignment = null,
    ) {
    }

    public function handle(CommandInterface $command): string
    {
        assert($command instanceof CreateArticle);

        // Leitungen: feste Regeln (generischer Hersteller, immer Zubehör, Elektroprüfung nach Leitungstyp, …).
        $cableRulesCategoryId = $this->cables !== null ? $this->categories->findCableCategoryId() : null;
        $isCableArticle = !$command->isBundle && $cableRulesCategoryId !== null && $command->categoryId === $cableRulesCategoryId;
        if ($isCableArticle) {
            $command = (new \App\Application\Cable\CableArticleRules($this->manufacturers, $this->cables))->apply($command);
        }

        $errors = $this->validate($command);
        $documentShortText = $command->documentShortText !== null ? trim(preg_replace('/\s+/u', ' ', $command->documentShortText) ?? '') : '';
        if (mb_strlen($documentShortText) > 500) {
            $errors['documentShortText'] = 'Der Kurztext darf höchstens 500 Zeichen lang sein.';
        }

        [$bundleErrors, $components] = ValidatesBundleInput::validate(
            $command->isBundle, $command->isBillable, $command->dailyRentalPrice, $command->bundleComponents,
            null, false, $this->articles, $this->bundleComponents, $this->rentalBundles,
        );
        $errors = array_merge($errors, $bundleErrors);

        // Stromverteiler (Migration 117): Angaben werden mitgeprüft; die
        // Elektroprüfung ist dann immer erforderlich (Standard Schutzklasse I).
        $articleId = Uuid::v4();
        $distributor = null;
        $forceElectrical = false;
        // Stromverteiler = Artikel der Kategorie "Stromverteiler" (Migration 118).
        $powerDistributorCategoryId = $this->powerDistributors !== null ? $this->categories->findPowerDistributorCategoryId() : null;
        if (!$command->isBundle && $powerDistributorCategoryId !== null && $command->categoryId === $powerDistributorCategoryId) {
            [$distributorErrors, $distributor] = (new \App\Application\PowerDistributor\PowerDistributorBuilder())->build(
                $articleId,
                $command->powerDistributor ?? new \App\Application\PowerDistributor\PowerDistributorInput(null, null, [], []),
                null,
            );
            $errors = array_merge($errors, $distributorErrors);
            $forceElectrical = true;
        }

        // Leitungen (Migration 125): Artikel der Kategorie "Leitungen" bestehen aus
        // Leitungstyp, Länge und zwei passenden Steckverbindern. Ohne Namen wird
        // er daraus gebildet.
        $cable = null;
        $cableType = null;
        $cableCategoryId = $this->cables !== null ? $this->categories->findCableCategoryId() : null;
        $isCable = !$command->isBundle && $cableCategoryId !== null && $command->categoryId === $cableCategoryId;
        if ($isCable && ($command->cable !== null || true)) {
            [$cableErrors, $cable, $cableType] = (new \App\Application\Cable\CableBuilder($this->cables))->build($articleId, $command->cable ?? new \App\Application\Cable\CableInput(null, null, null, null));
            $errors = array_merge($errors, $cableErrors);
            unset($errors['name']);
        }
        $articleName = trim($command->name);
        if ($articleName === '' && $cable !== null && $cableType !== null) {
            $articleName = \App\Application\Cable\CableBuilder::suggestName($cableType, $cable, $this->cables->findConnectorById($cable->connectorAId), $this->cables->findConnectorById($cable->connectorBId));
        }

        // Digitale Stagebox (Migration 152): Artikel der Kategorie "Digitale Stagebox"
        // haben ein digitales Protokoll sowie Ein- und Ausgänge.
        $stagebox = null;
        $stageboxCategoryId = $this->digitalStageboxes !== null ? $this->categories->findDigitalStageboxCategoryId() : null;
        if (!$command->isBundle && $stageboxCategoryId !== null && $command->categoryId === $stageboxCategoryId) {
            [$stageboxErrors, $stagebox] = (new \App\Application\DigitalStagebox\DigitalStageboxBuilder($this->digitalStageboxes))->build(
                $articleId,
                $command->digitalStagebox ?? new \App\Application\DigitalStagebox\DigitalStageboxInput(null, null, null, null, null),
            );
            $errors = array_merge($errors, $stageboxErrors);
        }

        // Mixing console (migration 154): articles of category "Tonmischpult" are analog or digital consoles.
        $console = null;
        $consoleCategoryId = $this->mixingConsoles !== null && $this->digitalStageboxes !== null ? $this->categories->findMixingConsoleCategoryId() : null;
        if (!$command->isBundle && $consoleCategoryId !== null && $command->categoryId === $consoleCategoryId) {
            [$consoleErrors, $console] = (new \App\Application\MixingConsole\MixingConsoleBuilder($this->mixingConsoles, $this->digitalStageboxes))->build(
                $articleId,
                $command->mixingConsole ?? new \App\Application\MixingConsole\MixingConsoleInput(null),
                $command->manufacturerId,
            );
            $errors = array_merge($errors, $consoleErrors);
        }

        $inspection = $this->inspectionAssignment?->resolve($command->inspectionTypeIds, $command->inspectionIntervals, $forceElectrical, $command->isBundle, null)
            ?? ['assignments' => [], 'errors' => [], 'needsProtectionClass' => false];
        $errors = array_merge($errors, $inspection['errors']);
        $protectionClass = $inspection['assignments'] !== [] || $forceElectrical ? self::normalizeProtectionClass($command->protectionClass) : null;
        if ($forceElectrical) {
            $protectionClass ??= ProtectionClass::I;
        } elseif ($inspection['needsProtectionClass'] && $protectionClass === null && !$isCableArticle) {
            $errors['protectionClass'] = 'Bitte eine gültige Schutzklasse auswählen (für die Grenzwerte der zugeordneten Prüfungen nötig).';
        }

        if ($isCableArticle) {
            unset($errors['protectionClass']); // Leitungen haben keine Schutzklasse
            if ($command->manufacturerId === '') {
                $errors['manufacturerId'] = 'Für Leitungen wird der Hersteller „Generisch“ benötigt – bitte unter „Hersteller“ prüfen.';
            }
        }

        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        $now = new DateTimeImmutable();
        $article = new Article(
            id: $articleId,
            name: $articleName,
            manufacturerId: $command->manufacturerId,
            prefix: Prefix::normalize($command->prefix),
            categoryId: $command->categoryId,
            description: $command->description !== null && trim($command->description) !== '' ? trim($command->description) : null,
            weightValue: $command->weightValue !== null && $command->weightValue !== '' ? $command->weightValue : null,
            weightUnit: $command->weightUnit,
            dimensions: $command->dimensions !== null && trim($command->dimensions) !== '' ? trim($command->dimensions) : null,
            is19Inch: $command->is19Inch,
            rackWidth: $command->is19Inch ? (\App\Domain\Rack\RackWidth::tryFrom((string) $command->rackWidth) ?? \App\Domain\Rack\RackWidth::Full) : \App\Domain\Rack\RackWidth::Full,
            heightUnits: $command->is19Inch ? self::normalizeHeightUnits($command->heightUnits) : null,
            installDepthCm: $command->is19Inch ? self::normalizeInstallDepth($command->installDepthCm) : null,
            purchasePrice: Money::normalize($command->purchasePrice) ?: null,
            protectionClass: $protectionClass,
            hasFirmware: $command->hasFirmware,
            isBillable: $command->isBillable,
            isActive: true,
            dailyRentalPrice: $command->isBillable ? (Money::normalize($command->dailyRentalPrice) ?: null) : null,
            createdAt: $now,
            updatedAt: $now,
            // Ein Bundle ist immer selbst wählbar; "nicht einzeln vermietbar"
            // betrifft nur normale Artikel.
            isRentableIndividually: $command->isBundle || $command->isRentableIndividually,
            isBundle: $command->isBundle,
            documentShortText: $documentShortText !== '' ? $documentShortText : null,
        );

        if ($command->isBundle) {
            $this->applyBundleRules($article, $components);
        }

        $this->articles->save($article);
        $this->inspectionAssignment?->save($article->id, $command->isBundle ? [] : $inspection['assignments']);
        if ($command->isBundle && $this->bundleComponents !== null) {
            $this->bundleComponents->replaceForBundle($article->id, $components);
        }
        if ($distributor !== null && $this->powerDistributors !== null) {
            $this->powerDistributors->save($distributor);
        }
        if ($cable !== null && $this->cables !== null) {
            $this->cables->saveArticleCable($cable);
        }
        if ($stagebox !== null && $this->digitalStageboxes !== null) {
            $this->digitalStageboxes->saveArticleStagebox($stagebox);
        }
        if ($console !== null && $this->mixingConsoles !== null) {
            $this->mixingConsoles->save($console);
        }

        return $article->id;
    }

    /** @return array<string, string> */
    private function validate(CreateArticle $command): array
    {
        $errors = [];

        if (trim($command->name) === '') {
            $errors['name'] = 'Bitte einen Produktnamen angeben.';
        }

        // Bundles haben keinen Hersteller und kein Präfix (keine
        // Inventarnummern), siehe Migration 111.
        if (!$command->isBundle && ($command->manufacturerId === '' || $this->manufacturers->findById($command->manufacturerId) === null)) {
            $errors['manufacturerId'] = 'Bitte einen gültigen Hersteller auswählen.';
        }

        $prefix = Prefix::normalize($command->prefix);
        if ($command->isBundle) {
            // keine Prüfung
        } elseif ($prefix === '') {
            $errors['prefix'] = 'Bitte ein Präfix angeben.';
        } elseif (!Prefix::isValid($prefix)) {
            $errors['prefix'] = 'Das Präfix darf nur aus Großbuchstaben und Ziffern bestehen (max. 10 Zeichen).';
        } elseif (
            $command->manufacturerId !== ''
            && $this->articles->existsByPrefix($command->manufacturerId, $prefix)
        ) {
            $errors['prefix'] = 'Dieses Präfix wird bei diesem Hersteller bereits von einem anderen Artikel verwendet.';
        }

        if ($command->categoryId !== null && $this->categories->findById($command->categoryId) === null) {
            $errors['categoryId'] = 'Die gewählte Kategorie existiert nicht.';
        }

        if (Money::normalize($command->purchasePrice) === false) {
            $errors['purchasePrice'] = 'Bitte einen gültigen Einkaufspreis angeben (z. B. 199.99).';
        }

        if ($command->isBillable && Money::normalize($command->dailyRentalPrice) === false) {
            $errors['dailyRentalPrice'] = 'Bitte einen gültigen Preis pro Einsatztag angeben (z. B. 49.90).';
        }

        if ($command->is19Inch && !$command->isBundle) {
            if (self::normalizeHeightUnits($command->heightUnits) === null) {
                $errors['heightUnits'] = 'Bitte eine gültige Anzahl an Höheneinheiten angeben (z. B. 3).';
            }

            if (self::normalizeInstallDepth($command->installDepthCm) === null) {
                $errors['installDepthCm'] = 'Bitte eine gültige Einbautiefe in cm angeben (z. B. 55.5).';
            }
        }

        return $errors;
    }

    private static function normalizeProtectionClass(?string $raw): ?ProtectionClass
    {
        return $raw !== null ? ProtectionClass::tryFrom($raw) : null;
    }

    /**
     * Bundles (Migration 111): kein Hersteller, kein Präfix, keine
     * Elektroprüfung, keine Firmware, keine 19-Zoll-Angaben; Gewicht aus
     * den Bestandteilen berechnet.
     *
     * @param \App\Domain\Article\ArticleBundleComponent[] $components
     */
    private function applyBundleRules(\App\Domain\Article\Article $article, array $components): void
    {
        $article->manufacturerId = null;
        $article->prefix = null;
        $article->protectionClass = null;
        $article->hasFirmware = false;
        $article->is19Inch = false;
        $article->rackWidth = \App\Domain\Rack\RackWidth::Full;
        $article->heightUnits = null;
        $article->installDepthCm = null;
        (new BundleWeightCalculator($this->articles))->apply($article, $components);
    }

    /** Höheneinheiten (HE): positive Ganzzahl, sonst null (= ungültig/leer). */
    private static function normalizeHeightUnits(?string $raw): ?int
    {
        if ($raw === null || trim($raw) === '') {
            return null;
        }

        $value = filter_var(trim($raw), FILTER_VALIDATE_INT);

        return $value !== false && $value > 0 ? $value : null;
    }

    /** Einbautiefe in cm: positive Zahl (dt. Komma erlaubt), auf eine Nachkommastelle normalisiert, sonst null. */
    private static function normalizeInstallDepth(?string $raw): ?string
    {
        if ($raw === null || trim($raw) === '') {
            return null;
        }

        $normalized = str_replace(',', '.', trim($raw));
        $value = filter_var($normalized, FILTER_VALIDATE_FLOAT);

        return $value !== false && $value > 0 ? number_format($value, 1, '.', '') : null;
    }
}
