<?php
/** @var \App\Domain\Customer\Customer|null $customer */
/** @var array<string, string> $errors */
/** @var array<string, mixed> $old */
/** @var string|null $editingId */
/** @var array<int, array{name: string, job_title: string, phone: string, email: string}> $contacts */

use App\Domain\Customer\CustomerType;
use function App\Infrastructure\Http\e;
use function App\Infrastructure\Http\t;

$val = fn (string $field, ?string $fallback = null) => array_key_exists($field, $old) ? ($old[$field] ?? '') : ($fallback ?? '');
$selectedType = $val('type', $customer?->type->value) ?: CustomerType::Privat->value;
?>

<div class="mb-6 flex flex-wrap items-end justify-between gap-3">
    <div>
        <a href="/kunden" class="text-sm text-slate-500 hover:underline dark:text-slate-400"><?= e(t('customers.form.back')) ?></a>
        <h1 class="mt-1 text-xl font-semibold text-slate-900 dark:text-slate-100">
            <?= $customer !== null ? e(t('customers.edit')) : e(t('customers.new')) ?>
            <?php if ($customer !== null): ?>
                <span class="ml-2 rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-mono font-normal text-slate-500 dark:bg-slate-800 dark:text-slate-400"><?= e($customer->customerNumber) ?></span>
            <?php endif; ?>
        </h1>
    </div>
    <?php if ($customer !== null && (\App\Infrastructure\Http\Auth\CurrentUser::get()?->has(\App\Domain\User\Permission::AusgabeRuecknahme) ?? false)): ?>
        <?php /* Schnellaktionen: neue Veranstaltung/neues Dokument für diesen Kunden (siehe CustomerPrefill). */ ?>
        <div class="flex flex-wrap items-center gap-2">
            <a href="/veranstaltungen/neu?kunde=<?= e(rawurlencode($customer->id)) ?>" class="rounded-md bg-brand-600 px-3 py-1.5 text-sm font-medium text-white hover:bg-brand-700">+ <?= e(t('customers.quick_actions.rental')) ?></a>
            <a href="/angebote/neu?kunde=<?= e(rawurlencode($customer->id)) ?>" class="rounded-md border border-slate-300 bg-white px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300 dark:hover:bg-slate-800">+ <?= e(t('customers.quick_actions.offer')) ?></a>
            <a href="/auftragsbestaetigungen/neu?kunde=<?= e(rawurlencode($customer->id)) ?>" class="rounded-md border border-slate-300 bg-white px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300 dark:hover:bg-slate-800">+ <?= e(t('customers.quick_actions.order_confirmation')) ?></a>
            <a href="/rechnungen/neu?kunde=<?= e(rawurlencode($customer->id)) ?>" class="rounded-md border border-slate-300 bg-white px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300 dark:hover:bg-slate-800">+ <?= e(t('customers.quick_actions.invoice')) ?></a>
        </div>
    <?php endif; ?>
</div>

<?php if ($customer !== null) { require __DIR__ . '/_customer_portal_panel.php'; } ?>

<form
    method="post"
    action="<?= $editingId !== null ? '/kunden/' . e($editingId) : '/kunden' ?>"
    class="space-y-5 rounded-lg border border-slate-200 bg-white p-6 dark:border-slate-800 dark:bg-slate-900"
