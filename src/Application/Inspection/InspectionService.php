<?php

declare(strict_types=1);

namespace App\Application\Inspection;

use App\Application\Image\UploadedImageOptimizer;
use App\Domain\Article\ArticleRepositoryInterface;
use App\Domain\Exception\NotFoundException;
use App\Domain\Exception\ValidationException;
use App\Domain\Inspection\Inspection;
use App\Domain\Inspection\InspectionAssignmentRepositoryInterface;
use App\Domain\Inspection\InspectionAttachment;
use App\Domain\Inspection\InspectionEvaluator;
use App\Domain\Inspection\InspectionProviderRepositoryInterface;
use App\Domain\Inspection\InspectionRepositoryInterface;
use App\Domain\Inspection\InspectionType;
use App\Domain\Inspection\InspectionTypeRepositoryInterface;
use App\Domain\InventoryNumber\InventoryNumberRepositoryInterface;
use App\Domain\User\User;
use App\Infrastructure\FileStorage\LocalFileStorage;
use App\Shared\Uuid;
use DateTimeImmutable;
use Throwable;

/** Records, updates and deletes inspections; triggers the failure actions of the type. */
final class InspectionService
{
    private const MAX_INTERVAL_MONTHS = 240;
    private const ALLOWED_MIME_TYPES = ['application/pdf', 'image/jpeg', 'image/png', 'image/webp', 'image/heic'];
    private const MAX_ATTACHMENT_BYTES = 20 * 1024 * 1024;

    public function __construct(
        private readonly InspectionRepositoryInterface $inspections,
        private readonly InspectionTypeRepositoryInterface $types,
        private readonly InspectionAssignmentRepositoryInterface $assignments,
        private readonly InspectionProviderRepositoryInterface $providers,
        private readonly InventoryNumberRepositoryInterface $inventoryNumbers,
        private readonly ArticleRepositoryInterface $articles,
        private readonly InspectionAccess $access,
        private readonly ?InspectionFailureHandler $failureHandler = null,
        private readonly ?LocalFileStorage $fileStorage = null,
        private readonly ?UploadedImageOptimizer $imageOptimizer = null,
    ) {
    }

    /** @throws ValidationException|NotFoundException */
    public function record(RecordInspectionInput $input, ?User $actor): string
    {
        [$type, $inventoryNumber, $article] = $this->context($input->inventoryNumberId, $input->inspectionTypeId);
        if (!$type->isActive) {
            throw new ValidationException(['inspectionTypeId' => 'Dieser Prüfungstyp ist deaktiviert.']);
        }
        // $actor === null: API/MCP/system call, already authorized by the token scope.
        if ($actor !== null && !$this->access->canRecord($actor, $type)) {
            throw new ValidationException(['inspectionTypeId' => sprintf('Für „%s“ fehlt dir das nötige Prüfrecht.', $type->name)]);
        }

        $now = new DateTimeImmutable();
        $inspection = new Inspection(
            id: Uuid::v4(),
            inventoryNumberId: $inventoryNumber->id,
            inspectionTypeId: $type->id,
            inspectedAt: $now,
            intervalMonths: null,
            passed: true,
            overrideReason: null,
            inspectorUserId: null,
            inspectorName: null,
            providerId: null,
            notes: null,
            createdByUserId: $actor?->id,
            values: [],
            createdAt: $now,
            updatedAt: $now,
        );
        $this->apply($inspection, $input, $type, $article, $actor, []);
        $this->inspections->save($inspection);

        if (!$inspection->passed) {
            $this->runFailureActions($type, $inspection);
        }

        return $inspection->id;
    }

    /** @throws ValidationException|NotFoundException */
    public function update(string $inspectionId, RecordInspectionInput $input, ?User $actor): void
    {
        $inspection = $this->inspections->findById($inspectionId) ?? throw new NotFoundException('Prüfung wurde nicht gefunden.');
        if ($actor !== null && !$this->access->canManage($actor)) {
            throw new ValidationException(['inspection' => 'Prüfungen dürfen nur mit dem Recht „Artikelverwaltung“ geändert werden.']);
        }
        [$type, , $article] = $this->context($inspection->inventoryNumberId, $inspection->inspectionTypeId);
        $wasPassed = $inspection->passed;
        // Values of fields that are no longer active stay as recorded.
        $activeFieldIds = array_map(static fn ($f) => $f->id, $type->activeFields());
        $kept = array_values(array_filter($inspection->values, static fn ($v) => $v->fieldId === null || !in_array($v->fieldId, $activeFieldIds, true)));
        $this->apply($inspection, $input, $type, $article, $actor, $kept);
        $inspection->updatedAt = new DateTimeImmutable();
        $this->inspections->save($inspection);

        if ($wasPassed && !$inspection->passed) {
            $this->runFailureActions($type, $inspection);
        }
    }

