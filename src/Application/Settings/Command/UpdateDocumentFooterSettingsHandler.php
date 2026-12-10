<?php

declare(strict_types=1);

namespace App\Application\Settings\Command;

use App\Application\Command\CommandHandlerInterface;
use App\Application\Command\CommandInterface;
use App\Domain\Exception\ValidationException;
use App\Domain\Settings\DocumentFooterSettings;
use App\Domain\Settings\DocumentFooterSettingsRepositoryInterface;

final class UpdateDocumentFooterSettingsHandler implements CommandHandlerInterface
{
    private const MAX_LINE_LENGTH = 200;

    public function __construct(private readonly DocumentFooterSettingsRepositoryInterface $repository)
    {
    }

    public function handle(CommandInterface $command): mixed
    {
        assert($command instanceof UpdateDocumentFooterSettings);

        $errors = [];
        $columns = [];
        foreach (array_slice(array_values($command->columns), 0, DocumentFooterSettings::MAX_COLUMNS) as $index => $template) {
            // Normalize line breaks and drop trailing blank lines; blank
            // lines in between are kept out as well (they would only print
            // as gaps).
            $lines = array_values(array_filter(
                array_map('rtrim', preg_split('/\R/u', (string) $template) ?: []),
                static fn (string $line) => trim($line) !== '',
            ));
            if (count($lines) > DocumentFooterSettings::MAX_LINES) {
                $errors['column_' . $index] = sprintf('Spalte %d hat %d Zeilen – höchstens %d passen in die Fußzeile.', $index + 1, count($lines), DocumentFooterSettings::MAX_LINES);
            }
            foreach ($lines as $line) {
                if (mb_strlen($line) > self::MAX_LINE_LENGTH) {
                    $errors['column_' . $index] = sprintf('Spalte %d enthält eine zu lange Zeile (höchstens %d Zeichen).', $index + 1, self::MAX_LINE_LENGTH);
                }
                if (preg_match_all('/\{([a-z_]+)\}/', $line, $m) > 0) {
                    $unknown = array_diff($m[1], array_keys(DocumentFooterSettings::PLACEHOLDERS));
                    if ($unknown !== []) {
                        $errors['column_' . $index] = sprintf('Spalte %d: unbekannter Platzhalter {%s}.', $index + 1, reset($unknown));
                    }
                }
            }
            $columns[] = implode("\n", $lines);
        }

        if ($command->custom && implode('', $columns) === '') {
            $errors['columns'] = 'Bitte mindestens eine Spalte füllen oder die automatische Fußzeile wählen.';
        }

        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        // Keep trailing empty columns out of the stored list.
        while ($columns !== [] && end($columns) === '') {
            array_pop($columns);
        }

        $this->repository->save(new DocumentFooterSettings($command->custom, $columns));

        return null;
    }
}
