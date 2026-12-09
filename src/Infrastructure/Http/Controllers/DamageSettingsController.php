<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Controllers;

use App\Application\Command\CommandBus;
use App\Application\Damage\Command\UpdateDamageSettings;
use App\Domain\Damage\DamageSettings;
use App\Domain\Damage\DamageSettingsRepositoryInterface;
use App\Domain\Exception\ValidationException;
use App\Infrastructure\Http\Flash;
use App\Infrastructure\Http\Request;
use App\Infrastructure\Http\Response;
use App\Infrastructure\Http\View;

/** Settings › Kautionen & Schäden (migration 192). */
final class DamageSettingsController
{
    public function __construct(
        private readonly CommandBus $commands,
        private readonly DamageSettingsRepositoryInterface $settings,
    ) {
    }

    public function edit(Request $request): void
    {
        $this->render($this->settings->get(), []);
    }

    public function update(Request $request): void
    {
        $command = new UpdateDamageSettings(
            invoiceTaxable: $request->input('invoice_taxable') === '1',
            notTaxableNote: $request->input('not_taxable_note'),
            blockUnitDefault: $request->input('block_unit_default') === '1',
        );
        try {
            $this->commands->dispatch($command);
        } catch (ValidationException $e) {
            $this->render(new DamageSettings($command->invoiceTaxable, $command->notTaxableNote, $command->blockUnitDefault), $e->errors());

            return;
        }
        Flash::success('Die Einstellungen wurden gespeichert.');
        Response::redirect('/einstellungen/kautionen-schaeden');
    }

    /** @param array<string, string> $errors */
    private function render(DamageSettings $settings, array $errors): void
    {
        echo View::page('settings/damages', [
            'settings' => $settings,
            'errors' => $errors,
        ], activeNav: 'settings-kautionen-schaeden', title: 'Kautionen & Schäden');
    }
}
