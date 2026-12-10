<?php

declare(strict_types=1);

namespace App\Application\Backup\Command;

use App\Application\Audit\AuditLogger;
use App\Application\Command\CommandHandlerInterface;
use App\Application\Command\CommandInterface;
use App\Domain\Audit\AuditAction;
use App\Domain\Audit\AuditEntityType;
use App\Domain\Audit\AuditFilter;
use App\Domain\Exception\ValidationException;
use App\Infrastructure\Audit\AuditLogExporter;
use App\Infrastructure\Backup\BackupArchiveImporter;
use Throwable;

final class ImportBackupHandler implements CommandHandlerInterface
{
    /**
     * @param string|null $auditArchiveDirectory where the current audit log is archived before
     *        restoring (decision F17); outside storage/uploads, which the import replaces
     */
    public function __construct(
        private readonly BackupArchiveImporter $archiveImporter,
        private readonly ?AuditLogExporter $auditArchiver = null,
        private readonly ?AuditLogger $audit = null,
        private readonly ?string $auditArchiveDirectory = null,
    ) {
    }

    /** @return array{tableCount: int|null, rowCount: int|null, assetFileCount: int|null, migrationsCaughtUp: int, exportedAt: string|null, auditArchive?: string|null} */
    public function handle(CommandInterface $command): mixed
    {
        assert($command instanceof ImportBackup);

        if (trim($command->confirmationText) !== ImportBackup::CONFIRMATION_PHRASE) {
            throw new ValidationException([
                'confirmation_text' => 'Bitte genau den Text "' . ImportBackup::CONFIRMATION_PHRASE . '" zur Bestätigung eingeben.',
            ]);
        }

        // Restoring an older backup removes every audit log entry written
        // since then, so the current log is archived as a file first.
        [$archive, $archiveError] = $this->archiveAuditLog();

        $summary = $this->archiveImporter->import($command->zipAbsolutePath);

        $this->audit?->record(
            AuditEntityType::BACKUP,
            null,
            null,
            AuditAction::BACKUP_RESTORED,
            [],
            array_filter([
                'backup_exported_at' => $summary['exportedAt'] ?? null,
                'tables' => $summary['tableCount'] ?? null,
                'rows' => $summary['rowCount'] ?? null,
                'migrations_caught_up' => $summary['migrationsCaughtUp'] ?? null,
                'audit_log_archive' => $archive !== null ? basename($archive) : null,
                'audit_log_archive_error' => $archiveError,
            ], static fn ($v) => $v !== null),
        );

        return $summary + ['auditArchive' => $archive];
    }

    /** @return array{0: string|null, 1: string|null} archive path, error message */
    private function archiveAuditLog(): array
    {
        if ($this->auditArchiver === null || $this->auditArchiveDirectory === null) {
            return [null, null];
        }
        try {
            $directory = rtrim($this->auditArchiveDirectory, '/');
            if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
                return [null, 'Archivverzeichnis konnte nicht angelegt werden.'];
            }
            $path = $directory . '/aenderungsprotokoll-vor-wiederherstellung-' . date('Y-m-d-His') . '.zip';
            $this->auditArchiver->export(new AuditFilter(), $path);

            return [$path, null];
        } catch (Throwable $e) {
            // e.g. a database from before migration 195: nothing to archive.
            return [null, mb_substr($e->getMessage(), 0, 300)];
        }
    }
}