>
    <input type="hidden" name="csrf_token" value="<?= e(\App\Infrastructure\Http\Csrf::token()) ?>">
    <div>
        <label class="block text-xs font-medium text-slate-600 dark:text-slate-400"><?= e(t('customers.form.type')) ?></label>
        <div class="mt-1 flex gap-4">
            <?php foreach (CustomerType::cases() as $type): ?>
                <label class="inline-flex items-center gap-2 text-sm text-slate-700 dark:text-slate-300">
                    <input type="radio" name="type" value="<?= e($type->value) ?>" class="customer-type-radio"
                           <?= $selectedType === $type->value ? 'checked' : '' ?>>
                    <?= e($type->label()) ?>
                </label>
            <?php endforeach; ?>
        </div>
        <?php if (isset($errors['type'])): ?><p class="mt-1 text-xs text-red-600 dark:text-red-400"><?= e($errors['type']) ?></p><?php endif; ?>
    </div>

    <div id="company-name-field" class="<?= $selectedType === CustomerType::Geschaeftlich->value ? '' : 'hidden' ?>">
        <label for="company_name" class="block text-xs font-medium text-slate-600 dark:text-slate-400"><?= e(t('customers.form.company_name')) ?></label>
        <input type="text" id="company_name" name="company_name"
               value="<?= e($val('company_name', $customer?->companyName)) ?>"
               class="mt-1 w-full rounded-md border <?= isset($errors['companyName']) ? 'border-red-400 dark:border-red-600' : 'border-slate-300 dark:border-slate-700' ?> px-3 py-2 text-sm focus:border-brand-500 focus:outline-none focus:ring-1 focus:ring-brand-500">
        <?php if (isset($errors['companyName'])): ?><p class="mt-1 text-xs text-red-600 dark:text-red-400"><?= e($errors['companyName']) ?></p><?php endif; ?>
    </div>

    <div id="company-contacts-section" class="border-t border-slate-100 pt-4 dark:border-slate-800 <?= $selectedType === CustomerType::Geschaeftlich->value ? '' : 'hidden' ?>">
        <div class="mb-2 flex items-center justify-between">
            <div>
                <label class="block text-xs font-medium text-slate-600 dark:text-slate-400"><?= e(t('customers.form.contacts_heading')) ?></label>
                <p class="mt-0.5 text-xs text-slate-400 dark:text-slate-500"><?= e(t('customers.form.contacts_hint')) ?></p>
            </div>
            <button type="button" id="contact-add" class="rounded-md border border-slate-300 px-3 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800">
                + <?= e(t('customers.form.contact_add')) ?>
            </button>
        </div>
        <?php if (isset($errors['contacts'])): ?><p class="mb-2 text-xs text-red-600 dark:text-red-400"><?= e($errors['contacts']) ?></p><?php endif; ?>
        <div id="contacts" class="space-y-2"></div>
    </div>

    <?php $selectedSalutation = (string) $val('salutation', $customer?->salutation); ?>
    <div class="max-w-xs">
        <label for="salutation" class="block text-xs font-medium text-slate-600 dark:text-slate-400"><?= e(t('customers.form.salutation')) ?></label>
        <select id="salutation" name="salutation" class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-900">
            <option value=""><?= e(t('customers.form.salutation_none')) ?></option>
            <?php foreach (\App\Domain\Customer\Salutation::cases() as $salutationCase): ?>
                <option value="<?= e($salutationCase->value) ?>" <?= $selectedSalutation === $salutationCase->value ? 'selected' : '' ?>><?= e($salutationCase->label()) ?></option>
            <?php endforeach; ?>
        </select>
        <p class="mt-1 text-xs text-slate-400 dark:text-slate-500"><?= e(t('customers.form.salutation_hint')) ?></p>
    </div>

    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
        <div>
            <label for="first_name" class="block text-xs font-medium text-slate-600 dark:text-slate-400"><?= e(t('customers.form.first_name')) ?></label>
            <input type="text" id="first_name" name="first_name" required
                   value="<?= e($val('first_name', $customer?->firstName)) ?>"
                   class="mt-1 w-full rounded-md border <?= isset($errors['firstName']) ? 'border-red-400 dark:border-red-600' : 'border-slate-300 dark:border-slate-700' ?> px-3 py-2 text-sm focus:border-brand-500 focus:outline-none focus:ring-1 focus:ring-brand-500">
            <?php if (isset($errors['firstName'])): ?><p class="mt-1 text-xs text-red-600 dark:text-red-400"><?= e($errors['firstName']) ?></p><?php endif; ?>
        </div>
        <div>
            <label for="last_name" class="block text-xs font-medium text-slate-600 dark:text-slate-400"><?= e(t('customers.form.last_name')) ?></label>
            <input type="text" id="last_name" name="last_name" required
                   value="<?= e($val('last_name', $customer?->lastName)) ?>"
                   class="mt-1 w-full rounded-md border <?= isset($errors['lastName']) ? 'border-red-400 dark:border-red-600' : 'border-slate-300 dark:border-slate-700' ?> px-3 py-2 text-sm focus:border-brand-500 focus:outline-none focus:ring-1 focus:ring-brand-500">
            <?php if (isset($errors['lastName'])): ?><p class="mt-1 text-xs text-red-600 dark:text-red-400"><?= e($errors['lastName']) ?></p><?php endif; ?>
        </div>
    </div>

    <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
        <div class="sm:col-span-2">
            <label for="street" class="block text-xs font-medium text-slate-600 dark:text-slate-400"><?= e(t('customers.form.street')) ?></label>
            <input type="text" id="street" name="street" required
                   value="<?= e($val('street', $customer?->street)) ?>"
                   class="mt-1 w-full rounded-md border <?= isset($errors['street']) ? 'border-red-400 dark:border-red-600' : 'border-slate-300 dark:border-slate-700' ?> px-3 py-2 text-sm focus:border-brand-500 focus:outline-none focus:ring-1 focus:ring-brand-500">
            <?php if (isset($errors['street'])): ?><p class="mt-1 text-xs text-red-600 dark:text-red-400"><?= e($errors['street']) ?></p><?php endif; ?>
        </div>

        <div>
            <label for="address_line2" class="block text-xs font-medium text-slate-600 dark:text-slate-400"><?= e(t('customers.form.address_line2')) ?></label>
            <input type="text" id="address_line2" name="address_line2" placeholder="z. B. c/o, Etage"
                   value="<?= e($val('address_line2', $customer?->addressLine2)) ?>"
                   class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm focus:border-brand-500 focus:outline-none focus:ring-1 focus:ring-brand-500 dark:border-slate-700">
        </div>
    </div>

    <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
        <div>
            <label for="postal_code" class="block text-xs font-medium text-slate-600 dark:text-slate-400"><?= e(t('customers.form.postal_code')) ?></label>
            <input type="text" id="postal_code" name="postal_code" required
                   value="<?= e($val('postal_code', $customer?->postalCode)) ?>"
                   class="mt-1 w-full rounded-md border <?= isset($errors['postalCode']) ? 'border-red-400 dark:border-red-600' : 'border-slate-300 dark:border-slate-700' ?> px-3 py-2 text-sm focus:border-brand-500 focus:outline-none focus:ring-1 focus:ring-brand-500">
            <?php if (isset($errors['postalCode'])): ?><p class="mt-1 text-xs text-red-600 dark:text-red-400"><?= e($errors['postalCode']) ?></p><?php endif; ?>
        </div>
        <div class="col-span-2">
            <label for="city" class="block text-xs font-medium text-slate-600 dark:text-slate-400"><?= e(t('customers.form.city')) ?></label>
            <input type="text" id="city" name="city" required
                   value="<?= e($val('city', $customer?->city)) ?>"
                   class="mt-1 w-full rounded-md border <?= isset($errors['city']) ? 'border-red-400 dark:border-red-600' : 'border-slate-300 dark:border-slate-700' ?> px-3 py-2 text-sm focus:border-brand-500 focus:outline-none focus:ring-1 focus:ring-brand-500">
            <?php if (isset($errors['city'])): ?><p class="mt-1 text-xs text-red-600 dark:text-red-400"><?= e($errors['city']) ?></p><?php endif; ?>
        </div>
    </div>

    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
        <div>
            <label for="phone" class="block text-xs font-medium text-slate-600 dark:text-slate-400"><?= e(t('customers.form.phone')) ?></label>
            <input type="text" id="phone" name="phone"
                   value="<?= e($val('phone', $customer?->phone)) ?>"
                   class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm focus:border-brand-500 focus:outline-none focus:ring-1 focus:ring-brand-500 dark:border-slate-700">
        </div>
        <div>
            <label for="email" class="block text-xs font-medium text-slate-600 dark:text-slate-400"><?= e(t('customers.form.email')) ?></label>
            <input type="email" id="email" name="email"
                   value="<?= e($val('email', $customer?->email)) ?>"
                   class="mt-1 w-full rounded-md border <?= isset($errors['email']) ? 'border-red-400 dark:border-red-600' : 'border-slate-300 dark:border-slate-700' ?> px-3 py-2 text-sm focus:border-brand-500 focus:outline-none focus:ring-1 focus:ring-brand-500">
            <?php if (isset($errors['email'])): ?><p class="mt-1 text-xs text-red-600 dark:text-red-400"><?= e($errors['email']) ?></p><?php endif; ?>
        </div>
    </div>

    <div>
        <label for="telegram_chat_id" class="block text-xs font-medium text-slate-600 dark:text-slate-400"><?= e(t('customers.form.telegram_chat_id')) ?></label>
        <input type="text" id="telegram_chat_id" name="telegram_chat_id" inputmode="numeric"
               value="<?= e($val('telegram_chat_id', $customer?->telegramChatId)) ?>"
               class="mt-1 w-full rounded-md border <?= isset($errors['telegramChatId']) ? 'border-red-400 dark:border-red-600' : 'border-slate-300 dark:border-slate-700' ?> px-3 py-2 text-sm focus:border-brand-500 focus:outline-none focus:ring-1 focus:ring-brand-500">
        <p class="mt-1 text-xs text-slate-400"><?= e(t('customers.form.telegram_chat_id_hint')) ?></p>
        <?php if (isset($errors['telegramChatId'])): ?><p class="mt-1 text-xs text-red-600 dark:text-red-400"><?= e($errors['telegramChatId']) ?></p><?php endif; ?>
    </div>

    <div>
        <input type="hidden" name="dry_hire_section" value="1">
        <?php $isDryHire = array_key_exists('is_dry_hire', $old) ? (bool) $old['is_dry_hire'] : \App\Infrastructure\Http\DryHireLookup::isCustomerDryHire($customer?->id); ?>
        <label class="flex items-start gap-2 text-sm text-slate-700 dark:text-slate-300">
            <input type="checkbox" name="is_dry_hire" value="1" <?= $isDryHire ? 'checked' : '' ?> class="mt-0.5 h-4 w-4 rounded border-slate-300">
            <span>Dry-Hire-Kunde <span class="block text-xs text-slate-400">Angebote, Auftragsbestätigungen und Rechnungen für diesen Kunden werden standardmäßig mit Dry-Hire-Preisen berechnet (im Dokument abschaltbar).</span></span>
        </label>
    </div>

    <?php if (\App\Infrastructure\Http\DepositLookup::isAvailable()): ?>
        <?php
        $depositSetting = \App\Infrastructure\Http\DepositLookup::customerDeposit($customer?->id);
        $depositMode = (string) ($old['deposit_mode'] ?? $depositSetting->mode->value);
        $depositAmount = (string) ($old['deposit_amount'] ?? ($depositSetting->amount !== null ? number_format((float) $depositSetting->amount, 2, ',', '') : ''));
        ?>
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
            <input type="hidden" name="deposit_section" value="1">
            <div>
                <label for="deposit_mode" class="block text-xs font-medium text-slate-600 dark:text-slate-400">Kaution</label>
                <select id="deposit_mode" name="deposit_mode" class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-900">
                    <?php foreach (\App\Domain\Deposit\CustomerDepositMode::cases() as $modeCase): ?>
                        <option value="<?= e($modeCase->value) ?>" <?= $depositMode === $modeCase->value ? 'selected' : '' ?>><?= e($modeCase->label()) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label for="deposit_amount" class="block text-xs font-medium text-slate-600 dark:text-slate-400">Fester Kautionsbetrag (€)</label>
                <input type="text" inputmode="decimal" id="deposit_amount" name="deposit_amount" value="<?= e($depositAmount) ?>" placeholder="nur bei „Fester Betrag“"
                       class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm focus:border-brand-500 focus:outline-none focus:ring-1 focus:ring-brand-500 dark:border-slate-700">
            </div>
        </div>
    <?php endif; ?>

    <?php
    // Ordner im Dateiablagesystem (Migration 148)
    $storageFolder = \App\Infrastructure\Http\StorageFolderForm::formData(\App\Domain\DocumentStorage\StorageFolderOwnerType::Customer, $customer?->id);
    include __DIR__ . '/../_storage_folder_fields.php';
    ?>

    <div class="form-actions flex items-center gap-3 border-t border-slate-100 pt-4 dark:border-slate-800">
        <button type="submit" class="rounded-md bg-brand-600 px-4 py-2 text-sm font-medium text-white hover:bg-brand-700">
            <?= e(t('common.save')) ?>
        </button>
        <a href="/kunden" class="text-sm text-slate-500 hover:underline dark:text-slate-400"><?= e(t('common.cancel')) ?></a>
    </div>
