<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Audit;

use App\Application\Audit\AuditLogger;
use App\Domain\Audit\AuditEntityType;
use App\Domain\Settings\BankAccount;
use App\Domain\Settings\BankAccountRepositoryInterface;
use PDO;

/**
 * Audit log decorator for bank accounts (IBAN masked).
 * Reads are delegated unchanged.
 */
final class AuditingBankAccountRepository implements BankAccountRepositoryInterface
{
    private readonly AuditTable $table;

    public function __construct(
        private readonly BankAccountRepositoryInterface $inner,
        PDO $pdo,
        AuditLogger $audit,
    ) {
        $this->table = new AuditTable(
            $pdo,
            $audit,
            AuditEntityType::BANK_ACCOUNT,
            'bank_accounts',
            labelColumns: ['label'],
        );
    }

    /**
     * @return BankAccount[] Standardkonto zuerst, danach alphabetisch nach Bezeichnung
     */
    public function findAll(): array
    {
        return $this->inner->findAll();
    }

    public function findById(string $id): ?BankAccount
    {
        return $this->inner->findById($id);
    }

    public function findDefault(): ?BankAccount
    {
        return $this->inner->findDefault();
    }

    public function save(BankAccount $account): void
    {
        $this->table->save($account->id, fn () => $this->inner->save($account));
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
