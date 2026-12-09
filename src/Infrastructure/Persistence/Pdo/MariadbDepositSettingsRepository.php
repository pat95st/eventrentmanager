<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Pdo;

use App\Domain\Deposit\DepositIssuePolicy;
use App\Domain\Deposit\DepositSettings;
use App\Domain\Deposit\DepositSettingsRepositoryInterface;
use App\Domain\Deposit\DepositTypeRule;
use PDO;

final class MariadbDepositSettingsRepository implements DepositSettingsRepositoryInterface
{
    private ?DepositSettings $cached = null;

    public function __construct(private readonly PDO $pdo)
    {
    }

    public function get(): DepositSettings
    {
        if ($this->cached !== null) {
            return $this->cached;
        }
        $row = $this->pdo->query('SELECT * FROM deposit_settings WHERE id = 1')->fetch();
        if ($row === false) {
            return $this->cached = new DepositSettings();
        }

        return $this->cached = new DepositSettings(
            enabled: (bool) $row['enabled'],
            issuePolicy: DepositIssuePolicy::tryFrom((string) $row['issue_policy']) ?? DepositIssuePolicy::Warn,
            privateRule: $this->rule($row, 'private'),
            businessRule: $this->rule($row, 'business'),
            documentNote: $row['document_note'] !== null ? (string) $row['document_note'] : null,
            refundHint: $row['refund_hint'] !== null ? (string) $row['refund_hint'] : null,
        );
    }

    public function save(DepositSettings $settings): void
    {
        $columns = ['enabled', 'issue_policy', 'document_note', 'refund_hint'];
        $params = [
            'enabled' => $settings->enabled ? 1 : 0,
            'issue_policy' => $settings->issuePolicy->value,
            'document_note' => $settings->documentNote,
            'refund_hint' => $settings->refundHint,
        ];
        foreach (['private' => $settings->privateRule, 'business' => $settings->businessRule] as $prefix => $rule) {
            $params[$prefix . '_required'] = $rule->required ? 1 : 0;
            $params[$prefix . '_fixed_amount'] = $rule->fixedAmount;
            $params[$prefix . '_rounding'] = $rule->rounding;
            $params[$prefix . '_min_amount'] = $rule->minAmount;
            $params[$prefix . '_max_amount'] = $rule->maxAmount;
        }
        $columns = array_keys($params);
        $sql = 'INSERT INTO deposit_settings (id, ' . implode(', ', $columns) . ') VALUES (1, :' . implode(', :', $columns) . ')
                ON DUPLICATE KEY UPDATE ' . implode(', ', array_map(static fn (string $c) => "$c = VALUES($c)", $columns));
        $this->pdo->prepare($sql)->execute($params);
        $this->cached = $settings;
    }

    /** @param array<string, mixed> $row */
    private function rule(array $row, string $prefix): DepositTypeRule
    {
        $amount = static fn (string $key) => $row[$prefix . '_' . $key] !== null ? (string) $row[$prefix . '_' . $key] : null;

        return new DepositTypeRule(
            required: (bool) $row[$prefix . '_required'],
            fixedAmount: $amount('fixed_amount'),
            rounding: $amount('rounding'),
            minAmount: $amount('min_amount'),
            maxAmount: $amount('max_amount'),
        );
    }
}