    public function delete(string $inspectionId, ?User $actor): void
    {
        $inspection = $this->inspections->findById($inspectionId) ?? throw new NotFoundException('Prüfung wurde nicht gefunden.');
        if (!$this->access->canManage($actor)) {
            throw new ValidationException(['inspection' => 'Prüfungen dürfen nur mit dem Recht „Artikelverwaltung“ gelöscht werden.']);
        }
        foreach ($this->inspections->findAttachments($inspection->id) as $attachment) {
            $this->fileStorage?->delete('inspections/' . $inspection->id, $attachment->storedFilename);
        }
        $this->inspections->delete($inspection->id);
    }

    /**
     * @param array{name: string, type: string, tmp_name: string, error: int, size: int} $file
     */
    public function attach(string $inspectionId, array $file): string
    {
        $inspection = $this->inspections->findById($inspectionId) ?? throw new NotFoundException('Prüfung wurde nicht gefunden.');
        if ($this->fileStorage === null) {
            throw new ValidationException(['attachment' => 'Dateiablage ist nicht konfiguriert.']);
        }
        if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
            throw new ValidationException(['attachment' => 'Die Datei konnte nicht hochgeladen werden.']);
        }
        $mime = is_file($file['tmp_name']) && function_exists('mime_content_type') ? (mime_content_type($file['tmp_name']) ?: $file['type']) : $file['type'];
        if (!in_array($mime, self::ALLOWED_MIME_TYPES, true)) {
            throw new ValidationException(['attachment' => 'Nur PDF-, JPEG-, PNG-, WebP- oder HEIC-Dateien sind erlaubt.']);
        }
        if ($file['size'] > self::MAX_ATTACHMENT_BYTES) {
            throw new ValidationException(['attachment' => 'Die Datei darf höchstens 20 MB groß sein.']);
        }
        $id = Uuid::v4();
        $stored = $this->fileStorage->storeUploadedFile($file, 'inspections/' . $inspection->id, $id);
        if ($this->imageOptimizer !== null && str_starts_with($mime, 'image/')) {
            $stored = $this->imageOptimizer->optimizeStored($stored, 'inspections/' . $inspection->id);
        }
        $this->inspections->addAttachment(new InspectionAttachment(
            id: $id,
            inspectionId: $inspection->id,
            originalFilename: $stored['originalFilename'],
            storedFilename: $stored['storedFilename'],
            mimeType: $mime,
            sizeBytes: $stored['sizeBytes'],
            uploadedAt: new DateTimeImmutable(),
        ));

