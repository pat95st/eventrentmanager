<?php

declare(strict_types=1);

namespace App\Application\Inspection;

use App\Domain\Article\ProtectionClass;
use App\Domain\Exception\NotFoundException;
use App\Domain\Exception\ValidationException;
use App\Domain\Inspection\ExpiredPolicy;
use App\Domain\Inspection\InspectionField;
use App\Domain\Inspection\InspectionFieldType;
use App\Domain\Inspection\InspectionProvider;
use App\Domain\Inspection\InspectionProviderRepositoryInterface;
use App\Domain\Inspection\InspectionRegulation;
use App\Domain\Inspection\InspectionRegulationRepositoryInterface;
use App\Domain\Inspection\InspectionRight;
use App\Domain\Inspection\InspectionRightRepositoryInterface;
use App\Domain\Inspection\InspectionSettings;
use App\Domain\Inspection\InspectionSettingsRepositoryInterface;
use App\Domain\Inspection\InspectionType;
use App\Domain\Inspection\InspectionTypeRepositoryInterface;
use App\Domain\Rma\RmaKind;
use App\Shared\Uuid;
use DateTimeImmutable;

/**
 * Settings › Prüfungen: inspection types with their fields, regulations,
 * inspection rights, service providers and the weekly digest. Anything that
 * is already used can only be deactivated, not deleted.
 */
final class InspectionConfigService
{
    public function __construct(
        private readonly InspectionTypeRepositoryInterface $types,
        private readonly InspectionRegulationRepositoryInterface $regulations,
        private readonly InspectionRightRepositoryInterface $rights,
        private readonly InspectionProviderRepositoryInterface $providers,
        private readonly InspectionSettingsRepositoryInterface $settings,
    ) {
    }

    // --- Types -------------------------------------------------------------

    /**
     * @param array<string, mixed> $data name, description, interval_months, due_soon_days, on_fail_block,
     *        on_fail_create_rma, on_fail_rma_kind, on_fail_notify, notify_rights_holders, notify_admins,
     *        notify_emails, on_expired, is_active, sort_order, regulation_ids (string[]), right_ids (string[])
     */
    public function saveType(?string $id, array $data): string
    {
        $existing = $id !== null && $id !== '' ? ($this->types->findById($id) ?? throw new NotFoundException('Prüfungstyp wurde nicht gefunden.')) : null;
        $errors = [];

        $name = self::text($data['name'] ?? null, 150);
        if ($name === null) {
            $errors['name'] = 'Bitte einen Namen angeben.';
        }
        $interval = self::optionalInt($data['interval_months'] ?? null, 1, 240, 'interval_months', 'Das Intervall muss zwischen 1 und 240 Monaten liegen (leer = ohne festes Intervall).', $errors);
        $dueSoon = self::optionalInt($data['due_soon_days'] ?? null, 0, 365, 'due_soon_days', 'Die Vorlaufzeit muss zwischen 0 und 365 Tagen liegen.', $errors) ?? 28;
        $emails = self::emails((string) ($data['notify_emails'] ?? ''), $errors, 'notify_emails');
        $onExpired = ExpiredPolicy::tryFrom((string) ($data['on_expired'] ?? '')) ?? ExpiredPolicy::Warn;
        $createRma = !empty($data['on_fail_create_rma']);
        $rmaKind = RmaKind::tryFrom((string) ($data['on_fail_rma_kind'] ?? '')) ?? RmaKind::Extern;

        $regulationIds = array_values(array_filter((array) ($data['regulation_ids'] ?? []), fn ($rid) => is_string($rid) && $this->regulations->findById($rid) !== null));
        $rightIds = array_values(array_filter((array) ($data['right_ids'] ?? []), fn ($rid) => is_string($rid) && $this->rights->findById($rid) !== null));

        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        $now = new DateTimeImmutable();
        $type = $existing ?? new InspectionType(
            id: Uuid::v4(),
            systemKey: null,
            name: (string) $name,
            description: null,
            intervalMonths: null,
            dueSoonDays: 28,
            onFailBlock: true,
            onFailCreateRma: false,
            onFailRmaKind: null,
            onFailNotify: false,
            notifyRightsHolders: false,
            notifyAdmins: true,
            notifyEmails: [],
            onExpired: ExpiredPolicy::Warn,
            isActive: true,
            sortOrder: 0,
            regulationIds: [],
            rightIds: [],
            fields: [],
            createdAt: $now,
            updatedAt: $now,
        );
        $type->name = (string) $name;
        $type->description = self::text($data['description'] ?? null, 2000);
        $type->intervalMonths = $interval;
        $type->dueSoonDays = $dueSoon;
        $type->onFailBlock = !empty($data['on_fail_block']);
        $type->onFailCreateRma = $createRma;
        $type->onFailRmaKind = $createRma ? $rmaKind : null;
        $type->onFailNotify = !empty($data['on_fail_notify']);
        $type->notifyRightsHolders = !empty($data['notify_rights_holders']);
        $type->notifyAdmins = !empty($data['notify_admins']);
        $type->notifyEmails = $emails;
        $type->onExpired = $onExpired;
        $type->isActive = $existing === null || !empty($data['is_active']);
        $type->sortOrder = (int) ($data['sort_order'] ?? $type->sortOrder);
        $type->regulationIds = $regulationIds;
        $type->rightIds = $rightIds;
        $type->updatedAt = $now;
        $this->types->save($type);

        return $type->id;
    }

