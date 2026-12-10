<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Controllers;

use App\Application\Audit\Command\ExportAuditLog;
use App\Application\Audit\Command\VerifyAuditLog;
use App\Application\Audit\Query\ListAuditLog;
use App\Application\Command\CommandBus;
use App\Application\Query\QueryBus;
use App\Domain\Audit\AuditCheckResult;
use App\Domain\Audit\AuditFilter;
use App\Infrastructure\Http\Flash;
use App\Infrastructure\Http\Request;
use App\Infrastructure\Http\Response;
use App\Infrastructure\Http\View;
use DateTimeImmutable;
use RuntimeException;

/**
 * Global audit log page (migration 195, permission "Änderungsprotokoll
 * einsehen"): filters, grouping per request, export for a tax audit and the
 * manual hash chain check.
 */
final class AuditLogController
{
    private const PER_PAGE = 100;

    public function __construct(
        private readonly QueryBus $queries,
        private readonly CommandBus $commands,
    ) {
    }

    public function index(Request $request): void
    {
        $filter = self::filterFrom($request->query);
        $perPage = (int) ($request->query('pageSize') ?? (string) self::PER_PAGE);
        $page = $this->queries->ask(new ListAuditLog($filter, max(1, (int) ($request->query('page') ?? '1')), $perPage > 0 ? $perPage : self::PER_PAGE));

        echo View::page('audit-log/index', [
            'page' => $page,
            'filter' => $filter,
            // Active filters for the pagination links and the export form.
            'query' => array_filter(
                array_intersect_key($request->query, array_flip(['von', 'bis', 'benutzer', 'typ', 'objekt', 'aktion', 'vorgang'])),
                static fn ($v) => is_string($v) && trim($v) !== '',
            ),
        ], activeNav: 'audit-log', title: 'Änderungsprotokoll');
    }

    public function export(Request $request): void
    {
        try {
            /** @var array{absolutePath: string, downloadName: string, entries: int} $result */
            $result = $this->commands->dispatch(new ExportAuditLog(self::filterFrom($request->post)));
        } catch (RuntimeException $e) {
            Flash::error('Der Export ist fehlgeschlagen: ' . $e->getMessage());
            Response::redirect('/aenderungsprotokoll');

            return;
        }

        register_shutdown_function(static function () use ($result): void {
            @unlink($result['absolutePath']);
        });
        Response::downloadFile($result['absolutePath'], $result['downloadName'], 'application/zip');
    }

    public function verify(Request $request): void
    {
        /** @var AuditCheckResult $result */
        $result = $this->commands->dispatch(new VerifyAuditLog());
        if ($result->ok) {
            Flash::success($result->message);
        } else {
            Flash::error('Prüfung fehlgeschlagen: ' . $result->message);
        }
        Response::redirect('/aenderungsprotokoll');
    }

    /** @param array<string, mixed> $input */
    public static function filterFrom(array $input): AuditFilter
    {
        $text = static function (string $key) use ($input): ?string {
            $value = $input[$key] ?? null;

            return is_string($value) && trim($value) !== '' ? trim($value) : null;
        };
        $date = static function (string $key) use ($text): ?DateTimeImmutable {
            $value = $text($key);
            if ($value === null) {
                return null;
            }
            $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $value);

            return $parsed !== false ? $parsed : null;
        };

        return new AuditFilter(
            from: $date('von'),
            to: $date('bis'),
            userId: $text('benutzer'),
            entityType: $text('typ'),
            entityId: $text('objekt'),
            action: $text('aktion'),
            correlationId: $text('vorgang'),
        );
    }
}
