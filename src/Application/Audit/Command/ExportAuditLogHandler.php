<?php

declare(strict_types=1);

namespace App\Application\Audit\Command;

use App\Application\Audit\AuditLogger;
use App\Application\Command\CommandHandlerInterface;
use App\Application\Command\CommandInterface;
use App\Domain\Audit\AuditAction;
use App\Domain\Audit\AuditEntityType;
use App\Domain\Settings\CompanySettingsRepositoryInterface;
use App\Infrastructure\Audit\AuditLogExporter;
use RuntimeException;

/** Builds the export ZIP and records the export itself in the audit log. */
final class ExportAuditLogHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly AuditLogExporter $exporter,
        private readonly AuditLogger $audit,
        private readonly CompanySettingsRepositoryInterface $companySettings,
        private readonly string $tempDirectory,
    ) {
    }

    /** @return array{absolutePath: string, downloadName: string, entries: int} */
    public function handle(CommandInterface $command): mixed
    {
        assert($command instanceof ExportAuditLog);

        if (!is_dir($this->tempDirectory) && !mkdir($this->tempDirectory, 0775, true) && !is_dir($this->tempDirectory)) {
            throw new RuntimeException('Das temporäre Verzeichnis für den Export konnte nicht angelegt werden.');
        }
        $path = rtrim($this->tempDirectory, '/') . '/audit-log-' . bin2hex(random_bytes(8)) . '.zip';
        $company = $this->companySettings->get();
        $location = trim(implode(' ', array_filter([$company->postalCode, $company->city])));
        $result = $this->exporter->export($command->filter, $path, $company->name, $location !== '' ? $location : null);

        $filter = $command->filter;
        $this->audit->record(
            AuditEntityType::AUDIT_LOG,
            null,
            null,
            AuditAction::EXPORTED,
            [],
            array_filter([
                'entries' => $result['entries'],
                'csv_sha256' => $result['csvSha256'],
                'filter_from' => $filter->from?->format('Y-m-d'),
                'filter_to' => $filter->to?->format('Y-m-d'),
                'filter_user_id' => $filter->userId,
                'filter_entity_type' => $filter->entityType,
                'filter_entity_id' => $filter->entityId,
                'filter_action' => $filter->action,
            ], static fn ($v) => $v !== null),
        );

        $suffix = $filter->from !== null || $filter->to !== null
            ? '-' . ($filter->from?->format('Y-m-d') ?? 'anfang') . '-bis-' . ($filter->to?->format('Y-m-d') ?? 'heute')
            : '-' . date('Y-m-d');

        return ['absolutePath' => $path, 'downloadName' => 'aenderungsprotokoll' . $suffix . '.zip', 'entries' => $result['entries']];
    }
}
