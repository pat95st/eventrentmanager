<?php

declare(strict_types=1);

namespace App\Application\Costing\Command;

use App\Application\Command\CommandHandlerInterface;
use App\Application\Command\CommandInterface;
use App\Domain\Costing\CostingSettings;
use App\Domain\Costing\CostingSettingsRepositoryInterface;
use App\Domain\Costing\CostRates;
use App\Domain\Costing\ExtraCostCategory;
use App\Domain\Costing\RentalExtraCost;
use App\Domain\Costing\RentalExtraCostRepositoryInterface;
use App\Domain\Costing\UserCostRate;
use App\Domain\Costing\UserCostRateRepositoryInterface;
use App\Domain\Costing\WorkTimeEntry;
use App\Domain\Costing\WorkTimeEntryRepositoryInterface;
use App\Domain\Costing\WorkTimeUnit;
use App\Domain\Exception\NotFoundException;
use App\Domain\Exception\ValidationException;
use App\Domain\Receipt\ReceiptRepositoryInterface;
use App\Domain\Rental\RentalRepositoryInterface;
use App\Domain\Technician\RentalTechnicianRepositoryInterface;
use App\Domain\Technician\RentalTechnicianStatus;
use App\Shared\AmountInput;
use App\Shared\Uuid;
use DateTimeImmutable;

/**
 * Internal costs of events (migration 203): global and individual cost
 * rates, work time of technicians and manually entered extra costs. Who may
 * do what is checked by the controllers (technicians only their own work
 * time, everything else administrators only).
 */
final class CostingCommandHandler implements CommandHandlerInterface
{
    private const MAX_RATE = 99999.99;
    private const MAX_EXTRA_COST = 9999999.99;

    public function __construct(
        private readonly CostingSettingsRepositoryInterface $settings,
        private readonly UserCostRateRepositoryInterface $rates,
        private readonly WorkTimeEntryRepositoryInterface $workTimes,
        private readonly RentalExtraCostRepositoryInterface $extraCosts,
        private readonly RentalRepositoryInterface $rentals,
        private readonly RentalTechnicianRepositoryInterface $technicians,
        private readonly ?ReceiptRepositoryInterface $receipts = null,
    ) {
    }

    public function handle(CommandInterface $command): mixed
    {
        return match (true) {
            $command instanceof SaveCostingSettings => $this->saveSettings($command),
            $command instanceof SaveUserCostRate => $this->saveUserRate($command),
            $command instanceof RecordWorkTime => $this->recordWorkTime($command),
            $command instanceof DeleteWorkTime => $this->deleteWorkTime($command),
            $command instanceof AddRentalExtraCost => $this->addExtraCost($command),
            $command instanceof DeleteRentalExtraCost => $this->deleteExtraCost($command),
            default => throw new \InvalidArgumentException('Unsupported command ' . $command::class),
        };
    }

    private function saveSettings(SaveCostingSettings $command): mixed
    {
        $errors = [];
        $hourly = $this->rate($command->defaultHourlyRate, 'default_hourly_rate', $errors);
        $daily = $this->rate($command->defaultDailyRate, 'default_daily_rate', $errors);
        $hours = str_replace(',', '.', trim($command->standardHoursPerDay));
        if (!is_numeric($hours) || (float) $hours <= 0 || (float) $hours > CostingSettings::MAX_HOURS_PER_DAY) {
            $errors['standard_hours_per_day'] = 'Bitte eine Stundenzahl zwischen 0,5 und 24 angeben.';
        }
        $months = $this->wholeNumber($command->profitabilityMonths, 1, 120, 'profitability_months', 'Bitte einen Zeitraum zwischen 1 und 120 Monaten angeben.', $errors);
        $payback = $this->wholeNumber($command->buyPaybackMonths, 1, 240, 'buy_payback_months', 'Bitte eine Anzahl zwischen 1 und 240 Monaten angeben.', $errors);
        $sell = $this->percent($command->sellThresholdPercent, 'sell_threshold_percent', $errors);
        $buy = $this->percent($command->buyThresholdPercent, 'buy_threshold_percent', $errors);
        if ($sell !== null && $buy !== null && (float) $sell >= (float) $buy) {
            $errors['buy_threshold_percent'] = 'Die Schwelle für Kaufkandidaten muss über der für Verkaufskandidaten liegen.';
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }
        $this->settings->save(new CostingSettings(
            $hourly,
            $daily,
            number_format((float) $hours, 2, '.', ''),
            (int) $months,
            (string) $sell,
            (string) $buy,
            (int) $payback,
        ));

        return null;
    }

    private function saveUserRate(SaveUserCostRate $command): mixed
    {
        $errors = [];
        $hourly = $this->rate($command->hourlyRate, 'cost_hourly_rate', $errors);
        $daily = $this->rate($command->dailyRate, 'cost_daily_rate', $errors);
        if ($errors !== []) {
            throw new ValidationException($errors);
        }
        $this->rates->save(new UserCostRate($command->userId, $hourly, $daily));

        return null;
    }

