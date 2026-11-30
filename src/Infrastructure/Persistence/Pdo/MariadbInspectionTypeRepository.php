<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Pdo;

use App\Domain\Article\ProtectionClass;
use App\Domain\Inspection\ExpiredPolicy;
use App\Domain\Inspection\InspectionField;
use App\Domain\Inspection\InspectionFieldType;
use App\Domain\Inspection\InspectionType;
use App\Domain\Inspection\InspectionTypeRepositoryInterface;
use App\Domain\Rma\RmaKind;
use DateTimeImmutable;
use PDO;

final class MariadbInspectionTypeRepository implements InspectionTypeRepositoryInterface
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function save(InspectionType $type): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO inspection_types
                (id, system_key, name, description, interval_months, due_soon_days, on_fail_block, on_fail_create_rma, on_fail_rma_kind,
                 on_fail_notify, notify_rights_holders, notify_admins, notify_emails, on_expired, is_active, sort_order, created_at, updated_at)
             VALUES
                (:id, :system_key, :name, :description, :interval_months, :due_soon_days, :on_fail_block, :on_fail_create_rma, :on_fail_rma_kind,
                 :on_fail_notify, :notify_rights_holders, :notify_admins, :notify_emails, :on_expired, :is_active, :sort_order, :created_at, :updated_at)
             ON DUPLICATE KEY UPDATE
                name = VALUES(name), description = VALUES(description), interval_months = VALUES(interval_months),
                due_soon_days = VALUES(due_soon_days), on_fail_block = VALUES(on_fail_block), on_fail_create_rma = VALUES(on_fail_create_rma),
                on_fail_rma_kind = VALUES(on_fail_rma_kind), on_fail_notify = VALUES(on_fail_notify),
                notify_rights_holders = VALUES(notify_rights_holders), notify_admins = VALUES(notify_admins),
                notify_emails = VALUES(notify_emails), on_expired = VALUES(on_expired), is_active = VALUES(is_active),
                sort_order = VALUES(sort_order), updated_at = VALUES(updated_at)'
        );
        $stmt->execute([
            'id' => $type->id,
            'system_key' => $type->systemKey,
            'name' => $type->name,
            'description' => $type->description,
            'interval_months' => $type->intervalMonths,
            'due_soon_days' => $type->dueSoonDays,
            'on_fail_block' => (int) $type->onFailBlock,
            'on_fail_create_rma' => (int) $type->onFailCreateRma,
            'on_fail_rma_kind' => $type->onFailRmaKind?->value,
            'on_fail_notify' => (int) $type->onFailNotify,
            'notify_rights_holders' => (int) $type->notifyRightsHolders,
            'notify_admins' => (int) $type->notifyAdmins,
            'notify_emails' => $type->notifyEmails !== [] ? implode("\n", $type->notifyEmails) : null,
            'on_expired' => $type->onExpired->value,
            'is_active' => (int) $type->isActive,
            'sort_order' => $type->sortOrder,
            'created_at' => $type->createdAt->format('Y-m-d H:i:s'),
            'updated_at' => $type->updatedAt->format('Y-m-d H:i:s'),
        ]);

        $this->replaceLinks('inspection_type_regulations', 'regulation_id', $type->id, $type->regulationIds);
        $this->replaceLinks('inspection_type_rights', 'inspection_right_id', $type->id, $type->rightIds);
    }

    /** @param string[] $ids */
    private function replaceLinks(string $table, string $column, string $typeId, array $ids): void
    {
        $this->pdo->prepare("DELETE FROM {$table} WHERE inspection_type_id = :id")->execute(['id' => $typeId]);
        $insert = $this->pdo->prepare("INSERT INTO {$table} (inspection_type_id, {$column}) VALUES (:type, :other)");
        foreach (array_unique($ids) as $id) {
            $insert->execute(['type' => $typeId, 'other' => $id]);
        }
    }

    public function saveField(InspectionField $field): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO inspection_fields
                (id, inspection_type_id, label, field_type, unit, min_value, max_value, expected_bool, protection_classes, class_limits,
                 is_required, sort_order, is_active, legacy_key, created_at, updated_at)
             VALUES
                (:id, :type_id, :label, :field_type, :unit, :min_value, :max_value, :expected_bool, :protection_classes, :class_limits,
                 :is_required, :sort_order, :is_active, :legacy_key, :created_at, :updated_at)
             ON DUPLICATE KEY UPDATE
                label = VALUES(label), field_type = VALUES(field_type), unit = VALUES(unit), min_value = VALUES(min_value),
                max_value = VALUES(max_value), expected_bool = VALUES(expected_bool), protection_classes = VALUES(protection_classes),
                class_limits = VALUES(class_limits), is_required = VALUES(is_required), sort_order = VALUES(sort_order),
                is_active = VALUES(is_active), updated_at = VALUES(updated_at)'
        );
        $stmt->execute([
            'id' => $field->id,
            'type_id' => $field->inspectionTypeId,
            'label' => $field->label,
            'field_type' => $field->fieldType->value,
            'unit' => $field->unit,
            'min_value' => $field->minValue,
            'max_value' => $field->maxValue,
            'expected_bool' => $field->expectedBool === null ? null : (int) $field->expectedBool,
            'protection_classes' => $field->protectionClasses !== []
                ? implode(',', array_map(static fn (ProtectionClass $c) => $c->value, $field->protectionClasses))
                : null,
            'class_limits' => $field->classLimits !== [] ? json_encode($field->classLimits, JSON_THROW_ON_ERROR) : null,
            'is_required' => (int) $field->isRequired,
            'sort_order' => $field->sortOrder,
            'is_active' => (int) $field->isActive,
            'legacy_key' => $field->legacyKey,
            'created_at' => $field->createdAt->format('Y-m-d H:i:s'),
            'updated_at' => $field->updatedAt->format('Y-m-d H:i:s'),
        ]);
    }

    public function deleteField(string $fieldId): void
    {
        $this->pdo->prepare('DELETE FROM inspection_fields WHERE id = :id')->execute(['id' => $fieldId]);
    }

    public function isFieldUsed(string $fieldId): bool
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM inspection_values WHERE field_id = :id LIMIT 1');
        $stmt->execute(['id' => $fieldId]);

        return $stmt->fetchColumn() !== false;
    }

    public function findById(string $id): ?InspectionType
    {
        return $this->load('WHERE t.id = :value', ['value' => $id])[0] ?? null;
    }

    public function findBySystemKey(string $systemKey): ?InspectionType
    {
        return $this->load('WHERE t.system_key = :value', ['value' => $systemKey])[0] ?? null;
    }

    public function findAll(bool $onlyActive = false): array
    {
        return $this->load($onlyActive ? 'WHERE t.is_active = 1' : '', []);
    }

    public function isUsed(string $id): bool
    {
        foreach (['inspections', 'article_inspection_types', 'cable_type_inspection_types'] as $table) {
            $stmt = $this->pdo->prepare("SELECT 1 FROM {$table} WHERE inspection_type_id = :id LIMIT 1");
            $stmt->execute(['id' => $id]);
            if ($stmt->fetchColumn() !== false) {
                return true;
            }
        }

        return false;
    }

    public function delete(string $id): void
    {
        $this->pdo->prepare('DELETE FROM inspection_types WHERE id = :id')->execute(['id' => $id]);
    }

    /**
     * @param array<string, string> $params
     * @return InspectionType[]
     */
    private function load(string $where, array $params): array
    {
        $stmt = $this->pdo->prepare("SELECT t.* FROM inspection_types t {$where} ORDER BY t.sort_order, t.name");
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if ($rows === []) {
            return [];
        }
        $ids = array_column($rows, 'id');
        $placeholders = implode(',', array_fill(0, count($ids), '?'));

        $links = ['regulations' => [], 'rights' => [], 'fields' => []];
        $q = $this->pdo->prepare("SELECT inspection_type_id, regulation_id FROM inspection_type_regulations WHERE inspection_type_id IN ({$placeholders})");
        $q->execute($ids);
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $links['regulations'][$row['inspection_type_id']][] = $row['regulation_id'];
        }
        $q = $this->pdo->prepare("SELECT inspection_type_id, inspection_right_id FROM inspection_type_rights WHERE inspection_type_id IN ({$placeholders})");
        $q->execute($ids);
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $links['rights'][$row['inspection_type_id']][] = $row['inspection_right_id'];
        }
        $q = $this->pdo->prepare("SELECT * FROM inspection_fields WHERE inspection_type_id IN ({$placeholders}) ORDER BY sort_order, created_at");
        $q->execute($ids);
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $links['fields'][$row['inspection_type_id']][] = self::hydrateField($row);
        }

        return array_map(static fn (array $row) => new InspectionType(
            id: $row['id'],
            systemKey: $row['system_key'],
            name: $row['name'],
            description: $row['description'],
            intervalMonths: $row['interval_months'] !== null ? (int) $row['interval_months'] : null,
            dueSoonDays: (int) $row['due_soon_days'],
            onFailBlock: (bool) $row['on_fail_block'],
            onFailCreateRma: (bool) $row['on_fail_create_rma'],
            onFailRmaKind: RmaKind::tryFrom((string) $row['on_fail_rma_kind']),
            onFailNotify: (bool) $row['on_fail_notify'],
            notifyRightsHolders: (bool) $row['notify_rights_holders'],
            notifyAdmins: (bool) $row['notify_admins'],
            notifyEmails: self::lines($row['notify_emails']),
            onExpired: ExpiredPolicy::tryFrom((string) $row['on_expired']) ?? ExpiredPolicy::Warn,
            isActive: (bool) $row['is_active'],
            sortOrder: (int) $row['sort_order'],
            regulationIds: $links['regulations'][$row['id']] ?? [],
            rightIds: $links['rights'][$row['id']] ?? [],
            fields: $links['fields'][$row['id']] ?? [],
            createdAt: new DateTimeImmutable($row['created_at']),
            updatedAt: new DateTimeImmutable($row['updated_at']),
        ), $rows);
    }

    /** @return string[] */
    private static function lines(?string $value): array
    {
        if ($value === null) {
            return [];
        }

        return array_values(array_filter(array_map('trim', preg_split('/[\s,;]+/', $value) ?: []), static fn ($v) => $v !== ''));
    }

    /** @param array<string, mixed> $row */
    private static function hydrateField(array $row): InspectionField
    {
        $classLimits = [];
        if ($row['class_limits'] !== null && $row['class_limits'] !== '') {
            $decoded = json_decode((string) $row['class_limits'], true);
            if (is_array($decoded)) {
                foreach ($decoded as $class => $limits) {
                    if (ProtectionClass::tryFrom((string) $class) === null || !is_array($limits)) {
                        continue;
                    }
                    $classLimits[(string) $class] = [
                        'min' => isset($limits['min']) && $limits['min'] !== '' ? (string) $limits['min'] : null,
                        'max' => isset($limits['max']) && $limits['max'] !== '' ? (string) $limits['max'] : null,
                    ];
                }
            }
        }
        $classes = [];
        foreach (explode(',', (string) $row['protection_classes']) as $value) {
            $class = ProtectionClass::tryFrom(trim($value));
            if ($class !== null) {
                $classes[] = $class;
            }
        }

        return new InspectionField(
            id: $row['id'],
            inspectionTypeId: $row['inspection_type_id'],
            label: $row['label'],
            fieldType: InspectionFieldType::tryFrom((string) $row['field_type']) ?? InspectionFieldType::Text,
            unit: $row['unit'],
            minValue: MariadbInspectionRepository::decimal($row['min_value']),
            maxValue: MariadbInspectionRepository::decimal($row['max_value']),
            expectedBool: $row['expected_bool'] !== null ? (bool) $row['expected_bool'] : null,
            protectionClasses: $classes,
            classLimits: $classLimits,
            isRequired: (bool) $row['is_required'],
            sortOrder: (int) $row['sort_order'],
            isActive: (bool) $row['is_active'],
            legacyKey: $row['legacy_key'],
            createdAt: new DateTimeImmutable($row['created_at']),
            updatedAt: new DateTimeImmutable($row['updated_at']),
        );
    }
}
