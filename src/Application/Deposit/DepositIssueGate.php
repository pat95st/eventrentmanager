<?php

declare(strict_types=1);

namespace App\Application\Deposit;

use App\Domain\Deposit\DepositIssuePolicy;
use App\Domain\Deposit\DepositSettingsRepositoryInterface;
use App\Domain\Deposit\Money;
use App\Domain\Exception\ValidationException;
use App\Domain\Rental\Rental;

/**
 * Deposits at issue (migration 193): with the policy "block" no material can
 * be issued while the required deposit is not fully secured. "warn" only
 * shows a banner on the issue checklist (see warning()).
 */
final class DepositIssueGate
{
    public function __construct(
        private readonly DepositSettingsRepositoryInterface $settings,
        private readonly DepositService $service,
    ) {
    }

    /** @throws ValidationException */
    public function assertIssuable(Rental $rental): void
    {
        $settings = $this->settings->get();
        if (!$settings->enabled || $settings->issuePolicy !== DepositIssuePolicy::Block) {
            return;
        }
        $overview = $this->service->overview($rental);
        if ($overview->isMissing()) {
            throw new ValidationException([
                'inventoryNumberId' => 'Vor der Ausgabe muss die Kaution hinterlegt werden (noch offen: ' . Money::format($overview->outstandingCents()) . ').',
            ]);
        }
    }

    /** Banner text for the issue checklist, null when nothing is missing or the policy is "allow". */
    public function warning(Rental $rental): ?string
    {
        $settings = $this->settings->get();
        if (!$settings->enabled || $settings->issuePolicy === DepositIssuePolicy::Allow) {
            return null;
        }
        $overview = $this->service->overview($rental);
        if (!$overview->isMissing()) {
            return null;
        }

        return 'Kaution noch nicht vollständig hinterlegt: ' . $overview->formattedSecured() . ' von ' . $overview->formattedRequired() . ' (offen: ' . $overview->formattedOutstanding() . ').'
            . ($settings->issuePolicy === DepositIssuePolicy::Block ? ' Material kann erst nach Hinterlegung ausgegeben werden.' : '');
    }
}