    /** Deletes an unused type; a used one is deactivated instead. @return bool true = deleted */
    public function deleteType(string $id): bool
    {
        $type = $this->types->findById($id) ?? throw new NotFoundException('Prüfungstyp wurde nicht gefunden.');
        if ($type->systemKey !== null || $this->types->isUsed($id)) {
            $type->isActive = false;
            $type->updatedAt = new DateTimeImmutable();
            $this->types->save($type);

            return false;
        }
        $this->types->delete($id);

        return true;
    }

    /**
     * @param array<string, mixed> $data label, field_type, unit, min_value, max_value, expected_bool ('', '1', '0'),
     *        protection_classes (string[]), class_min (array<class, string>), class_max (array<class, string>),
     *        is_required, is_active, sort_order
     */
    public function saveField(string $typeId, ?string $fieldId, array $data): string
    {
        $type = $this->types->findById($typeId) ?? throw new NotFoundException('Prüfungstyp wurde nicht gefunden.');
        $existing = null;
        if ($fieldId !== null && $fieldId !== '') {
            foreach ($type->fields as $field) {
                if ($field->id === $fieldId) {
                    $existing = $field;
                }
            }
            if ($existing === null) {
                throw new NotFoundException('Prüfwert wurde nicht gefunden.');
            }
        }
        $errors = [];
        $label = self::text($data['label'] ?? null, 255);
        if ($label === null) {
            $errors['label'] = 'Bitte eine Bezeichnung angeben.';
        }
        $fieldType = InspectionFieldType::tryFrom((string) ($data['field_type'] ?? '')) ?? InspectionFieldType::Number;
        if ($existing !== null && $existing->fieldType !== $fieldType && $this->types->isFieldUsed($existing->id)) {
            $errors['field_type'] = 'Die Art eines bereits erfassten Prüfwerts kann nicht mehr geändert werden.';
        }
        $min = self::decimal($data['min_value'] ?? null, 'min_value', $errors);
        $max = self::decimal($data['max_value'] ?? null, 'max_value', $errors);
        if ($min !== null && $max !== null && (float) $min > (float) $max) {
            $errors['max_value'] = 'Der Höchstwert muss größer als der Mindestwert sein.';
        }
        $classes = [];
        foreach ((array) ($data['protection_classes'] ?? []) as $value) {
            $class = ProtectionClass::tryFrom((string) $value);
            if ($class !== null) {
                $classes[] = $class;
            }
        }
        if (count($classes) === count(ProtectionClass::all())) {
            $classes = [];
        }
        $classLimits = [];
        if ($fieldType === InspectionFieldType::Number) {
            foreach (ProtectionClass::all() as $class) {
                $cMin = self::decimal(((array) ($data['class_min'] ?? []))[$class->value] ?? null, 'class_min_' . $class->value, $errors);
                $cMax = self::decimal(((array) ($data['class_max'] ?? []))[$class->value] ?? null, 'class_max_' . $class->value, $errors);
                if ($cMin !== null || $cMax !== null) {
                    $classLimits[$class->value] = ['min' => $cMin, 'max' => $cMax];
                }
            }
        }
        $expected = (string) ($data['expected_bool'] ?? '');
        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        $now = new DateTimeImmutable();
        $nextSort = 10;
        foreach ($type->fields as $field) {
            $nextSort = max($nextSort, $field->sortOrder + 10);
        }
        $field = new InspectionField(
            id: $existing?->id ?? Uuid::v4(),
            inspectionTypeId: $type->id,
            label: (string) $label,
            fieldType: $fieldType,
            unit: $fieldType === InspectionFieldType::Number ? self::text($data['unit'] ?? null, 20) : null,
            minValue: $fieldType === InspectionFieldType::Number ? $min : null,
            maxValue: $fieldType === InspectionFieldType::Number ? $max : null,
            expectedBool: $fieldType === InspectionFieldType::Boolean && $expected !== '' ? $expected === '1' : null,
            protectionClasses: $classes,
            classLimits: $classLimits,
            isRequired: !empty($data['is_required']),
            sortOrder: isset($data['sort_order']) && $data['sort_order'] !== '' ? (int) $data['sort_order'] : ($existing?->sortOrder ?? $nextSort),
            isActive: $existing === null || !empty($data['is_active']),
            legacyKey: $existing?->legacyKey,
            createdAt: $existing?->createdAt ?? $now,
            updatedAt: $now,
        );
        $this->types->saveField($field);

        return $field->id;
    }

