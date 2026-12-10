<?php

declare(strict_types=1);

namespace App\Infrastructure\Audit;

use App\Domain\Audit\AuditEntry;
use App\Domain\Audit\AuditFilter;
use App\Domain\Audit\AuditLogRepositoryInterface;
use DateTimeImmutable;
use RuntimeException;
use ZipArchive;

/**
 * Export of the audit log for a tax audit (decision F11): a ZIP with
 * audit_log.csv (UTF-8, ";" separated, one row per entry, changes as JSON)
 * and index.xml after the GDPdU description standard
 * (gdpdu-01-08-2002.dtd), so auditors can import it directly into their
 * audit software (e.g. IDEA). Also used to archive the complete log before
 * a backup is restored (decision F17).
 */
final class AuditLogExporter
{
    public const CSV_FILE = 'audit_log.csv';

    /** column => [GDPdU type, description] */
    private const COLUMNS = [
        'seq' => ['Numeric', 'Laufende Nummer in der Hash-Kette'],
        'id' => ['AlphaNumeric', 'Eindeutige ID des Eintrags'],
        'occurred_date' => ['Date', 'Datum der Änderung'],
        'occurred_time' => ['AlphaNumeric', 'Uhrzeit der Änderung (hh:mm:ss)'],
        'entity_type' => ['AlphaNumeric', 'Objekttyp (technisch)'],
        'entity_id' => ['AlphaNumeric', 'ID des Objekts'],
        'entity_label' => ['AlphaNumeric', 'Bezeichnung des Objekts zum Zeitpunkt der Änderung (z. B. Rechnungsnummer)'],
        'action' => ['AlphaNumeric', 'Aktion (created, updated, deleted, finalized, ...)'],
        'changes' => ['AlphaNumeric', 'Geänderte Felder als JSON {Feld: [alt, neu]}'],
        'refs' => ['AlphaNumeric', 'Namen referenzierter Datensätze zum Zeitpunkt der Änderung als JSON {ID: Name}'],
        'context' => ['AlphaNumeric', 'Weitere Angaben zum Ereignis als JSON (z. B. E-Mail-Empfänger)'],
        'user_id' => ['AlphaNumeric', 'ID des handelnden Benutzers'],
        'user_name' => ['AlphaNumeric', 'Name des handelnden Benutzers zum Zeitpunkt der Änderung'],
        'impersonator_user_id' => ['AlphaNumeric', 'ID des Administrators, der als dieser Benutzer angemeldet war'],
        'impersonator_name' => ['AlphaNumeric', 'Name dieses Administrators'],
        'channel' => ['AlphaNumeric', 'Kanal: web, api, mcp, federation, system'],
        'channel_detail' => ['AlphaNumeric', 'Kanal-Detail (z. B. Name des API-Tokens oder des Hintergrundjobs)'],
        'correlation_id' => ['AlphaNumeric', 'Vorgangs-ID: gemeinsame ID aller Einträge einer Anfrage bzw. eines Jobs'],
        'hash' => ['AlphaNumeric', 'SHA-256-Hash des Eintrags (Hash-Kette)'],
    ];

    public function __construct(private readonly AuditLogRepositoryInterface $log)
    {
    }

    /**
     * Writes the ZIP to $zipPath.
     *
     * @return array{entries: int, csvSha256: string}
     */
    public function export(AuditFilter $filter, string $zipPath, ?string $companyName = null, ?string $companyLocation = null): array
    {
        $csvPath = $zipPath . '.csv';
        $handle = fopen($csvPath, 'wb');
        if ($handle === false) {
            throw new RuntimeException('Die Exportdatei konnte nicht angelegt werden.');
        }
        $header = "\xEF\xBB\xBF" . self::csvLine(array_keys(self::COLUMNS));
        fwrite($handle, $header);

        $count = 0;
        $first = null;
        $last = null;
        try {
            $this->log->each($filter, function (AuditEntry $entry) use ($handle, &$count, &$first, &$last): void {
                $count++;
                $first ??= $entry->occurredAt;
                $last = $entry->occurredAt;
                fwrite($handle, self::csvLine(self::row($entry)));
            });
        } finally {
            fclose($handle);
        }

        $zip = new ZipArchive();
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            @unlink($csvPath);

            throw new RuntimeException('Das ZIP-Archiv für den Export konnte nicht angelegt werden.');
        }
        $zip->addFile($csvPath, self::CSV_FILE);
        $zip->addFromString('index.xml', $this->indexXml(
            strlen($header),
            $filter->from ?? $first,
            $filter->to ?? $last,
            $companyName,
            $companyLocation,
        ));
        $zip->close();
        $sha = (string) hash_file('sha256', $csvPath);
        @unlink($csvPath);

