<?php

declare(strict_types=1);

namespace App\Application\Damage\Command;

use App\Application\Command\CommandHandlerInterface;
use App\Application\Command\CommandInterface;
use App\Domain\Damage\DamageSettings;
use App\Domain\Damage\DamageSettingsRepositoryInterface;
use App\Domain\Exception\ValidationException;

final class UpdateDamageSettingsHandler implements CommandHandlerInterface
{
    use ParsesDamageInput;

    public function __construct(private readonly DamageSettingsRepositoryInterface $settings)
    {
    }

    public function handle(CommandInterface $command): mixed
    {
        assert($command instanceof UpdateDamageSettings);

        $note = $this->nullIfBlank($command->notTaxableNote);
        if ($note !== null && mb_strlen($note) > 500) {
            throw new ValidationException(['not_taxable_note' => 'Der Hinweistext darf höchstens 500 Zeichen lang sein.']);
        }
        $this->settings->save(new DamageSettings(
            invoiceTaxable: $command->invoiceTaxable,
            notTaxableNote: $note,
            blockUnitDefault: $command->blockUnitDefault,
        ));

        return null;
    }
}
