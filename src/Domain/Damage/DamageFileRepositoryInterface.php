<?php

declare(strict_types=1);

namespace App\Domain\Damage;

interface DamageFileRepositoryInterface
{
    public function add(DamageFile $file): void;

    public function findById(string $id): ?DamageFile;

    /** @return DamageFile[] in upload order */
    public function findByDamage(string $damageId): array;

    public function delete(string $id): void;
}
