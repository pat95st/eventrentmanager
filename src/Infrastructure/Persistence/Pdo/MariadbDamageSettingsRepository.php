<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Pdo;

use App\Domain\Damage\DamageSettings;
use App\Domain\Damage\DamageSettingsRepositoryInterface;
use PDO;

final class MariadbDamageSettingsRepository implements DamageSettingsRepositoryInterface
{
    private ?DamageSettings $cached = null;

    public function __construct(private readonly PDO $pdo)
    {
    }

    public function get(): DamageSettings
    {
        if ($this->cached !== null) {
            return $this->cached;
        }
        $row = $this->pdo->query('SELECT * FROM damage_settings WHERE id = 1')->fetch();

        return $this->cached = $row === false ? new DamageSettings() : new DamageSettings(
            invoiceTaxable: (bool) $row['invoice_taxable'],
            notTaxableNote: $row['not_taxable_note'] !== null ? (string) $row['not_taxable_note'] : null,
            blockUnitDefault: (bool) $row['block_unit_default'],
        );
    }

    public function save(DamageSettings $settings): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO damage_settings (id, invoice_taxable, not_taxable_note, block_unit_default)
             VALUES (1, :invoice_taxable, :not_taxable_note, :block_unit_default)
             ON DUPLICATE KEY UPDATE invoice_taxable = VALUES(invoice_taxable), not_taxable_note = VALUES(not_taxable_note),
                block_unit_default = VALUES(block_unit_default)'
        );
        $stmt->execute([
            'invoice_taxable' => $settings->invoiceTaxable ? 1 : 0,
            'not_taxable_note' => $settings->notTaxableNote,
            'block_unit_default' => $settings->blockUnitDefault ? 1 : 0,
        ]);
        $this->cached = $settings;
    }
}