    /** Deletes an unused field; a used one is deactivated. @return bool true = deleted */
    public function deleteField(string $typeId, string $fieldId): bool
    {
        $type = $this->types->findById($typeId) ?? throw new NotFoundException('Prüfungstyp wurde nicht gefunden.');
        foreach ($type->fields as $field) {
            if ($field->id !== $fieldId) {
                continue;
            }
            if ($field->legacyKey !== null || $this->types->isFieldUsed($fieldId)) {
                $field->isActive = false;
                $field->updatedAt = new DateTimeImmutable();
                $this->types->saveField($field);

                return false;
            }
            $this->types->deleteField($fieldId);

            return true;
        }
        throw new NotFoundException('Prüfwert wurde nicht gefunden.');
    }

    // --- Regulations -------------------------------------------------------

    /** @param array<string, mixed> $data code, title, url, is_active, sort_order */
    public function saveRegulation(?string $id, array $data): string
    {
        $existing = $id !== null && $id !== '' ? ($this->regulations->findById($id) ?? throw new NotFoundException('Regelung wurde nicht gefunden.')) : null;
        $code = self::text($data['code'] ?? null, 100);
        $url = self::text($data['url'] ?? null, 500);
        $errors = [];
        if ($code === null) {
            $errors['code'] = 'Bitte eine Bezeichnung angeben, z. B. „DGUV Vorschrift 3“.';
        }
        if ($url !== null && !preg_match('#^https?://#i', $url)) {
            $errors['url'] = 'Der Link muss mit http:// oder https:// beginnen.';
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }
        $regulation = new InspectionRegulation(
            id: $existing?->id ?? Uuid::v4(),
            code: (string) $code,
            title: self::text($data['title'] ?? null, 255),
            url: $url,
            isActive: $existing === null || !empty($data['is_active']),
            sortOrder: (int) ($data['sort_order'] ?? $existing?->sortOrder ?? 0),
        );
        $this->regulations->save($regulation);

        return $regulation->id;
    }

    public function deleteRegulation(string $id): bool
    {
        $regulation = $this->regulations->findById($id) ?? throw new NotFoundException('Regelung wurde nicht gefunden.');
        if ($this->regulations->isUsed($id)) {
            $regulation->isActive = false;
            $this->regulations->save($regulation);

            return false;
        }
        $this->regulations->delete($id);

        return true;
    }

    // --- Rights ------------------------------------------------------------

    /** @param array<string, mixed> $data name, description, is_active */
    public function saveRight(?string $id, array $data): string
    {
        $existing = $id !== null && $id !== '' ? ($this->rights->findById($id) ?? throw new NotFoundException('Prüfrecht wurde nicht gefunden.')) : null;
        $name = self::text($data['name'] ?? null, 150);
        if ($name === null) {
            throw new ValidationException(['name' => 'Bitte einen Namen angeben, z. B. „Elektrofachkraft“.']);
        }
        $right = new InspectionRight(
            id: $existing?->id ?? Uuid::v4(),
            name: $name,
            description: self::text($data['description'] ?? null, 2000),
            isActive: $existing === null || !empty($data['is_active']),
        );
        $this->rights->save($right);

        return $right->id;
    }

    public function deleteRight(string $id): bool
    {
        $right = $this->rights->findById($id) ?? throw new NotFoundException('Prüfrecht wurde nicht gefunden.');
        if ($this->rights->isUsed($id)) {
            $right->isActive = false;
            $this->rights->save($right);

            return false;
        }
        $this->rights->delete($id);

        return true;
    }

    /**
     * @param string[] $rightIds
     * @param array<string, string> $validUntil right id => 'Y-m-d' or ''
     */
    public function setUserRights(string $userId, array $rightIds, array $validUntil): void
    {
        $known = [];
        foreach ($this->rights->findAll() as $right) {
            $known[$right->id] = true;
        }
        $assignments = [];
        $errors = [];
        foreach (array_unique($rightIds) as $rightId) {
            if (!isset($known[$rightId])) {
                continue;
            }
            $raw = trim((string) ($validUntil[$rightId] ?? ''));
            $date = null;
            if ($raw !== '') {
                $date = DateTimeImmutable::createFromFormat('!Y-m-d', $raw) ?: null;
                if ($date === null) {
                    $errors['inspection_rights'] = 'Bitte ein gültiges Datum für „befähigt bis“ angeben.';
                }
            }
            $assignments[$rightId] = $date;
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }
        $this->rights->setForUser($userId, $assignments);
    }

    // --- Providers ---------------------------------------------------------

