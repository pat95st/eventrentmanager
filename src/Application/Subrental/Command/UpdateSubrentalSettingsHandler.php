<?php

declare(strict_types=1);

namespace App\Application\Subrental\Command;

use App\Application\Command\CommandHandlerInterface;
use App\Application\Command\CommandInterface;
use App\Domain\Exception\ValidationException;
use App\Domain\Subrental\SubrentalSettings;
use App\Domain\Subrental\SubrentalSettingsRepositoryInterface;

final class UpdateSubrentalSettingsHandler implements CommandHandlerInterface
{
    public function __construct(private readonly SubrentalSettingsRepositoryInterface $settings)
    {
    }

    public function handle(CommandInterface $command): mixed
    {
        assert($command instanceof UpdateSubrentalSettings);
        $days = filter_var(trim($command->reminderDaysBefore), FILTER_VALIDATE_INT);
        if ($days === false || $days < 0 || $days > 60) {
            throw new ValidationException(['reminderDaysBefore' => 'Bitte eine Vorlaufzeit zwischen 0 und 60 Tagen angeben.']);
        }
        $this->settings->save(new SubrentalSettings($days, $command->pushEnabled));

        return null;
    }
}
