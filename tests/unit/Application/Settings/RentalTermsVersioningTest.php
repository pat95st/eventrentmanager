<?php

declare(strict_types=1);

namespace Tests\Unit\Application\Settings;

use App\Application\Settings\RentalTermsVersioning;
use App\Domain\Settings\RentalTermsVersion;
use App\Domain\Settings\RentalTermsVersionRepositoryInterface;
use Codeception\Test\Unit;

final class RentalTermsVersioningTest extends Unit
{
    public function testEmptyTermsCreateNoVersion(): void
    {
        $repository = $this->repository();
        $versioning = new RentalTermsVersioning($repository);

        self::assertNull($versioning->record(null));
        self::assertNull($versioning->record("  \n"));
        self::assertSame([], $repository->all());
    }

    public function testCreatesVersionOnlyWhenTextChanges(): void
    {
        $repository = $this->repository();
        $versioning = new RentalTermsVersioning($repository);

        $first = $versioning->record('§1 Miete');
        $same = $versioning->record('§1 Miete');
        $second = $versioning->record('§1 Miete, §2 Haftung');

        self::assertNotNull($first);
        self::assertNotNull($second);
        self::assertSame(1, $first->versionNumber);
        self::assertSame($first->id, $same?->id);
        self::assertSame(2, $second->versionNumber);
        self::assertCount(2, $repository->all());
        self::assertSame($second->id, $repository->latest()?->id);
    }

    private function repository(): RentalTermsVersionRepositoryInterface
    {
        return new class implements RentalTermsVersionRepositoryInterface {
            /** @var RentalTermsVersion[] */
            private array $versions = [];

            public function add(RentalTermsVersion $version): void
            {
                array_unshift($this->versions, $version);
            }

            public function findById(string $id): ?RentalTermsVersion
            {
                foreach ($this->versions as $version) {
                    if ($version->id === $id) {
                        return $version;
                    }
                }

                return null;
            }

            public function latest(): ?RentalTermsVersion
            {
                return $this->versions[0] ?? null;
            }

            public function all(): array
            {
                return $this->versions;
            }
        };
    }
}
