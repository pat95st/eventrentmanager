<?php

declare(strict_types=1);

namespace App\Domain\RoutineMaintenance;

use DateTimeImmutable;

/** Daily e-mail digest of due routine maintenances and time of the last check. */
final class RoutineMaintenanceSettings
{
    /**
     * @param string[] $digestUserIds
     * @param string[] $digestEmails
     */
    public function __construct(
        public bool $digestEnabled,
        public array $digestUserIds,
        public array $digestEmails,
        public ?DateTimeImmutable $digestLastSentOn,
        public ?DateTimeImmutable $lastCheckAt,
    ) {
    }

    public function digestDue(DateTimeImmutable $today): bool
    {
        return $this->digestEnabled
            && ($this->digestLastSentOn === null || $this->digestLastSentOn->format('Y-m-d') !== $today->format('Y-m-d'));
    }
}
