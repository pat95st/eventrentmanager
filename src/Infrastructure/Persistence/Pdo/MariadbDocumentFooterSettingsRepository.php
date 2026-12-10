<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Pdo;

use App\Domain\Settings\DocumentFooterSettings;
use App\Domain\Settings\DocumentFooterSettingsRepositoryInterface;
use PDO;

final class MariadbDocumentFooterSettingsRepository implements DocumentFooterSettingsRepositoryInterface
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function get(): DocumentFooterSettings
    {
        $row = $this->pdo->query('SELECT custom, columns_json FROM document_footer_settings WHERE id = 1')->fetch();
        if ($row === false) {
            return new DocumentFooterSettings();
        }

        $columns = [];
        if (is_string($row['columns_json']) && $row['columns_json'] !== '') {
            $decoded = json_decode($row['columns_json'], true);
            if (is_array($decoded)) {
                $columns = array_values(array_map('strval', array_filter($decoded, 'is_scalar')));
            }
        }

        return new DocumentFooterSettings(custom: (bool) $row['custom'], columns: $columns);
    }

    public function save(DocumentFooterSettings $settings): void
    {
        $this->pdo->prepare(
            'INSERT INTO document_footer_settings (id, custom, columns_json) VALUES (1, :custom, :columns_json)
             ON DUPLICATE KEY UPDATE custom = VALUES(custom), columns_json = VALUES(columns_json)'
        )->execute([
            'custom' => $settings->custom ? 1 : 0,
            'columns_json' => $settings->columns === [] ? null : json_encode(array_values($settings->columns), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
        ]);
    }
}
