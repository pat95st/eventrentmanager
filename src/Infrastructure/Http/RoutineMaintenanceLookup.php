<?php

declare(strict_types=1);

namespace App\Infrastructure\Http;

use App\Application\RoutineMaintenance\RoutineMaintenanceService;
use App\Application\RoutineMaintenance\UnitMaintenanceState;
use App\Domain\InventoryNumber\InventoryNumber;
use App\Domain\RoutineMaintenance\CounterReading;
use App\Domain\RoutineMaintenance\HourCounter;
use App\Domain\RoutineMaintenance\RoutineMaintenanceConfigRepositoryInterface;

/**
 * Access of existing views (return checklist, unit and article page,
 * dashboard) to routine maintenance (migration 208), like DamageLookup;
 * set in bootstrap.php. Without the service everything is empty.
 */
final class RoutineMaintenanceLookup
{
    private static ?RoutineMaintenanceService $service = null;
    private static ?RoutineMaintenanceConfigRepositoryInterface $config = null;

    public static function set(RoutineMaintenanceService $service, RoutineMaintenanceConfigRepositoryInterface $config): void
    {
        self::$service = $service;
        self::$config = $config;
    }

    public static function isAvailable(): bool
    {
        return self::$service !== null;
    }

    /** @return HourCounter[] counters to read at the return of the unit */
    public static function countersForUnit(InventoryNumber $unit): array
    {
        return self::$service?->countersForUnit($unit) ?? [];
    }

    /** @return array<string, ?CounterReading> */
    public static function latestReadings(InventoryNumber $unit): array
    {
        return self::$service?->latestReadings($unit) ?? [];
    }

    /** @return UnitMaintenanceState[] */
    public static function statesForUnit(InventoryNumber $unit): array
    {
        return self::$service?->statesForUnit($unit) ?? [];
    }

    /** Number of templates and hour counters of an article (article page). @return array{templates: int, counters: int} */
    public static function articleSummary(string $articleId): array
    {
        if (self::$config === null) {
            return ['templates' => 0, 'counters' => 0];
        }

        return [
            'templates' => count(self::$config->assignmentsForArticle($articleId)),
            'counters' => count(self::$config->countersForArticle($articleId)),
        ];
    }

    /**
     * Routine maintenance an RMA was created for (RMA page): template name,
     * watched counter and whether the counter is reset on completion.
     *
     * @return array{templateName: string, counter: ?HourCounter, resetCounter: bool, completed: bool, triggerSummary: string}|null
     */
    public static function forRma(string $rmaId): ?array
    {
        $link = self::$service?->linkForRma($rmaId);
        $template = $link !== null ? self::$config?->findTemplate($link->templateId) : null;
        if ($link === null || $template === null) {
            return null;
        }

        return [
            'templateName' => $template->name,
            'counter' => self::$service?->counterForRma($rmaId),
            'resetCounter' => $template->resetCounter,
            'completed' => $link->completedAt !== null,
            'triggerSummary' => $link->triggerSummary,
        ];
    }

    /**
     * Due, in progress and due soon maintenances of all units (dashboard).
     *
     * @return list<array{inventoryNumberId: string, number: string, articleId: string, articleLabel: string, state: UnitMaintenanceState}>
     */
    public static function attention(): array
    {
        return self::$service?->overview() ?? [];
    }
}
