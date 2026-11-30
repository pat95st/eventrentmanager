<?php

declare(strict_types=1);

namespace App\Domain\Inspection;

use DateTimeImmutable;

/** Optional weekly e-mail digest of inspections that are due soon. */
final class InspectionSettings
{
    /**
     * @param string[] $digestUserIds
     * @param string[] $digestEmails
     */
    public function __construct(
        public bool $digestEnabled,
        public int $digestWeekday, // 1 = Monday … 7 = Sunday
        public array $digestUserIds,
        public array $digestEmails,
        public ?DateTimeImmutable $digestLastSentOn,
    ) {
    }

    /** Whether the digest is due on $today (right weekday, not yet sent today). */
    public function digestDue(DateTimeImmutable $today): bool
    {
        return $this->digestEnabled
            && (int) $today->format('N') === $this->digestWeekday
            && ($this->digestLastSentOn === null || $this->digestLastSentOn->format('Y-m-d') !== $today->format('Y-m-d'));
    }
}