        return ['entries' => $count, 'csvSha256' => $sha];
    }

    /** @return list<string> */
    private static function row(AuditEntry $entry): array
    {
        $json = static fn (array $data): string => $data === []
            ? ''
            : (string) json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION | JSON_INVALID_UTF8_SUBSTITUTE);

        return [
            (string) $entry->seq,
            $entry->id,
            $entry->occurredAt->format('d.m.Y'),
            $entry->occurredAt->format('H:i:s'),
            $entry->entityType,
            (string) $entry->entityId,
            (string) $entry->entityLabel,
            $entry->action,
            $json($entry->changes),
            $json($entry->refs),
            $json($entry->context),
            (string) $entry->userId,
            (string) $entry->userName,
            (string) $entry->impersonatorUserId,
            (string) $entry->impersonatorName,
            $entry->channel,
            (string) $entry->channelDetail,
            $entry->correlationId,
            (string) $entry->hash,
        ];
    }

    /** @param list<string> $values */
    private static function csvLine(array $values): string
    {
        return implode(';', array_map(
            static fn (string $v): string => '"' . str_replace('"', '""', str_replace(["\r\n", "\r", "\n"], ' ', $v)) . '"',
            $values,
        )) . "\r\n";
    }

    private function indexXml(int $skipBytes, ?DateTimeImmutable $from, ?DateTimeImmutable $to, ?string $companyName, ?string $companyLocation): string
    {
        $x = static fn (?string $v): string => htmlspecialchars((string) $v, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $columns = '';
        foreach (self::COLUMNS as $name => [$type, $description]) {
            $typeXml = match ($type) {
                'Numeric' => '<Numeric/>',
                'Date' => '<Date><Format>DD.MM.YYYY</Format></Date>',
                default => '<AlphaNumeric/>',
            };
            $element = $name === 'seq' ? 'VariablePrimaryKey' : 'VariableColumn';
            $columns .= "        <{$element}>\n          <Name>{$x($name)}</Name>\n          <Description>{$x($description)}</Description>\n          {$typeXml}\n        </{$element}>\n";
        }
        $validity = $from !== null && $to !== null
            ? "      <Validity>\n        <Range>\n          <From>{$from->format('d.m.Y')}</From>\n          <To>{$to->format('d.m.Y')}</To>\n        </Range>\n        <Format>DD.MM.YYYY</Format>\n      </Validity>\n"
            : '';
        $created = (new DateTimeImmutable())->format('d.m.Y H:i');

        return <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<!DOCTYPE DataSet SYSTEM "gdpdu-01-08-2002.dtd">
<DataSet>
  <Version>1.0</Version>
  <DataSupplier>
    <Name>{$x($companyName ?? 'Materialverleih')}</Name>
    <Location>{$x($companyLocation ?? '')}</Location>
    <Comment>Änderungsprotokoll, erstellt am {$created}</Comment>
  </DataSupplier>
  <Media>
    <Name>Änderungsprotokoll</Name>
    <Table>
      <URL>audit_log.csv</URL>
      <Name>Änderungsprotokoll</Name>
      <Description>Protokoll aller Änderungen an Rechnungen, Preisen, Stammdaten und Benutzern mit Hash-Kette (SHA-256)</Description>
{$validity}      <UTF8/>
      <DecimalSymbol>,</DecimalSymbol>
      <DigitGroupingSymbol>.</DigitGroupingSymbol>
      <SkipNumBytes>{$skipBytes}</SkipNumBytes>
      <VariableLength>
        <ColumnDelimiter>;</ColumnDelimiter>
        <RecordDelimiter>&#13;&#10;</RecordDelimiter>
        <TextEncapsulator>"</TextEncapsulator>
{$columns}      </VariableLength>
    </Table>
  </Media>
</DataSet>

XML;
    }
}