        return $id;
    }

    public function deleteAttachment(string $attachmentId): void
    {
        $attachment = $this->inspections->findAttachment($attachmentId) ?? throw new NotFoundException('Anhang wurde nicht gefunden.');
        $this->fileStorage?->delete('inspections/' . $attachment->inspectionId, $attachment->storedFilename);
        $this->inspections->deleteAttachment($attachment->id);
    }

    public function attachmentPath(string $attachmentId): ?array
    {
        $attachment = $this->inspections->findAttachment($attachmentId);
        if ($attachment === null || $this->fileStorage === null) {
            return null;
        }

        return [
            'attachment' => $attachment,
            'path' => $this->fileStorage->absolutePath('inspections/' . $attachment->inspectionId, $attachment->storedFilename),
        ];
    }

    /** Effective default interval of a type for the article of a unit (article override or type default). */
    public function defaultIntervalFor(string $articleId, InspectionType $type): ?int
    {
        $assignments = $this->assignments->forArticle($articleId);

        return array_key_exists($type->id, $assignments) && $assignments[$type->id] !== null ? $assignments[$type->id] : $type->intervalMonths;
    }

    /** @return array{0: InspectionType, 1: \App\Domain\InventoryNumber\InventoryNumber, 2: \App\Domain\Article\Article} */
    private function context(string $inventoryNumberId, string $typeId): array
    {
        $inventoryNumber = $this->inventoryNumbers->findById($inventoryNumberId) ?? throw new NotFoundException("Inventurnummer \"{$inventoryNumberId}\" wurde nicht gefunden.");
        $article = $this->articles->findById($inventoryNumber->articleId) ?? throw new NotFoundException('Artikel wurde nicht gefunden.');
        $type = $this->types->findById($typeId) ?? throw new NotFoundException('Prüfungstyp wurde nicht gefunden.');

        return [$type, $inventoryNumber, $article];
    }

    /** @param \App\Domain\Inspection\InspectionValue[] $keptValues */
    private function apply(Inspection $inspection, RecordInspectionInput $input, InspectionType $type, \App\Domain\Article\Article $article, ?User $actor, array $keptValues): void
    {
        $errors = [];

        $inspectedAt = new DateTimeImmutable('today');
        $rawDate = trim((string) $input->inspectedAt);
        if ($rawDate !== '') {
            $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $rawDate);
            if ($parsed === false) {
                $errors['inspectedAt'] = 'Bitte ein gültiges Prüfdatum angeben.';
            } elseif ($parsed > new DateTimeImmutable('today')) {
                $errors['inspectedAt'] = 'Das Prüfdatum darf nicht in der Zukunft liegen.';
            } else {
                $inspectedAt = $parsed;
            }
        }

        $interval = $this->defaultIntervalFor($article->id, $type);
        $rawInterval = trim((string) $input->intervalMonths);
        if ($rawInterval !== '') {
            $parsedInterval = filter_var($rawInterval, FILTER_VALIDATE_INT);
            if ($parsedInterval === false || $parsedInterval < 1 || $parsedInterval > self::MAX_INTERVAL_MONTHS) {
                $errors['intervalMonths'] = 'Bitte ein Prüfintervall zwischen 1 und 240 Monaten angeben.';
            } else {
                $interval = $parsedInterval;
            }
        }

        $providerId = trim((string) $input->providerId);
        $provider = null;
        if ($providerId !== '') {
            $provider = $this->providers->findById($providerId);
            if ($provider === null) {
                $errors['providerId'] = 'Der gewählte Prüfdienstleister wurde nicht gefunden.';
            }
        }

        $evaluation = InspectionEvaluator::evaluate($type, $article->protectionClass, $input->values);
        $errors += $evaluation->errors;

        $passed = $input->passed ?? ($evaluation->violations === []);
        $overrideReason = trim((string) $input->overrideReason);
        if ($passed && $evaluation->violations !== [] && $overrideReason === '') {
            $errors['overrideReason'] = 'Grenzwerte wurden verletzt: Um die Prüfung trotzdem als bestanden zu werten, bitte eine Begründung angeben.';
        }

        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        $inspectorName = trim((string) $input->inspectorName);
        if ($provider === null) {
            // Internal inspection: users without "Artikelverwaltung" are always entered themselves.
            $isSelf = $actor !== null && (!$this->access->canManage($actor) || $inspectorName === '' || $inspectorName === $actor->displayName());
            $inspection->inspectorUserId = $isSelf ? $actor->id : null;
            $inspection->inspectorName = $isSelf ? $actor->displayName() : ($inspectorName !== '' ? mb_substr($inspectorName, 0, 255) : null);
            $inspection->providerId = null;
        } else {
            $inspection->inspectorUserId = null;
            $inspection->inspectorName = $inspectorName !== '' ? mb_substr($inspectorName, 0, 255) : null;
            $inspection->providerId = $provider->id;
        }

        $values = array_merge($evaluation->values, $keptValues);
        usort($values, static fn ($a, $b) => $a->sortOrder <=> $b->sortOrder);

        $inspection->inspectedAt = $inspectedAt;
        $inspection->intervalMonths = $interval;
        $inspection->passed = $passed;
        $inspection->overrideReason = $passed && $evaluation->violations !== [] ? $overrideReason : null;
        $notes = trim((string) $input->notes);
        $inspection->notes = $notes !== '' ? $notes : null;
        $inspection->values = $values;
    }

    private function runFailureActions(InspectionType $type, Inspection $inspection): void
    {
        if ($this->failureHandler === null) {
            return;
        }
        try {
            $this->failureHandler->handle($type, $inspection);
        } catch (Throwable $e) {
            error_log('[Materialverleih] Aktionen nach nicht bestandener Prüfung fehlgeschlagen: ' . $e->getMessage());
        }
    }
}