</form>

<template id="contact-row-template">
    <div class="contact-row flex flex-wrap items-end gap-2 rounded-md border border-slate-200 p-3 dark:border-slate-700">
        <input type="hidden" name="contact_id[]" class="contact-id" value="">
        <div class="w-28">
            <label class="block text-xs text-slate-500 dark:text-slate-400"><?= e(t('customers.form.salutation')) ?></label>
            <select name="contact_salutation[]" class="contact-salutation mt-1 w-full rounded-md border border-slate-300 px-2 py-1.5 text-sm dark:border-slate-700 dark:bg-slate-900">
                <option value="">–</option>
                <?php foreach (\App\Domain\Customer\Salutation::cases() as $salutationCase): ?>
                    <option value="<?= e($salutationCase->value) ?>"><?= e($salutationCase->label()) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="min-w-[160px] flex-1">
            <label class="block text-xs text-slate-500 dark:text-slate-400"><?= e(t('customers.form.contact_name')) ?></label>
            <input type="text" name="contact_name[]" class="contact-name mt-1 w-full rounded-md border border-slate-300 px-2 py-1.5 text-sm dark:border-slate-700">
        </div>
        <div class="min-w-[140px] flex-1">
            <label class="block text-xs text-slate-500 dark:text-slate-400"><?= e(t('customers.form.contact_job_title')) ?></label>
            <input type="text" name="contact_job_title[]" class="contact-job-title mt-1 w-full rounded-md border border-slate-300 px-2 py-1.5 text-sm dark:border-slate-700">
        </div>
        <div class="min-w-[130px] flex-1">
            <label class="block text-xs text-slate-500 dark:text-slate-400"><?= e(t('customers.form.contact_phone')) ?></label>
            <input type="text" name="contact_phone[]" class="contact-phone mt-1 w-full rounded-md border border-slate-300 px-2 py-1.5 text-sm dark:border-slate-700">
        </div>
        <div class="min-w-[160px] flex-1">
            <label class="block text-xs text-slate-500 dark:text-slate-400"><?= e(t('customers.form.contact_email')) ?></label>
            <input type="email" name="contact_email[]" class="contact-email mt-1 w-full rounded-md border border-slate-300 px-2 py-1.5 text-sm dark:border-slate-700">
        </div>
        <button type="button" class="contact-remove rounded-md border border-red-300 px-2.5 py-1.5 text-xs font-medium text-red-600 hover:bg-red-50 dark:border-red-700 dark:text-red-400 dark:hover:bg-red-950/40">
            <?= e(t('offers.form.item_remove')) ?>
        </button>
        <?php
            // Nutzerwunsch "eigene Adresse je Ansprechpartner" (Migration
            // 104): optional, bleibt alles leer, gilt auf Dokumenten
            // weiterhin die Adresse des Kunden selbst (siehe
            // CustomerContact::hasOwnAddress()).
        ?>
        <div class="mt-1 w-full border-t border-slate-100 pt-2 dark:border-slate-800">
            <p class="mb-1.5 text-[11px] text-slate-400 dark:text-slate-500"><?= e(t('customers.form.contact_own_address_hint')) ?></p>
            <div class="flex flex-wrap gap-2">
                <div class="min-w-[200px] flex-1">
                    <label class="block text-xs text-slate-500 dark:text-slate-400"><?= e(t('customers.form.contact_street')) ?></label>
                    <input type="text" name="contact_street[]" class="contact-street mt-1 w-full rounded-md border border-slate-300 px-2 py-1.5 text-sm dark:border-slate-700">
                </div>
                <div class="min-w-[160px] flex-1">
                    <label class="block text-xs text-slate-500 dark:text-slate-400"><?= e(t('customers.form.contact_address_line2')) ?></label>
                    <input type="text" name="contact_address_line2[]" class="contact-address-line2 mt-1 w-full rounded-md border border-slate-300 px-2 py-1.5 text-sm dark:border-slate-700">
                </div>
                <div class="min-w-[90px] flex-1">
                    <label class="block text-xs text-slate-500 dark:text-slate-400"><?= e(t('customers.form.contact_postal_code')) ?></label>
                    <input type="text" name="contact_postal_code[]" class="contact-postal-code mt-1 w-full rounded-md border border-slate-300 px-2 py-1.5 text-sm dark:border-slate-700">
                </div>
                <div class="min-w-[140px] flex-1">
                    <label class="block text-xs text-slate-500 dark:text-slate-400"><?= e(t('customers.form.contact_city')) ?></label>
                    <input type="text" name="contact_city[]" class="contact-city mt-1 w-full rounded-md border border-slate-300 px-2 py-1.5 text-sm dark:border-slate-700">
                </div>
            </div>
        </div>
    </div>