    private function recordWorkTime(RecordWorkTime $command): string
    {
        $rental = $this->rentals->findById($command->rentalId) ?? throw new NotFoundException('Die Veranstaltung wurde nicht gefunden.');
        $assignment = $this->technicians->findByRentalAndUser($rental->id, $command->userId);

        $errors = [];
        if ($assignment === null || !in_array($assignment->status, [RentalTechnicianStatus::Confirmed, RentalTechnicianStatus::Assigned], true)) {
            $errors['user_id'] = 'Arbeitszeit kann nur für bestätigte oder eingeplante Techniker der Veranstaltung erfasst werden.';
        }
        $unit = WorkTimeUnit::tryFrom($command->unit);
        if ($unit === null) {
            $errors['unit'] = 'Bitte Stunden oder Tage wählen.';
        }
        $quantity = str_replace(',', '.', trim($command->quantity));
        $max = $unit === WorkTimeUnit::Day ? WorkTimeEntry::MAX_DAYS : WorkTimeEntry::MAX_HOURS;
        if (!is_numeric($quantity) || (float) $quantity <= 0 || (float) $quantity > $max) {
            $errors['quantity'] = 'Bitte eine Menge größer als 0 angeben.';
        } elseif (round((float) $quantity * 4) != (float) $quantity * 4) {
            $errors['quantity'] = 'Bitte in Viertelschritten angeben (z. B. 7,25 oder 0,5).';
        }
        $workDate = null;
        if (trim($command->workDate) !== '') {
            $workDate = DateTimeImmutable::createFromFormat('!Y-m-d', trim($command->workDate)) ?: null;
            if ($workDate === null) {
                $errors['work_date'] = 'Bitte ein gültiges Datum angeben.';
            }
        }
        $note = trim($command->note);
        if (mb_strlen($note) > 255) {
            $errors['note'] = 'Der Hinweis darf höchstens 255 Zeichen lang sein.';
        }
        if ($errors !== [] || $unit === null) {
            throw new ValidationException($errors);
        }

        // Snapshot of the rate at the time of saving (null if no rate is known yet).
        $rate = CostRates::resolve($this->rates->find($command->userId), $this->settings->get())->perUnit($unit);

        $entry = new WorkTimeEntry(
            id: Uuid::v4(),
            rentalId: $rental->id,
            userId: $command->userId,
            workDate: $workDate,
            unit: $unit,
            quantity: number_format((float) $quantity, 2, '.', ''),
            rate: $rate !== null ? number_format($rate, 2, '.', '') : null,
            note: $note !== '' ? $note : null,
            createdByUserId: $command->actingUserId,
            createdAt: new DateTimeImmutable(),
        );
        $this->workTimes->save($entry);

        return $entry->id;
    }

    private function deleteWorkTime(DeleteWorkTime $command): mixed
    {
        if ($this->workTimes->findById($command->id) === null) {
            throw new NotFoundException('Der Zeiteintrag wurde nicht gefunden.');
        }
        $this->workTimes->delete($command->id);

        return null;
    }

    private function addExtraCost(AddRentalExtraCost $command): string
    {
        $rental = $this->rentals->findById($command->rentalId) ?? throw new NotFoundException('Die Veranstaltung wurde nicht gefunden.');

        $errors = [];
        $category = ExtraCostCategory::tryFrom($command->category);
        if ($category === null) {
            $errors['category'] = 'Bitte eine Kategorie wählen.';
        }
        $label = trim($command->label);
        if ($label === '' || mb_strlen($label) > 255) {
            $errors['label'] = 'Bitte eine Bezeichnung (höchstens 255 Zeichen) angeben.';
        }
        $amount = null;
        try {
            $amount = AmountInput::normalize($command->amount, self::MAX_EXTRA_COST);
        } catch (\InvalidArgumentException) {
        }
        if ($amount === null || (float) $amount <= 0) {
            $errors['amount'] = 'Bitte einen Betrag größer als 0 angeben.';
        }
        $receiptId = trim($command->receiptId);
        if ($receiptId !== '' && $this->receipts !== null && $this->receipts->findById($receiptId) === null) {
            $errors['receipt_id'] = 'Der Beleg wurde nicht gefunden.';
        }
        if ($errors !== [] || $category === null || $amount === null) {
            throw new ValidationException($errors);
        }

        $cost = new RentalExtraCost(Uuid::v4(), $rental->id, $category, $label, $amount, $receiptId !== '' ? $receiptId : null, new DateTimeImmutable());
        $this->extraCosts->save($cost);

        return $cost->id;
    }

    private function deleteExtraCost(DeleteRentalExtraCost $command): mixed
    {
        if ($this->extraCosts->findById($command->id) === null) {
            throw new NotFoundException('Die Kosten wurden nicht gefunden.');
        }
        $this->extraCosts->delete($command->id);

        return null;
    }

    /** @param array<string, string> $errors */
    private function rate(string $input, string $field, array &$errors): ?string
    {
        try {
            return AmountInput::normalize($input, self::MAX_RATE);
        } catch (\InvalidArgumentException) {
            $errors[$field] = 'Bitte einen gültigen Betrag (0 oder mehr) angeben.';

            return null;
        }
    }

    /** @param array<string, string> $errors */
    private function wholeNumber(string $value, int $min, int $max, string $field, string $message, array &$errors): ?int
    {
        $value = trim($value);
        if (!ctype_digit($value) || (int) $value < $min || (int) $value > $max) {
            $errors[$field] = $message;

            return null;
        }

        return (int) $value;
    }

    /** @param array<string, string> $errors */
    private function percent(string $value, string $field, array &$errors): ?string
    {
        $value = str_replace(',', '.', trim($value));
        if (!is_numeric($value) || (float) $value < 0 || (float) $value > 100) {
            $errors[$field] = 'Bitte einen Wert zwischen 0 und 100 % angeben.';

            return null;
        }

        return number_format((float) $value, 2, '.', '');
    }

}