    /** @param array<string, mixed> $data name, contact_person, street, postal_code, city, phone, email, notes, is_active, type_ids */
    public function saveProvider(?string $id, array $data): string
    {
        $existing = $id !== null && $id !== '' ? ($this->providers->findById($id) ?? throw new NotFoundException('Prüfdienstleister wurde nicht gefunden.')) : null;
        $errors = [];
        $name = self::text($data['name'] ?? null, 255);
        if ($name === null) {
            $errors['name'] = 'Bitte einen Namen angeben.';
        }
        $email = self::text($data['email'] ?? null, 255);
        if ($email !== null && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $errors['email'] = 'Bitte eine gültige E-Mail-Adresse angeben.';
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }
        $typeIds = array_values(array_filter((array) ($data['type_ids'] ?? []), fn ($tid) => is_string($tid) && $this->types->findById($tid) !== null));
        $provider = new InspectionProvider(
            id: $existing?->id ?? Uuid::v4(),
            name: (string) $name,
            contactPerson: self::text($data['contact_person'] ?? null, 255),
            street: self::text($data['street'] ?? null, 255),
            postalCode: self::text($data['postal_code'] ?? null, 20),
            city: self::text($data['city'] ?? null, 100),
            phone: self::text($data['phone'] ?? null, 50),
            email: $email,
            notes: self::text($data['notes'] ?? null, 5000),
            isActive: $existing === null || !empty($data['is_active']),
            inspectionTypeIds: $typeIds,
        );
        $this->providers->save($provider);

        return $provider->id;
    }

    public function deleteProvider(string $id): bool
    {
        $provider = $this->providers->findById($id) ?? throw new NotFoundException('Prüfdienstleister wurde nicht gefunden.');
        if ($this->providers->isUsed($id)) {
            $provider->isActive = false;
            $this->providers->save($provider);

            return false;
        }
        $this->providers->delete($id);

        return true;
    }

    // --- Digest ------------------------------------------------------------

    /** @param array<string, mixed> $data digest_enabled, digest_weekday, digest_user_ids (string[]), digest_emails */
    public function saveDigestSettings(array $data): void
    {
        $errors = [];
        $emails = self::emails((string) ($data['digest_emails'] ?? ''), $errors, 'digest_emails');
        $weekday = (int) ($data['digest_weekday'] ?? 1);
        if ($weekday < 1 || $weekday > 7) {
            $errors['digest_weekday'] = 'Bitte einen Wochentag wählen.';
        }
        $userIds = array_values(array_filter((array) ($data['digest_user_ids'] ?? []), static fn ($v) => is_string($v) && $v !== ''));
        $enabled = !empty($data['digest_enabled']);
        if ($enabled && $userIds === [] && $emails === []) {
            $errors['digest_user_ids'] = 'Bitte mindestens einen Empfänger für die Wochenübersicht wählen.';
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }
        $current = $this->settings->get();
        $this->settings->save(new InspectionSettings($enabled, $weekday, $userIds, $emails, $current->digestLastSentOn));
    }

    // --- Helpers -----------------------------------------------------------

    private static function text(mixed $value, int $maxLength): ?string
    {
        $trimmed = trim((string) ($value ?? ''));

        return $trimmed === '' ? null : mb_substr($trimmed, 0, $maxLength);
    }

    /** @param array<string, string> $errors */
    private static function optionalInt(mixed $value, int $min, int $max, string $key, string $message, array &$errors): ?int
    {
        $raw = trim((string) ($value ?? ''));
        if ($raw === '') {
            return null;
        }
        $int = filter_var($raw, FILTER_VALIDATE_INT);
        if ($int === false || $int < $min || $int > $max) {
            $errors[$key] = $message;

            return null;
        }

        return $int;
    }

    /** @param array<string, string> $errors */
    private static function decimal(mixed $value, string $key, array &$errors): ?string
    {
        $raw = str_replace(',', '.', trim((string) ($value ?? '')));
        if ($raw === '') {
            return null;
        }
        if (!is_numeric($raw)) {
            $errors[$key] = 'Bitte eine gültige Zahl angeben.';

            return null;
        }
        $formatted = rtrim(rtrim(number_format((float) $raw, 4, '.', ''), '0'), '.');

        return $formatted === '-0' ? '0' : $formatted;
    }

    /**
     * @param array<string, string> $errors
     * @return string[]
     */
    private static function emails(string $raw, array &$errors, string $key): array
    {
        $emails = array_values(array_filter(array_map('trim', preg_split('/[\s,;]+/', $raw) ?: []), static fn ($v) => $v !== ''));
        foreach ($emails as $email) {
            if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                $errors[$key] = sprintf('„%s“ ist keine gültige E-Mail-Adresse.', $email);
            }
        }

        return array_values(array_unique($emails));
    }
}
