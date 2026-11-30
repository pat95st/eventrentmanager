<?php

declare(strict_types=1);

namespace App\Domain\Inspection;

use DateTimeImmutable;

/**
 * Decides whether a unit may be issued with regard to one inspection type:
 *  - a failed inspection blocks if the type says so (on_fail_block),
 *    otherwise it is handled like an expired one;
 *  - without interval there is no due date and therefore no block on expiry;
 *  - missing, expired or expiring before the end of the rental ($until)
 *    follows the policy of the type (allow / warn / block).
 */
final class InspectionGate
{
    public const NONE = 'none';
    public const WARN = 'warn';
    public const BLOCK = 'block';

    /** @return array{issue: ?UnitInspectionIssue, gate: string} */
    public static function evaluate(
        InspectionType $type,
        ?Inspection $latest,
        ?int $effectiveIntervalMonths,
        DateTimeImmutable $today,
        ?DateTimeImmutable $until = null,
    ): array {
        $today = $today->setTime(0, 0);
        if ($latest !== null && !$latest->passed) {
            return [
                'issue' => UnitInspectionIssue::Failed,
                'gate' => $type->onFailBlock ? self::BLOCK : self::policyGate($type->onExpired),
            ];
        }
        if ($effectiveIntervalMonths === null && $latest?->intervalMonths === null) {
            return ['issue' => null, 'gate' => self::NONE];
        }
        if ($latest === null) {
            return ['issue' => UnitInspectionIssue::Missing, 'gate' => self::policyGate($type->onExpired)];
        }
        $validUntil = $latest->validUntil();
        if ($validUntil === null) {
            return ['issue' => null, 'gate' => self::NONE];
        }
        if ($validUntil < $today) {
            return ['issue' => UnitInspectionIssue::Expired, 'gate' => self::policyGate($type->onExpired)];
        }
        if ($until !== null && $validUntil < $until->setTime(0, 0)) {
            return ['issue' => UnitInspectionIssue::ExpiresDuring, 'gate' => self::policyGate($type->onExpired)];
        }

        return ['issue' => null, 'gate' => self::NONE];
    }

    private static function policyGate(ExpiredPolicy $policy): string
    {
        return match ($policy) {
            ExpiredPolicy::Allow => self::NONE,
            ExpiredPolicy::Warn => self::WARN,
            ExpiredPolicy::Block => self::BLOCK,
        };
    }
}
