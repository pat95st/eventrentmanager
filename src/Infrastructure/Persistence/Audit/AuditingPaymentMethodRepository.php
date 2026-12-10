<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Audit;

use App\Application\Audit\AuditLogger;
use App\Domain\Audit\AuditEntityType;
use App\Domain\Settings\PaymentMethod;
use App\Domain\Settings\PaymentMethodRepositoryInterface;
use PDO;

/**
 * Audit log decorator for payment methods.
 * Reads are delegated unchanged.
 */
final class AuditingPaymentMethodRepository implements PaymentMethodRepositoryInterface
{
    private readonly AuditTable $table;

    public function __construct(
        private readonly PaymentMethodRepositoryInterface $inner,
        PDO $pdo,
        AuditLogger $audit,
    ) {
        $this->table = new AuditTable(
            $pdo,
            $audit,
            AuditEntityType::PAYMENT_METHOD,
            'payment_methods',
            labelColumns: ['name'],
        );
    }

    /**
     * @return PaymentMethod[] Standard zuerst, danach alphabetisch
     */
    public function findAll(): array
    {
        return $this->inner->findAll();
    }

    public function findById(string $id): ?PaymentMethod
    {
        return $this->inner->findById($id);
    }

    public function findDefault(): ?PaymentMethod
    {
        return $this->inner->findDefault();
    }

    public function save(PaymentMethod $method): void
    {
        $this->table->save($method->id, fn () => $this->inner->save($method));
    }

    public function markAsDefault(string $id): void
    {
        $this->table->saveAll(fn () => $this->inner->markAsDefault($id));
    }

    public function delete(string $id): void
    {
        $this->table->delete($id, fn () => $this->inner->delete($id));
    }
}
