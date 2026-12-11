<?php

declare(strict_types=1);

namespace App\Application\InventoryCount\Command;

use App\Application\Command\CommandHandlerInterface;
use App\Application\Command\CommandInterface;
use App\Domain\Exception\ValidationException;
use App\Domain\InventoryCount\InventoryCountRepositoryInterface;

final class UpdateInventoryCountSettingsHandler implements CommandHandlerInterface
{
    use ParsesNotSeenMonths;

    public function __construct(private readonly InventoryCountRepositoryInterface $counts)
    {
    }

    public function handle(CommandInterface $command): mixed
    {
        assert($command instanceof UpdateInventoryCountSettings);

        $months = $this->parseNotSeenMonths($command->defaultNotSeenMonths)
            ?? throw new ValidationException(['not_seen_months' => 'Bitte eine Anzahl Monate zwischen 1 und 120 angeben.']);
        $this->counts->saveDefaultNotSeenMonths($months);

        return null;
    }
}
