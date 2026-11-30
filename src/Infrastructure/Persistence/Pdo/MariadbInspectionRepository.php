<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Pdo;

use App\Domain\Inspection\Inspection;
use App\Domain\Inspection\InspectionAttachment;
use App\Domain\Inspection\InspectionFieldType;
use App\Domain\Inspection\InspectionRepositoryInterface;
use App\Domain\Inspection\InspectionValue;
use DateTimeImmutable;
use PDO;

final class MariadbInspectionRepository implements InspectionRepositoryInterface
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** Normalizes a DECIMAL column value ("1.0000" → "1"), null stays null. */
    public static function decimal(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        $string = (string) $value;
        if (str_contains($string, '.')) {
            $string = rtrim(rtrim($string, '0'), '.');
        }

        return $string === '' || $string === '-' ? '0' : $string;
    }

    public function save(Inspection $inspection): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO inspections
                (id, inventory_number_id, inspection_type_id, inspected_at, interval_months, passed, override_reason,
                 inspector_user_id, inspector_name, provider_id, notes, created_by_user_id, created_at, updated_at)
             VALUES
                (:id, :inventory_number_id, :type_id, :inspected_at, :interval_months, :passed, :override_reason,
                 :inspector_user_id, :inspector_name, :provider_id, :notes, :created_by, :created_at, :updated_at)
             ON DUPLICATE KEY UPDATE
                inspected_at = VALUES(inspected_at), interval_months = VALUES(interval_months), passed = VALUES(passed),
                override_reason = VALUES(override_reason), inspector_user_id = VALUES(inspector_user_id),
                inspector_name = VALUES(inspector_name), provider_id = VALUES(provider_id), notes = VALUES(notes),
                updated_at = VALUES(updated_at)'
        );
        $stmt->execute([
            'id' => $inspection->id,
            'inventory_number_id' => $inspection->inventoryNumberId,
            'type_id' => $inspection->inspectionTypeId,
            'inspected_at' => $inspection->inspectedAt->format('Y-m-d'),
            'interval_months' => $inspection->intervalMonths,
            'passed' => (int) $inspection->passed,
            'override_reason' => $inspection->overrideReason,
            'inspector_user_id' => $inspection->inspectorUserId,
            'inspector_name' => $inspection->inspectorName,
            'provider_id' => $inspection->providerId,
            'notes' => $inspection->notes,
            'created_by' => $inspection->createdByUserId,
            'created_at' => $inspection->createdAt->format('Y-m-d H:i:s'),
            'updated_at' => $inspection->updatedAt->format('Y-m-d H:i:s'),
        ]);

        $this->pdo->prepare('DELETE FROM inspection_values WHERE inspection_id = :id')->execute(['id' => $inspection->id]);
        $insert = $this->pdo->prepare(
            'INSERT INTO inspection_values (id, inspection_id, field_id, label, field_type, unit, min_value, max_value, expected_bool, value, sort_order)
             VALUES (:id, :inspection_id, :field_id, :label, :field_type, :unit, :min_value, :max_value, :expected_bool, :value, :sort_order)'
        );
        foreach ($inspection->values as $value) {
            $insert->execute([
                'id' => $value->id,
                'inspection_id' => $inspection->id,
                'field_id' => $value->fieldId,
                'label' => $value->label,
                'field_type' => $value->fieldType->value,
                'unit' => $value->unit,
                'min_value' => $value->minValue,
                'max_value' => $value->maxValue,
                'expected_bool' => $value->expectedBool === null ? null : (int) $value->expectedBool,
                'value' => $value->value,
                'sort_order' => $value->sortOrder,
            ]);
        }
    }

    public function findById(string $id): ?Inspection
    {
        $stmt = $this->pdo->prepare('SELECT * FROM inspections WHERE id = :id');
        $stmt->execute(['id' => $id]);

        return $this->hydrateAll($stmt->fetchAll(PDO::FETCH_ASSOC))[0] ?? null;
    }

    public function findByInventoryNumber(string $inventoryNumberId, ?string $inspectionTypeId = null): array
    {
        $sql = 'SELECT * FROM inspections WHERE inventory_number_id = :id';
        $params = ['id' => $inventoryNumberId];
        if ($inspectionTypeId !== null) {
            $sql .= ' AND inspection_type_id = :type';
            $params['type'] = $inspectionTypeId;
        }
        $stmt = $this->pdo->prepare($sql . ' ORDER BY inspected_at DESC, created_at DESC');
        $stmt->execute($params);

        return $this->hydrateAll($stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    public function latestByUnits(array $inventoryNumberIds): array
    {
        $sql = 'SELECT * FROM inspections';
        $params = [];
        if ($inventoryNumberIds !== []) {
            $sql .= ' WHERE inventory_number_id IN (' . implode(',', array_fill(0, count($inventoryNumberIds), '?')) . ')';
            $params = array_values($inventoryNumberIds);
        }
        // Older rows first: later rows overwrite earlier ones per unit and type.
        $stmt = $this->pdo->prepare($sql . ' ORDER BY inspected_at, created_at');
        $stmt->execute($params);
        $latestRows = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $latestRows[$row['inventory_number_id'] . '|' . $row['inspection_type_id']] = $row;
        }
        $result = [];
        foreach ($this->hydrateAll(array_values($latestRows)) as $inspection) {
            $result[$inspection->inventoryNumberId][$inspection->inspectionTypeId] = $inspection;
        }

        return $result;
    }

    public function findRecent(int $limit, ?string $inspectionTypeId = null, ?string $search = null): array
    {
        $where = [];
        $params = [];
        if ($inspectionTypeId !== null) {
            $where[] = 'i.inspection_type_id = :type';
            $params['type'] = $inspectionTypeId;
        }
        if ($search !== null && trim($search) !== '') {
            $where[] = '(n.number LIKE :s1 OR a.name LIKE :s2 OR m.name LIKE :s3)';
            $like = '%' . trim($search) . '%';
            $params += ['s1' => $like, 's2' => $like, 's3' => $like];
        }
        $stmt = $this->pdo->prepare(
            'SELECT i.*, n.number AS unit_number, a.name AS article_name, m.name AS manufacturer_name, m.is_generic AS manufacturer_generic
             FROM inspections i
             JOIN inventory_numbers n ON n.id = i.inventory_number_id
             JOIN articles a ON a.id = n.article_id
             LEFT JOIN manufacturers m ON m.id = a.manufacturer_id'
            . ($where !== [] ? ' WHERE ' . implode(' AND ', $where) : '')
            . ' ORDER BY i.inspected_at DESC, i.created_at DESC LIMIT ' . max(1, $limit)
        );
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $inspections = $this->hydrateAll($rows);
        $result = [];
        foreach ($rows as $index => $row) {
            $result[] = [
                'inspection' => $inspections[$index],
                'inventoryNumber' => (string) $row['unit_number'],
                'articleLabel' => self::articleLabel($row['article_name'], $row['manufacturer_name'], (bool) $row['manufacturer_generic']),
            ];
        }

        return $result;
    }

    public static function articleLabel(?string $articleName, ?string $manufacturerName, bool $manufacturerGeneric): string
    {
        $articleName ??= '–';

        return $manufacturerName !== null && $manufacturerName !== '' && !$manufacturerGeneric
            ? trim($manufacturerName . ' ' . $articleName)
            : $articleName;
    }

    public function delete(string $id): void
    {
        $this->pdo->prepare('DELETE FROM inspections WHERE id = :id')->execute(['id' => $id]);
    }

    public function addAttachment(InspectionAttachment $attachment): void
    {
        $this->pdo->prepare(
            'INSERT INTO inspection_attachments (id, inspection_id, original_filename, stored_filename, mime_type, size_bytes, uploaded_at)
             VALUES (:id, :inspection_id, :original, :stored, :mime, :size, :uploaded_at)'
        )->execute([
            'id' => $attachment->id,
            'inspection_id' => $attachment->inspectionId,
            'original' => $attachment->originalFilename,
            'stored' => $attachment->storedFilename,
            'mime' => $attachment->mimeType,
            'size' => $attachment->sizeBytes,
            'uploaded_at' => $attachment->uploadedAt->format('Y-m-d H:i:s'),
        ]);
    }

    public function findAttachments(string $inspectionId): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM inspection_attachments WHERE inspection_id = :id ORDER BY uploaded_at');
        $stmt->execute(['id' => $inspectionId]);

        return array_map(self::hydrateAttachment(...), $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    public function findAttachment(string $id): ?InspectionAttachment
    {
        $stmt = $this->pdo->prepare('SELECT * FROM inspection_attachments WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row !== false ? self::hydrateAttachment($row) : null;
    }

    public function deleteAttachment(string $id): void
    {
        $this->pdo->prepare('DELETE FROM inspection_attachments WHERE id = :id')->execute(['id' => $id]);
    }

    /** @param array<string, mixed> $row */
    private static function hydrateAttachment(array $row): InspectionAttachment
    {
        return new InspectionAttachment(
            id: $row['id'],
            inspectionId: $row['inspection_id'],
            originalFilename: $row['original_filename'],
            storedFilename: $row['stored_filename'],
            mimeType: $row['mime_type'],
            sizeBytes: (int) $row['size_bytes'],
            uploadedAt: new DateTimeImmutable($row['uploaded_at']),
        );
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @return list<Inspection>
     */
    private function hydrateAll(array $rows): array
    {
        if ($rows === []) {
            return [];
        }
        $ids = array_values(array_unique(array_column($rows, 'id')));
        $values = [];
        foreach (array_chunk($ids, 500) as $chunk) {
            $stmt = $this->pdo->prepare('SELECT * FROM inspection_values WHERE inspection_id IN (' . implode(',', array_fill(0, count($chunk), '?')) . ') ORDER BY sort_order');
            $stmt->execute($chunk);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $values[$row['inspection_id']][] = new InspectionValue(
                    id: $row['id'],
                    fieldId: $row['field_id'],
                    label: $row['label'],
                    fieldType: InspectionFieldType::tryFrom((string) $row['field_type']) ?? InspectionFieldType::Text,
                    unit: $row['unit'],
                    minValue: self::decimal($row['min_value']),
                    maxValue: self::decimal($row['max_value']),
                    expectedBool: $row['expected_bool'] !== null ? (bool) $row['expected_bool'] : null,
                    value: $row['field_type'] === 'number' ? self::decimal($row['value']) : $row['value'],
                    sortOrder: (int) $row['sort_order'],
                );
            }
        }

        return array_map(static fn (array $row) => new Inspection(
            id: $row['id'],
            inventoryNumberId: $row['inventory_number_id'],
            inspectionTypeId: $row['inspection_type_id'],
            inspectedAt: new DateTimeImmutable($row['inspected_at']),
            intervalMonths: $row['interval_months'] !== null ? (int) $row['interval_months'] : null,
            passed: (bool) $row['passed'],
            overrideReason: $row['override_reason'],
            inspectorUserId: $row['inspector_user_id'],
            inspectorName: $row['inspector_name'],
            providerId: $row['provider_id'],
            notes: $row['notes'],
            createdByUserId: $row['created_by_user_id'],
            values: $values[$row['id']] ?? [],
            createdAt: new DateTimeImmutable($row['created_at']),
            updatedAt: new DateTimeImmutable($row['updated_at']),
        ), $rows);
    }
}
