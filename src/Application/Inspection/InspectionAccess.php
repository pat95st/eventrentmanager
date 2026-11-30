<?php

declare(strict_types=1);

namespace App\Application\Inspection;

use App\Domain\Inspection\InspectionRightRepositoryInterface;
use App\Domain\Inspection\InspectionType;
use App\Domain\User\Permission;
use App\Domain\User\User;
use DateTimeImmutable;

/**
 * Who may do what with inspections:
 *  - view: permission "Prüfungen" or "Artikelverwaltung" (administrators always);
 *  - record a type: one of its inspection rights (valid on the day), or for
 *    types without rights "Prüfungen"/"Artikelverwaltung";
 *  - edit/delete recorded inspections: "Artikelverwaltung";
 *  - release blocked units: administrators only.
 */
final class InspectionAccess
{
    /** @var array<string, array<string, ?DateTimeImmutable>> */
    private array $rightsCache = [];

    public function __construct(private readonly InspectionRightRepositoryInterface $rights)
    {
    }

    public function canView(?User $user): bool
    {
        return $user !== null && ($user->has(Permission::Pruefungen) || $user->has(Permission::Artikelverwaltung));
    }

    public function canManage(?User $user): bool
    {
        return $user !== null && $user->has(Permission::Artikelverwaltung);
    }

    public function canRelease(?User $user): bool
    {
        return $user !== null && $user->isAdministrator();
    }

    public function canRecord(?User $user, InspectionType $type, DateTimeImmutable $today = new DateTimeImmutable('today')): bool
    {
        if ($user === null) {
            return false;
        }
        if ($user->isAdministrator()) {
            return true;
        }
        if ($type->rightIds === []) {
            return $this->canView($user);
        }

        return self::holdsAnyRight($this->rightsOf($user->id), $type->rightIds, $today);
    }

    /**
     * @param array<string, ?DateTimeImmutable> $userRights right id => valid until
     * @param string[] $requiredRightIds
     */
    public static function holdsAnyRight(array $userRights, array $requiredRightIds, DateTimeImmutable $today): bool
    {
        $today = $today->setTime(0, 0);
        foreach ($requiredRightIds as $rightId) {
            if (!array_key_exists($rightId, $userRights)) {
                continue;
            }
            $validUntil = $userRights[$rightId];
            if ($validUntil === null || $validUntil >= $today) {
                return true;
            }
        }

        return false;
    }

    /** @return array<string, ?DateTimeImmutable> */
    public function rightsOf(string $userId): array
    {
        return $this->rightsCache[$userId] ??= $this->rights->forUser($userId);
    }
}
