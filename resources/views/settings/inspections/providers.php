<?php
/** @var \App\Domain\Inspection\InspectionProvider[] $providers */
/** @var \App\Domain\Inspection\InspectionType[] $types */
/** @var string $editId */

use App\Infrastructure\Http\Csrf;
use function App\Infrastructure\Http\e;

$csrf = e(Csrf::token());
$input = 'mt-1 w-full rounded-md border border-slate-300 px-2 py-1.5 text-sm focus:border-brand-500 focus:outline-none focus:ring-1 focus:ring-brand-500 dark:border-slate-700 dark:bg-slate-900';
$label = 'block text-xs font-medium text-slate-600 dark:text-slate-400';
$typeNames = [];
foreach ($types as $type) {
    $typeNames[$type->id] = $type->name;
}
$fields = static function (?\App\Domain\Inspection\InspectionProvider $p) use ($input, $label, $types): void { ?>
    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
        <div><label class="<?= $label ?>">Name *</label><input name="name" required maxlength="255" value="<?= e($p?->name ?? '') ?>" placeholder="z. B. TÜV Süd, Niederlassung …" class="<?= $input ?>"></div>
        <div><label class="<?= $label ?>">Ansprechpartner</label><input name="contact_person" maxlength="255" value="<?= e($p?->contactPerson ?? '') ?>" class="<?= $input ?>"></div>
        <div><label class="<?= $label ?>">Straße</label><input name="street" maxlength="255" value="<?= e($p?->street ?? '') ?>" class="<?= $input ?>"></div>
        <div class="grid grid-cols-3 gap-2">
            <div><label class="<?= $label ?>">PLZ</label><input name="postal_code" maxlength="20" value="<?= e($p?->postalCode ?? '') ?>" class="<?= $input ?>"></div>
            <div class="col-span-2"><label class="<?= $label ?>">Ort</label><input name="city" maxlength="100" value="<?= e($p?->city ?? '') ?>" class="<?= $input ?>"></div>
        </div>
        <div><label class="<?= $label ?>">Telefon</label><input name="phone" maxlength="50" value="<?= e($p?->phone ?? '') ?>" class="<?= $input ?>"></div>
        <div><label class="<?= $label ?>">E-Mail</label><input name="email" type="email" maxlength="255" value="<?= e($p?->email ?? '') ?>" class="<?= $input ?>"></div>
        <div class="sm:col-span-2"><label class="<?= $label ?>">Notizen</label><textarea name="notes" rows="2" class="<?= $input ?>"><?= e($p?->notes ?? '') ?></textarea></div>
    </div>
    <fieldset class="mt-3">
        <legend class="<?= $label ?>">Führt diese Prüfungen durch</legend>
        <div class="mt-1 flex flex-wrap gap-x-4 gap-y-1">
            <?php foreach ($types as $type): ?>
                <?php $checked = $p !== null && in_array($type->id, $p->inspectionTypeIds, true); ?>
                <?php if (!$type->isActive && !$checked) { continue; } ?>
                <label class="flex items-center gap-2 text-sm text-slate-700 dark:text-slate-300"><input type="checkbox" name="type_ids[]" value="<?= e($type->id) ?>" <?= $checked ? 'checked' : '' ?>> <?= e($type->name) ?></label>
            <?php endforeach; ?>
        </div>
    </fieldset>
<?php };
?>
<div class="mb-6">
    <h1 class="text-xl font-semibold text-slate-900 dark:text-slate-100">Prüfdienstleister</h1>
    <p class="text-sm text-slate-500 dark:text-slate-400">Externe Prüfer, z. B. TÜV oder ein Elektrofachbetrieb. Beim Erfassen einer Prüfung wählst du „intern“ oder einen Dienstleister.</p>
</div>

<div class="mb-6 space-y-3">
    <?php if ($providers === []): ?>
        <p class="rounded-lg border border-slate-200 bg-white py-8 text-center text-sm text-slate-500 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-400">Noch keine Prüfdienstleister angelegt.</p>
    <?php endif; ?>
    <?php foreach ($providers as $provider): ?>
        <div id="dienstleister-<?= e($provider->id) ?>" class="rounded-lg border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900 <?= $provider->isActive ? '' : 'opacity-70' ?>">
            <?php if ($editId === $provider->id): ?>
                <form method="post" action="/einstellungen/pruefungen/dienstleister/<?= e($provider->id) ?>">
                    <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                    <?php $fields($provider); ?>
                    <div class="mt-3 flex flex-wrap items-center justify-between gap-2">
                        <label class="flex items-center gap-2 text-sm text-slate-700 dark:text-slate-300"><input type="checkbox" name="is_active" value="1" <?= $provider->isActive ? 'checked' : '' ?>> Aktiv</label>
                        <div class="flex items-center gap-3">
                            <a href="/einstellungen/pruefungen/dienstleister" class="text-sm text-slate-500 hover:underline dark:text-slate-400">Abbrechen</a>
                            <button type="submit" class="rounded-md bg-brand-600 px-3 py-1.5 text-sm font-medium text-white hover:bg-brand-700">Speichern</button>
                        </div>
                    </div>
                </form>
            <?php else: ?>
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="text-sm">
                        <p class="font-medium text-slate-800 dark:text-slate-200"><?= e($provider->name) ?><?= $provider->isActive ? '' : ' (deaktiviert)' ?></p>
                        <p class="text-xs text-slate-500 dark:text-slate-400">
                            <?= e(implode(' · ', array_filter([$provider->contactPerson, $provider->addressLine(), $provider->phone, $provider->email], static fn ($v) => $v !== null && $v !== ''))) ?>
                        </p>
                        <?php if ($provider->inspectionTypeIds !== []): ?>
                            <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Prüfungen: <?= e(implode(', ', array_filter(array_map(static fn ($id) => $typeNames[$id] ?? null, $provider->inspectionTypeIds)))) ?></p>
                        <?php endif; ?>
                    </div>
                    <div class="flex items-center gap-3 text-xs">
                        <a href="?bearbeiten=<?= e($provider->id) ?>#dienstleister-<?= e($provider->id) ?>" class="font-medium text-brand-700 hover:underline dark:text-brand-400">Bearbeiten</a>
                        <form method="post" action="/einstellungen/pruefungen/dienstleister/<?= e($provider->id) ?>/loeschen" data-confirm-key="inspections.config.delete" data-confirm="Prüfdienstleister „<?= e($provider->name) ?>“ löschen? Hat er bereits geprüft, wird er nur deaktiviert." data-confirm-style="danger">
                            <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                            <button type="submit" class="font-medium text-red-600 hover:underline dark:text-red-400">Löschen</button>
                        </form>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    <?php endforeach; ?>
</div>

<div class="rounded-lg border border-dashed border-slate-300 bg-white p-4 dark:border-slate-700 dark:bg-slate-900">
    <h2 class="mb-3 text-sm font-semibold text-slate-700 dark:text-slate-300">Neuer Prüfdienstleister</h2>
    <form method="post" action="/einstellungen/pruefungen/dienstleister">
        <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
        <?php $fields(null); ?>
        <div class="mt-3 text-right"><button type="submit" class="rounded-md bg-brand-600 px-3 py-1.5 text-sm font-medium text-white hover:bg-brand-700">Prüfdienstleister anlegen</button></div>
    </form>
</div>
