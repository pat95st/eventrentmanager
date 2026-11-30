<?php

declare(strict_types=1);

namespace App\Application\ElectricalInspection\Command;

use App\Application\Command\CommandHandlerInterface;
use App\Application\Command\CommandInterface;
use App\Application\Inspection\InspectionService;
use App\Application\Inspection\RecordInspectionInput;
use App\Domain\Exception\NotFoundException;
use App\Domain\Exception\ValidationException;
use App\Domain\Inspection\InspectionType;
use App\Domain\Inspection\InspectionTypeRepositoryInterface;

/**
 * Deprecated entry point (POST /api/v1/inventory-numbers/{id}/electrical-inspections):
 * records an inspection of the shipped type "Elektroprüfung" by mapping the
 * former measurement fields to the fields with the matching legacy key.
 */
final class CreateElectricalInspectionHandler implements CommandHandlerInterface
{
    private const ALLOWED_VALIDITY_YEARS = [1, 2];

    public function __construct(
        private readonly InspectionService $inspections,
        private readonly InspectionTypeRepositoryInterface $types,
    ) {
    }

    public function handle(CommandInterface $command): string
    {
        assert($command instanceof CreateElectricalInspection);

        $type = $this->types->findBySystemKey(InspectionType::SYSTEM_ELECTRICAL)
            ?? throw new NotFoundException('Der Prüfungstyp „Elektroprüfung“ ist nicht vorhanden.');

        $validityYears = filter_var($command->validityYears, FILTER_VALIDATE_INT);
        if ($validityYears === false || !in_array($validityYears, self::ALLOWED_VALIDITY_YEARS, true)) {
            throw new ValidationException(['validityYears' => 'Bitte eine gültige Gültigkeitsdauer wählen (1 oder 2 Jahre).']);
        }

        $legacy = [
            'protective_conductor_resistance_ohm' => $command->protectiveConductorResistanceOhm,
            'insulation_resistance_mohm' => $command->insulationResistanceMohm,
            'protective_conductor_current_ma' => $command->protectiveConductorCurrentMa,
            'touch_current_ma' => $command->touchCurrentMa,
        ];
        $values = [];
        foreach ($type->activeFields() as $field) {
            if ($field->legacyKey !== null && array_key_exists($field->legacyKey, $legacy)) {
                $values[$field->id] = $legacy[$field->legacyKey];
            } elseif ($field->isRequired && $field->expectedBool !== null) {
                // The former format has no yes/no checks: take the passed flag for them.
                $values[$field->id] = $command->passed === $field->expectedBool ? '1' : '0';
            }
        }

        return $this->inspections->record(new RecordInspectionInput(
            inventoryNumberId: $command->inventoryNumberId,
            inspectionTypeId: $type->id,
            inspectedAt: $command->inspectedAt,
            intervalMonths: (string) ($validityYears * 12),
            passed: $command->passed,
            overrideReason: $command->passed ? 'Über die veraltete Schnittstelle /electrical-inspections als bestanden gemeldet.' : null,
            providerId: null,
            inspectorName: $command->inspector,
            notes: $command->notes,
            values: $values,
        ), null);
    }
}