</template>

<?php if ($customer !== null): ?>
    <?php require __DIR__ . '/_send-message-box.php'; ?>
<?php endif; ?>

<script>
  // Firmenname UND Ansprechpartner-Liste werden nur bei Art "Geschäftlich"
  // benötigt; beide Bereiche dementsprechend ein-/ausblenden.
  (function () {
    var radios = document.querySelectorAll('.customer-type-radio');
    var companyField = document.getElementById('company-name-field');
    var contactsSection = document.getElementById('company-contacts-section');

    function sync() {
      var checked = document.querySelector('.customer-type-radio:checked');
      var isBusiness = checked && checked.value === '<?= e(CustomerType::Geschaeftlich->value) ?>';
      companyField.classList.toggle('hidden', !isBusiness);
      if (contactsSection) { contactsSection.classList.toggle('hidden', !isBusiness); }
    }

    radios.forEach(function (radio) {
      radio.addEventListener('change', sync);
    });
  })();

  // Ansprechpartner-Zeilen: identisches repeatable-row-Muster wie die
  // Arbeitszeit-Positionen in offers/form.php (Template + EXISTING_*-Array),
  // hier ohne Selects/Berechnung, da nur freie Textfelder benötigt werden.
  (function () {
    var EXISTING_CONTACTS = <?= json_encode(array_values($contacts), JSON_THROW_ON_ERROR) ?>;

    var container = document.getElementById('contacts');
    var template = document.getElementById('contact-row-template');
    var addButton = document.getElementById('contact-add');
    if (!container || !template) { return; }

    function addContactRow(data) {
        var fragment = template.content.cloneNode(true);
        var row = fragment.querySelector('.contact-row');

        data = data || {};
        if (data.name) { row.querySelector('.contact-name').value = data.name; }
        if (data.job_title) { row.querySelector('.contact-job-title').value = data.job_title; }
        if (data.phone) { row.querySelector('.contact-phone').value = data.phone; }
        if (data.email) { row.querySelector('.contact-email').value = data.email; }
        if (data.street) { row.querySelector('.contact-street').value = data.street; }
        if (data.address_line2) { row.querySelector('.contact-address-line2').value = data.address_line2; }
        if (data.postal_code) { row.querySelector('.contact-postal-code').value = data.postal_code; }
        if (data.city) { row.querySelector('.contact-city').value = data.city; }
        if (data.salutation) { row.querySelector('.contact-salutation').value = data.salutation; }
        if (data.id) { row.querySelector('.contact-id').value = data.id; }

        row.querySelector('.contact-remove').addEventListener('click', function () { row.remove(); });

        container.appendChild(row);
    }

    if (addButton) {
        addButton.addEventListener('click', function () { addContactRow(); });
    }

    EXISTING_CONTACTS.forEach(function (contact) { addContactRow(contact); });
  })();
</script>

<?php
// "Verlauf": audit log of this record (migration 195).
if (($editingId ?? null) !== null) {
    $auditEntityType = \App\Domain\Audit\AuditEntityType::CUSTOMER;
    $auditEntityId = $editingId;
    require __DIR__ . '/../partials/audit_history.php';
}
?>
