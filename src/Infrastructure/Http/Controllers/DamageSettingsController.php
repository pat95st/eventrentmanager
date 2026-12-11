<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Controllers;

use App\Application\Command\CommandBus;
use App\Application\Damage\Command\UpdateDamageSettings;
use App\Application\Deposit\Command\UpdateDepositSettings;
use App\Domain\Deposit\DepositSettingsRepositoryInterface;
use App\Domain\Damage\DamageSettings;
use App\Domain\Damage\DamageSettingsRepositoryInterface;
use App\Domain\Exception\ValidationException;
use App\Infrastructure\Http\Flash;
use App\Infrastructure\Http\Request;
use App\Infrastructure\Http\Response;
use App\Infrastructure\Http\View;

/** Settings › Kautionen & Schäden (damages: migration 192, deposits: migration 194). */
final class DamageSettingsController
{
    public function __construct(
        private readonly CommandBus $commands,
        private readonly DamageSettingsRepositoryInterface $settings,
        private readonly ?DepositSettingsRepositoryInterface $depositSettings = null,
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
            accessoryReturnDays: $request->input('accessory_return_days'),
        );
        try {
            $this->commands->dispatch($command);
        } catch (ValidationException $e) {
            $this->render(new DamageSettings($command->invoiceTaxable, $command->notTaxableNote, $command->blockUnitDefault, $this->settings->get()->accessoryReturnDays), $e->errors());

            return;
        }
        Flash::success('Die Einstellungen wurden gespeichert.');
        Response::redirect('/einstellungen/kautionen-schaeden');
    }

    public function updateDeposits(Request $request): void
    {
        $rule = static fn (string $prefix): array => [
            'required' => $request->input($prefix . '_required') === '1',
            'fixed_amount' => $request->input($prefix . '_fixed_amount'),
            'rounding' => $request->input($prefix . '_rounding'),
            'min_amount' => $request->input($prefix . '_min_amount'),
            'max_amount' => $request->input($prefix . '_max_amount'),
        ];
        try {
            $this->commands->dispatch(new UpdateDepositSettings(
                enabled: $request->input('enabled') === '1',
                issuePolicy: (string) $request->input('issue_policy', 'warn'),
                private: $rule('private'),
                business: $rule('business'),
                documentNote: $request->input('document_note'),
                refundHint: $request->input('refund_hint'),
            ));
        } catch (ValidationException $e) {
            $old = [];
            foreach (['enabled', 'issue_policy', 'document_note', 'refund_hint'] as $key) {
                $old[$key] = (string) $request->input($key, '');
            }
            foreach (['private', 'business'] as $prefix) {
                foreach (['required', 'fixed_amount', 'rounding', 'min_amount', 'max_amount'] as $key) {
                    $old[$prefix . '_' . $key] = (string) $request->input($prefix . '_' . $key, '');
                }
            }
            $this->render($this->settings->get(), [], $e->errors(), $old);

            return;
        }
        Flash::success('Die Kautions-Einstellungen wurden gespeichert.');
        Response::redirect('/einstellungen/kautionen-schaeden#kautionen');
    }

    /**
     * @param array<string, string> $errors
     * @param array<string, string> $depositErrors
     * @param array<string, mixed>|null $depositOld raw input after a validation error
     */
    private function render(DamageSettings $settings, array $errors, array $depositErrors = [], ?array $depositOld = null): void
    {
        echo View::page('settings/damages', [
            'settings' => $settings,
            'errors' => $errors,
            'depositSettings' => $this->depositSettings?->get(),
            'depositErrors' => $depositErrors,
            'depositOld' => $depositOld,
        ], activeNav: 'settings-kautionen-schaeden', title: 'Kautionen & Schäden');
    }
}
